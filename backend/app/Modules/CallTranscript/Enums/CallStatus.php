<?php

namespace App\Modules\CallTranscript\Enums;

enum CallStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Done = 'done';
    case Failed = 'failed';
}
