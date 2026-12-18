<?php

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('reports.{reportId}', function (User $user, int $reportId): bool {
    $report = Report::query()->select(['id', 'reporter_id'])->find($reportId);

    if ($report === null) {
        return false;
    }

    return $user->getKey() === $report->reporter_id || $user->role === UserRole::Admin;
});

Broadcast::channel('users.{userId}.reports', function (User $user, int $userId): bool {
    return $user->getKey() === $userId;
});
