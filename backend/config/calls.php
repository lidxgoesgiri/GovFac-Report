<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pemilik dashboard transkrip panggilan
    |--------------------------------------------------------------------------
    |
    | Hanya akun GovFac dengan ID ini yang bisa membuka transkrip panggilan.
    | Selama kosong, tidak ada yang bisa membukanya. Pemilik tidak dikenali
    | lewat email karena registrasi terbuka: siapa pun bisa lebih dulu
    | mendaftar dengan email pemilik.
    |
    */

    'owner_user_id' => env('OWNER_USER_ID'),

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
    | Koneksi antrean untuk job ProcessCall. Kosong berarti koneksi bawaan
    | (QUEUE_CONNECTION). Di Docker diisi redis-calls, yang dibaca worker
    | calls-worker dengan timeout 600 detik.
    |
    */

    'queue_connection' => env('CALL_QUEUE_CONNECTION'),

];
