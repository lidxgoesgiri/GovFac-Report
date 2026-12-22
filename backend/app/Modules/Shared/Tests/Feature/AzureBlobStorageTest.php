<?php

namespace App\Modules\Shared\Tests\Feature;

use App\Modules\Shared\Support\FileUrl;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

class AzureBlobStorageTest extends TestCase
{
    private const CONTAINER = 'https://akun.blob.core.windows.net/laporan';

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 'azure', 'filesystems.disks.azure.account' => 'akun', 'filesystems.disks.azure.container' => 'laporan']);
    }

    /**
     * @param  array<string, mixed>  $responses
     */
    private function fakeAzure(array $responses): void
    {
        Http::preventStrayRequests();
        Http::fake($responses + [
            'http://169.254.169.254/*' => Http::response(['access_token' => 'token-server']),
            'https://akun.blob.core.windows.net/?restype=service&comp=userdelegationkey' => Http::response(
                '<?xml version="1.0"?><UserDelegationKey><SignedOid>oid</SignedOid><SignedTid>tid</SignedTid><SignedStart>2026-12-22T00:00:00Z</SignedStart>'
                .'<SignedExpiry>2026-12-23T00:00:00Z</SignedExpiry><SignedService>b</SignedService><SignedVersion>2022-11-02</SignedVersion><Value>'.base64_encode('kunci').'</Value></UserDelegationKey>',
            ),
        ]);
    }

    public function test_a_file_is_stored_with_the_server_identity_and_its_type(): void
    {
        $this->fakeAzure([self::CONTAINER.'/*' => Http::response('', 201)]);

        $this->assertTrue(Storage::disk('azure')->put('reports/7/foto baru.png', 'ISI'));

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === self::CONTAINER.'/reports/7/foto%20baru.png'
            && $request->hasHeader('Authorization', 'Bearer token-server')
            && $request->hasHeader('x-ms-blob-type', 'BlockBlob')
            && $request->hasHeader('Content-Type', 'image/png')
            && $request->body() === 'ISI');
    }

    public function test_a_failed_upload_returns_false_and_is_reported(): void
    {
        Exceptions::fake();
        $this->fakeAzure([self::CONTAINER.'/*' => Http::response('', 503)]);

        $this->assertFalse(Storage::disk('azure')->put('reports/7/foto.png', 'ISI'));

        Exceptions::assertReported(UnableToWriteFile::class);
    }

    public function test_a_missing_file_reads_as_null_and_deletes_quietly(): void
    {
        Exceptions::fake();
        $this->fakeAzure([
            self::CONTAINER.'/reports/7/hilang.png' => Http::response('', 404),
            self::CONTAINER.'?*' => Http::response('<EnumerationResults><Blobs/><NextMarker/></EnumerationResults>'),
        ]);
        $disk = Storage::disk('azure');

        $this->assertFalse($disk->exists('reports/7/hilang.png'));
        $this->assertNull($disk->get('reports/7/hilang.png'));
        $this->assertTrue($disk->delete('reports/7/hilang.png'));
    }

    public function test_listing_follows_every_page(): void
    {
        $page = fn (string $name, string $next): string => '<EnumerationResults><Blobs><Blob><Name>'.$name.'</Name><Properties><Last-Modified>Tue, 22 Dec 2026 01:00:00 GMT</Last-Modified>'
            .'<Content-Length>3</Content-Length><Content-Type>image/png</Content-Type></Properties></Blob></Blobs><NextMarker>'.$next.'</NextMarker></EnumerationResults>';
        $this->fakeAzure([self::CONTAINER.'?*' => Http::sequence()->push($page('reports/7/a.png', 'lanjut'))->push($page('reports/7/b.png', ''))]);

        $this->assertSame(['reports/7/a.png', 'reports/7/b.png'], Storage::disk('azure')->allFiles('reports/7'));
    }

    public function test_photo_links_open_one_file_for_fifteen_minutes(): void
    {
        $this->travelTo('2026-12-22 03:00:00');
        $this->fakeAzure([]);

        $url = FileUrl::for('reports/7/foto.png');
        FileUrl::for('reports/7/lain.png');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith(self::CONTAINER.'/reports/7/foto.png?', $url);
        $this->assertSame(['r', 'b', 'https', '2026-12-22T03:15:00Z'], [$query['sp'], $query['sr'], $query['spr'], $query['se']]);
        // Checked against Azure itself: this exact field order is what opens the file.
        $this->assertSame(base64_encode(hash_hmac('sha256', "r\n\n2026-12-22T03:15:00Z\n/blob/akun/laporan/reports/7/foto.png\noid\ntid\n2026-12-22T00:00:00Z\n2026-12-23T00:00:00Z\nb\n2022-11-02\n\n\n\n\nhttps\n2022-11-02\nb\n\n\n\n\n\n\n", 'kunci', true)), $query['sig']);
        // The signing key is fetched once, not for every photo.
        Http::assertSentCount(2);
    }
}
