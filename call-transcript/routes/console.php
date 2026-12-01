<?php

use App\Services\CallEraser;
use App\Services\DriveInbox;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('calls:poll-drive', function (DriveInbox $inbox): void {
    if (blank(config('services.drive.credentials')) || blank(config('services.drive.inbox_folder_id'))) {
        $this->warn('Google Drive belum dikonfigurasi: isi GOOGLE_SERVICE_ACCOUNT_JSON dan DRIVE_INBOX_FOLDER_ID.');

        return;
    }

    $inbox->poll();
})->purpose('Ambil rekaman baru dari folder Drive Call_Recordings_Inbox');

Artisan::command('calls:purge-expired', function (CallEraser $eraser): void {
    $eraser->purgeExpired();
})->purpose('Hapus audio dan transkrip yang melewati masa simpan');

Schedule::command('calls:poll-drive')->everyMinute()->withoutOverlapping();
Schedule::command('calls:purge-expired')->dailyAt('02:00')->timezone('Asia/Jakarta')->withoutOverlapping();
