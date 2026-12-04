<?php

namespace App\Modules\CallTranscript\Console\Commands;

use App\Modules\CallTranscript\Services\DriveInbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('calls:poll-drive')]
#[Description('Ambil rekaman baru dari folder Drive Call_Recordings_Inbox')]
class PollDriveInbox extends Command
{
    public function handle(DriveInbox $inbox): int
    {
        if (! $inbox->isConfigured()) {
            $this->warn('Google Drive belum dikonfigurasi: isi GOOGLE_SERVICE_ACCOUNT_JSON dan DRIVE_INBOX_FOLDER_ID.');

            return self::SUCCESS;
        }

        $inbox->poll();

        return self::SUCCESS;
    }
}
