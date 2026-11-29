<?php

namespace App\Modules\Report\Policies;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Contracts\ReportFeed;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Auth\Access\Response;

/**
 * Penolakan dijawab 404, bukan 403, agar keberadaan laporan tidak bocor
 * kepada pihak yang tidak berhak.
 */
class ReportPolicy
{
    /**
     * Status yang sudah boleh dilihat pemerintah (forwarded dan sesudahnya).
     */
    private const GOVERNMENT_VISIBLE = [
        ReportStatus::Forwarded,
        ReportStatus::GovApproved,
        ReportStatus::Scheduled,
    ];

    public function view(User $user, Report $report): Response
    {
        if ($user->getKey() === $report->reporter_id) {
            return Response::allow();
        }

        $allowed = match ($user->role) {
            UserRole::Admin => true,
            UserRole::Government => in_array($report->status, self::GOVERNMENT_VISIBLE, true),
            // User lain hanya melihat laporan yang tampil di feed komunitas (PBI-11).
            default => in_array($report->status, ReportFeed::VISIBLE_STATUSES, true),
        };

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Report $report): Response
    {
        return $this->ownerOnly($user, $report);
    }

    public function cancel(User $user, Report $report): Response
    {
        return $this->ownerOnly($user, $report);
    }

    /**
     * Admin and government get whatever view() lets them see; citizens only their own reports.
     */
    public function downloadPdf(User $user, Report $report): Response
    {
        return $user->role === UserRole::User ? $this->ownerOnly($user, $report) : $this->view($user, $report);
    }

    /**
     * Someone who may see the report but doesn't own it gets 403; everyone else gets 404, as in view().
     */
    private function ownerOnly(User $user, Report $report): Response
    {
        if ($user->getKey() === $report->reporter_id) {
            return Response::allow();
        }

        return $this->view($user, $report)->allowed() ? Response::deny() : Response::denyAsNotFound();
    }
}
