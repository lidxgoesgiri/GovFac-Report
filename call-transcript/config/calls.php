<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Owner
    |--------------------------------------------------------------------------
    |
    | The one Google account allowed to sign in. Everyone else is turned away,
    | because recordings and transcripts are private.
    |
    */

    'owner_email' => env('OWNER_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Audio is deleted (Drive, local copy, Gemini) after this many days.
    | The whole call, transcript included, is deleted after the second limit.
    |
    */

    'audio_retention_days' => (int) env('AUDIO_RETENTION_DAYS', 7),

    'transcript_retention_days' => (int) env('TRANSCRIPT_RETENTION_DAYS', 90),

];
