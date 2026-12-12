<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pemilik dashboard transkrip panggilan
    |--------------------------------------------------------------------------
    |
    | Hanya akun GovFac dengan email ini yang bisa membuka transkrip panggilan.
    | Selama kosong, tidak ada yang bisa membukanya.
    |
    */

    'owner_email' => env('OWNER_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Masa simpan
    |--------------------------------------------------------------------------
    |
    | Audio (di Drive, salinan lokal, dan Gemini) dihapus setelah
    | audio_retention_days. Seluruh panggilan beserta transkripnya dihapus
    | setelah transcript_retention_days.
    |
    */

    'audio_retention_days' => (int) env('CALL_AUDIO_RETENTION_DAYS', 7),

    'transcript_retention_days' => (int) env('CALL_TRANSCRIPT_RETENTION_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Antrean transkripsi
    |--------------------------------------------------------------------------
    |
    | Koneksi antrean untuk job ProcessCall, dibaca worker calls-worker.
    | Kosong berarti redis-calls, yang retry_after-nya (660 detik) lebih lama
    | dari timeout job (600 detik). Jangan memakai koneksi dengan retry_after
    | lebih pendek seperti database (90 detik): job yang masih berjalan akan
    | diambil worker kedua, sehingga Gemini dan Telegram terpanggil dua kali.
    |
    */

    'queue_connection' => env('CALL_QUEUE_CONNECTION') ?: 'redis-calls',

];
