<?php

namespace App\Modules\CallTranscript\Services\Google;

use App\Modules\CallTranscript\Exceptions\DriveDeleteRefused;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The few Drive v3 calls the app needs, made as the service account.
 */
class Drive
{
    private const API = 'https://www.googleapis.com/drive/v3';

    public const FILE_FIELDS = 'id,name,parents,md5Checksum,size,trashed';

    public function __construct(private readonly ServiceAccountToken $token) {}

    public function startPageToken(): string
    {
        return $this->request()->get('/changes/startPageToken', ['supportsAllDrives' => 'true'])->throw()->json('startPageToken');
    }

    /**
     * @return array{changes?: list<array{fileId: string, removed?: bool, file?: array<string, mixed>}>, nextPageToken?: string, newStartPageToken?: string}
     */
    public function changes(string $pageToken): array
    {
        return $this->request()->get('/changes', [
            'pageToken' => $pageToken,
            'pageSize' => 100,
            'includeItemsFromAllDrives' => 'true',
            'supportsAllDrives' => 'true',
            'fields' => 'nextPageToken,newStartPageToken,changes(fileId,removed,file('.self::FILE_FIELDS.'))',
        ])->throw()->json();
    }

    /**
     * Files already in the folder, used once when the poller starts.
     *
     * @return list<array<string, mixed>>
     */
    public function filesInFolder(string $folderId): array
    {
        $files = [];
        $pageToken = null;

        do {
            $page = $this->request()->get('/files', array_filter([
                'q' => sprintf("'%s' in parents and trashed = false", str_replace("'", "\\'", $folderId)),
                'pageSize' => 100,
                'pageToken' => $pageToken,
                'includeItemsFromAllDrives' => 'true',
                'supportsAllDrives' => 'true',
                'fields' => 'nextPageToken,files('.self::FILE_FIELDS.')',
            ]))->throw()->json();

            array_push($files, ...($page['files'] ?? []));
            $pageToken = $page['nextPageToken'] ?? null;
        } while ($pageToken !== null);

        return $files;
    }

    /**
     * @return array<string, mixed>|null null when the file no longer exists
     */
    public function file(string $fileId): ?array
    {
        $response = $this->request()->get('/files/'.rawurlencode($fileId), [
            'fields' => self::FILE_FIELDS,
            'supportsAllDrives' => 'true',
        ]);

        return $response->notFound() ? null : $response->throw()->json();
    }

    public function download(string $fileId, string $absolutePath): void
    {
        $this->request()
            ->withOptions(['sink' => $absolutePath])
            ->timeout(300)
            ->get('/files/'.rawurlencode($fileId), ['alt' => 'media', 'supportsAllDrives' => 'true'])
            ->throw();
    }

    /**
     * A file that is already gone counts as deleted.
     *
     * @throws DriveDeleteRefused when Drive does not let the service account delete the file
     */
    public function delete(string $fileId): void
    {
        $response = $this->request()->delete('/files/'.rawurlencode($fileId).'?supportsAllDrives=true');

        if ($response->forbidden()) {
            throw new DriveDeleteRefused($fileId);
        }

        if (! $response->notFound()) {
            $response->throw();
        }
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->token->get())->baseUrl(self::API)->timeout(30);
    }
}
