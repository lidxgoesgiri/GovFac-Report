<?php

namespace App\Modules\Community\Services;

use App\Modules\Community\Repositories\ReportLikeRepository;
use App\Modules\Report\Contracts\ReportLikeLookup;

class EloquentReportLikeLookup implements ReportLikeLookup
{
    public function __construct(private readonly ReportLikeRepository $likes) {}

    public function likedBy(int $reportId, int $userId): bool
    {
        return $this->likes->likedReportIds($userId, [$reportId]) !== [];
    }
}
