<?php

namespace App\Modules\CallTranscript\Console\Commands;

use App\Modules\CallTranscript\Services\CallEraser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('calls:purge-expired')]
#[Description('Hapus audio dan transkrip yang melewati masa simpan')]
class PurgeExpiredCalls extends Command
{
    public function handle(CallEraser $eraser): int
    {
        $eraser->purgeExpired();

        return self::SUCCESS;
    }
}
