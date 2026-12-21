<?php

namespace App\Modules\Report\Providers;

use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Report\Contracts\ReportContentReviser;
use App\Modules\Report\Contracts\ReportCreator;
use App\Modules\Report\Contracts\ReportCriticalityWriter;
use App\Modules\Report\Contracts\ReportDuplicates;
use App\Modules\Report\Contracts\ReportFeed;
use App\Modules\Report\Contracts\ReportLikeCounter;
use App\Modules\Report\Contracts\ReportPdfRenderer;
use App\Modules\Report\Contracts\ReportReview;
use App\Modules\Report\Contracts\ReportStatistics;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Contracts\TagCatalog;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Policies\ReportPolicy;
use App\Modules\Report\Repositories\TagRepository;
use App\Modules\Report\Services\EloquentGovernmentReports;
use App\Modules\Report\Services\EloquentReportContentReviser;
use App\Modules\Report\Services\EloquentReportCreator;
use App\Modules\Report\Services\EloquentReportCriticalityWriter;
use App\Modules\Report\Services\EloquentReportDuplicates;
use App\Modules\Report\Services\EloquentReportFeed;
use App\Modules\Report\Services\EloquentReportLikeCounter;
use App\Modules\Report\Services\EloquentReportReview;
use App\Modules\Report\Services\EloquentReportStatistics;
use App\Modules\Report\Services\EloquentReportStatusService;
use App\Modules\Report\Services\ReportPdfService;
use App\Modules\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

class ReportServiceProvider extends ModuleServiceProvider
{
    /**
     * Daftarkan binding Contracts => implementasi milik modul ini.
     *
     * @var array<class-string, class-string>
     */
    protected array $contracts = [
        ReportCreator::class => EloquentReportCreator::class,
        ReportContentReviser::class => EloquentReportContentReviser::class,
        ReportStatusService::class => EloquentReportStatusService::class,
        ReportStatistics::class => EloquentReportStatistics::class,
        ReportCriticalityWriter::class => EloquentReportCriticalityWriter::class,
        ReportDuplicates::class => EloquentReportDuplicates::class,
        ReportFeed::class => EloquentReportFeed::class,
        ReportLikeCounter::class => EloquentReportLikeCounter::class,
        ReportReview::class => EloquentReportReview::class,
        GovernmentReports::class => EloquentGovernmentReports::class,
        ReportPdfRenderer::class => ReportPdfService::class,
        TagCatalog::class => TagRepository::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Report::class, ReportPolicy::class);
    }
}
