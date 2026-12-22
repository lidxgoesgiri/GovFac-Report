<?php

namespace App\Modules\Shared\Support;

use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToCheckExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\Visibility;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;
use SimpleXMLElement;
use Throwable;

/**
 * Keeps files in a private Azure Blob Storage container, signed in as the VM.
 *
 * We talk to the REST API ourselves: the app needs only a handful of calls, and this adds no package.
 */
class AzureBlobAdapter implements FilesystemAdapter
{
    /** Also decides the field order that temporary URLs are signed with, so do not raise it on its own. */
    private const API_VERSION = '2022-11-02';

    private const RESOURCE = 'https://storage.azure.com/';

    private const TIMEOUT_SECONDS = 30;

    public function __construct(
        private readonly AzureIdentity $identity,
        private readonly string $account,
        private readonly string $container,
    ) {}

    /**
     * A read-only link that opens this one file until it expires. The browser loads it straight from Azure.
     *
     * @param  array<string, mixed>  $options
     */
    public function getTemporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        $key = $this->delegationKey();
        $expiry = gmdate('Y-m-d\TH:i:s\Z', $expiration->getTimestamp());

        $signature = base64_encode(hash_hmac('sha256', implode("\n", [
            'r',
            '',
            $expiry,
            "/blob/{$this->account}/{$this->container}/{$path}",
            $key['SignedOid'],
            $key['SignedTid'],
            $key['SignedStart'],
            $key['SignedExpiry'],
            $key['SignedService'],
            $key['SignedVersion'],
            '', '', '', '',
            'https',
            self::API_VERSION,
            'b',
            '', '', '', '', '', '', '',
        ]), (string) base64_decode($key['Value']), true));

        return $this->url($path).'?'.http_build_query([
            'sp' => 'r',
            'se' => $expiry,
            'skoid' => $key['SignedOid'],
            'sktid' => $key['SignedTid'],
            'skt' => $key['SignedStart'],
            'ske' => $key['SignedExpiry'],
            'sks' => $key['SignedService'],
            'skv' => $key['SignedVersion'],
            'spr' => 'https',
            'sv' => self::API_VERSION,
            'sr' => 'b',
            'sig' => $signature,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function fileExists(string $path): bool
    {
        try {
            return $this->head($path) !== null;
        } catch (Throwable $exception) {
            throw UnableToCheckExistence::forLocation($path, $exception);
        }
    }

    public function directoryExists(string $path): bool
    {
        try {
            foreach ($this->listContents($path, true) as $_) {
                return true;
            }

            return false;
        } catch (Throwable $exception) {
            throw UnableToCheckExistence::forLocation($path, $exception);
        }
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $mime = (new ExtensionMimeTypeDetector)->detectMimeTypeFromPath($path) ?? 'application/octet-stream';

        try {
            $this->request()
                ->withHeaders(['x-ms-blob-type' => 'BlockBlob'])
                ->withBody($contents, $mime)
                ->put($this->url($path))
                ->throw();
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        // Photos are at most 5 MB, so holding one in memory is fine.
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        try {
            return $this->request()->get($this->url($path))->throw()->body();
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        try {
            $response = $this->request()->delete($this->url($path));

            // A file that is already gone counts as deleted.
            if (! $response->notFound()) {
                $response->throw();
            }
        } catch (Throwable $exception) {
            throw UnableToDeleteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            foreach ($this->listContents($path, true) as $item) {
                if ($item instanceof FileAttributes) {
                    $this->delete($item->path());
                }
            }
        } catch (Throwable $exception) {
            throw UnableToDeleteDirectory::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    /**
     * Blob Storage has no real folders; one exists as soon as a file is in it.
     */
    public function createDirectory(string $path, Config $config): void {}

    public function setVisibility(string $path, string $visibility): void
    {
        if ($visibility !== Visibility::PRIVATE) {
            throw UnableToSetVisibility::atLocation($path, 'The container is private.');
        }
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, Visibility::PRIVATE);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->metadata($path, FileAttributes::ATTRIBUTE_MIME_TYPE);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->metadata($path, FileAttributes::ATTRIBUTE_LAST_MODIFIED);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->metadata($path, FileAttributes::ATTRIBUTE_FILE_SIZE);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $marker = null;

        do {
            $page = new SimpleXMLElement($this->request()->get("https://{$this->account}.blob.core.windows.net/{$this->container}", array_filter([
                'restype' => 'container',
                'comp' => 'list',
                'prefix' => $path === '' ? null : rtrim($path, '/').'/',
                'delimiter' => $deep ? null : '/',
                'marker' => $marker,
            ]))->throw()->body());

            foreach ($page->Blobs->Blob as $blob) {
                yield new FileAttributes(
                    (string) $blob->Name,
                    (int) $blob->Properties->{'Content-Length'},
                    Visibility::PRIVATE,
                    strtotime((string) $blob->Properties->{'Last-Modified'}) ?: null,
                    (string) $blob->Properties->{'Content-Type'},
                );
            }

            foreach ($page->Blobs->BlobPrefix as $folder) {
                yield new DirectoryAttributes(rtrim((string) $folder->Name, '/'));
            }

            $marker = (string) $page->NextMarker;
        } while ($marker !== '');
    }

    public function move(string $source, string $destination, Config $config): void
    {
        try {
            $this->copy($source, $destination, $config);
            $this->delete($source);
        } catch (Throwable $exception) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $exception);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $this->write($destination, $this->read($source), $config);
        } catch (Throwable $exception) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $exception);
        }
    }

    /**
     * The key that signs temporary URLs. Azure gives it to the VM for a day; we ask again after half of that.
     *
     * @return array<string, string>
     */
    private function delegationKey(): array
    {
        return Cache::memo()->remember("azure:blob-key:{$this->account}", now()->addHours(12), function (): array {
            $body = sprintf(
                '<?xml version="1.0" encoding="utf-8"?><KeyInfo><Start>%s</Start><Expiry>%s</Expiry></KeyInfo>',
                gmdate('Y-m-d\TH:i:s\Z', now()->subMinutes(5)->getTimestamp()),
                gmdate('Y-m-d\TH:i:s\Z', now()->addDay()->getTimestamp()),
            );

            $key = new SimpleXMLElement($this->request()
                ->withBody($body, 'application/xml')
                ->post("https://{$this->account}.blob.core.windows.net/?restype=service&comp=userdelegationkey")
                ->throw()
                ->body());

            return array_map(strval(...), (array) $key);
        });
    }

    private function metadata(string $path, string $attribute): FileAttributes
    {
        try {
            $response = $this->head($path);
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::create($path, $attribute, $exception->getMessage(), $exception);
        }

        if ($response === null) {
            throw UnableToRetrieveMetadata::create($path, $attribute, 'The file does not exist.');
        }

        return new FileAttributes(
            $path,
            (int) $response->header('Content-Length'),
            Visibility::PRIVATE,
            strtotime($response->header('Last-Modified')) ?: null,
            $response->header('Content-Type'),
        );
    }

    /** Null when the file does not exist. */
    private function head(string $path): ?Response
    {
        $response = $this->request()->head($this->url($path));

        return $response->notFound() ? null : $response->throw();
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->identity->token(self::RESOURCE))
            ->withHeaders(['x-ms-version' => self::API_VERSION])
            ->timeout(self::TIMEOUT_SECONDS);
    }

    private function url(string $path): string
    {
        return "https://{$this->account}.blob.core.windows.net/{$this->container}/".implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
