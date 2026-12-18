<?php

namespace App\Modules\CallTranscript\Services\Gemini;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Sends a hotline recording to Gemini through the Files API (inline audio is capped at 20 MB)
 * and asks for the transcript, suggested title, bulleted summary, category, tags and action items
 * in one request with a response schema.
 */
class GeminiTranscriber
{
    private const API = 'https://generativelanguage.googleapis.com';

    /**
     * @return array{name: string, uri: string} the uploaded file, ready to be used in a prompt
     */
    public function upload(string $path, string $mimeType, string $displayName): array
    {
        $start = $this->request()
            ->withHeaders([
                'X-Goog-Upload-Protocol' => 'resumable',
                'X-Goog-Upload-Command' => 'start',
                'X-Goog-Upload-Header-Content-Length' => (string) filesize($path),
                'X-Goog-Upload-Header-Content-Type' => $mimeType,
            ])
            ->post(self::API.'/upload/v1beta/files', ['file' => ['display_name' => $displayName]])
            ->throw();

        $file = Http::timeout(300)
            ->withHeaders(['X-Goog-Upload-Offset' => '0', 'X-Goog-Upload-Command' => 'upload, finalize'])
            ->withBody(Utils::streamFor(fopen($path, 'rb')), $mimeType)
            ->post($start->header('X-Goog-Upload-URL'))
            ->throw()
            ->json('file');

        // Audio is usually ACTIVE at once; give a long recording up to a minute.
        for ($attempt = 0; ($file['state'] ?? null) === 'PROCESSING' && $attempt < 30; $attempt++) {
            Sleep::for(2)->seconds();
            $file = $this->request()->get(self::API.'/v1beta/'.$file['name'])->throw()->json();
        }

        if (($file['state'] ?? null) !== 'ACTIVE') {
            throw new RuntimeException('Gemini gagal menyiapkan file audio (status '.($file['state'] ?? 'tidak diketahui').').');
        }

        return ['name' => $file['name'], 'uri' => $file['uri']];
    }

    /**
     * @param  list<string>  $availableTags  tag names from the tags table
     */
    public function transcribe(string $fileUri, string $mimeType, array $availableTags = []): Transcript
    {
        $model = config('services.gemini.model');

        $text = $this->request()
            ->timeout(300)
            ->post(self::API."/v1beta/models/{$model}:generateContent", [
                'contents' => [[
                    'role' => 'user',
                    'parts' => [
                        ['file_data' => ['mime_type' => $mimeType, 'file_uri' => $fileUri]],
                        ['text' => $this->prompt($availableTags)],
                    ],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => Transcript::schema($availableTags),
                    'temperature' => 0.2,
                ],
            ])
            ->throw()
            ->json('candidates.0.content.parts.0.text');

        $data = is_string($text) ? json_decode($text, true) : null;

        if (! is_array($data)) {
            throw new RuntimeException('Gemini tidak mengembalikan JSON yang valid.');
        }

        return Transcript::fromArray($data, $availableTags);
    }

    /**
     * A file that is already gone (Gemini drops files after 48 hours) counts as deleted.
     */
    public function delete(string $fileName): void
    {
        $response = $this->request(sendsAudio: false)->delete(self::API.'/v1beta/'.$fileName);

        if (! $response->notFound()) {
            $response->throw();
        }
    }

    /**
     * @param  list<string>  $availableTags
     */
    private function prompt(array $availableTags): string
    {
        $tagInstruction = $availableTags === []
            ? '7. Kosongkan suggested_tags karena belum ada daftar tagar tersedia.'
            : '7. Pilih maksimal 5 tagar yang paling relevan di suggested_tags hanya dari daftar berikut: '.implode(', ', $availableTags).'. Kosongkan bila tidak ada yang cocok.';

        return <<<TEXT
            Ini adalah rekaman panggilan telepon pada layanan hotline pengaduan fasilitas umum (Benahi), dalam Bahasa Indonesia.

            1. Transkripsikan seluruh percakapan dalam Bahasa Indonesia. Pisahkan per giliran bicara menjadi segmen, beri label pembicara "petugas" (petugas penerima hotline) atau "penelepon" (warga yang menelepon), dan isi start_seconds serta end_seconds dari awal rekaman.
            2. Isi speaker_confidence antara 0 dan 1 sebagai tingkat keyakinan identifikasi pembicara petugas vs penelepon.
            3. Isi one_sided dengan true bila hanya satu suara yang terekam.
            4. Buat judul singkat dan jelas (maksimal 120 karakter) di suggested_title yang merangkum inti panggilan.
            5. Tulis ringkasan berpoin di summary (gunakan awalan "- " per baris, 2 sampai 5 poin singkat) berisi inti laporan, lokasi/detail penting, dan tindak lanjut bila ada.
            6. Tentukan kategori panggilan di category:
               - "facility_report": laporan kerusakan atau masalah fasilitas umum / infrastruktur.
               - "information": pertanyaan atau permintaan informasi layanan.
               - "complaint_other": keluhan di luar kerusakan fasilitas umum.
               - "not_relevant": panggilan salah sambung, spam, atau tidak relevan.
            {$tagInstruction}
            8. Tulis tugas, janji, atau tindak lanjut konkret bagi petugas di action_items. Kosongkan bila tidak ada.

            Jangan menambahkan isi yang tidak ada di rekaman.
            TEXT;
    }

    private function request(bool $sendsAudio = true): PendingRequest
    {
        $key = config('services.gemini.key');

        if (blank($key)) {
            throw new RuntimeException('GEMINI_API_KEY belum diisi.');
        }

        if ($sendsAudio && ! config('services.gemini.paid_tier') && ! config('services.gemini.allow_free_tier')) {
            throw new RuntimeException('Billing Gemini (paid tier) belum dikonfirmasi: isi GEMINI_PAID_TIER=true setelah billing aktif, atau GEMINI_ALLOW_FREE_TIER=true untuk uji coba lokal.');
        }

        // The key goes in a header, never in the URL, so it cannot end up in logs or error messages.
        return Http::withHeaders(['x-goog-api-key' => $key])->timeout(60);
    }
}
