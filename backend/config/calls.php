<?php

$audioRetentionDays = (int) (env('HOTLINE_AUDIO_RETENTION_DAYS') ?: env('CALL_AUDIO_RETENTION_DAYS') ?: 90);
$transcriptRetentionDays = (int) (env('HOTLINE_TRANSCRIPT_RETENTION_DAYS') ?: env('CALL_TRANSCRIPT_RETENTION_DAYS') ?: 90);

return [

    /*
    |--------------------------------------------------------------------------
    | Masa simpan rekaman & transkrip hotline
    |--------------------------------------------------------------------------
    |
    | Audio (di Drive, salinan lokal, dan Gemini) dihapus setelah
    | audio_retention_days (default 90 hari). Seluruh panggilan beserta
    | transkripnya dihapus setelah transcript_retention_days.
    |
    */

    'audio_retention_days' => max(1, $audioRetentionDays),

    'transcript_retention_days' => max(1, $transcriptRetentionDays),

    /*
    |--------------------------------------------------------------------------
    | Antrean transkripsi
    |--------------------------------------------------------------------------
    |
    | Koneksi antrean untuk job ProcessCall, dibaca worker calls-worker.
    | Kosong berarti redis-calls, yang retry_after-nya (660 detik) lebih lama
    | dari timeout job (600 detik). Jangan memakai koneksi dengan retry_after
    | lebih pendek seperti database (90 detik): job yang masih berjalan akan
    | diambil worker kedua, sehingga Gemini terpanggil dua kali.
    |
    */

    'queue_connection' => env('CALL_QUEUE_CONNECTION') ?: 'redis-calls',

];
