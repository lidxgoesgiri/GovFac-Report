<?php

namespace App\Modules\Government\Providers;

use App\Modules\Government\Contracts\ReportSchedules;
use App\Modules\Government\Services\EloquentReportSchedules;
use App\Modules\Government\Services\GovApprovalLookup;
use App\Modules\Report\Contracts\ReportApprovalLookup;
use App\Modules\Shared\Providers\ModuleServiceProvider;

class GovernmentServiceProvider extends ModuleServiceProvider
{
    /**
     * Daftarkan binding Contracts => implementasi milik modul ini.
     *
     * @var array<class-string, class-string>
     */
    protected array $contracts = [
        ReportApprovalLookup::class => GovApprovalLookup::class,
        ReportSchedules::class => EloquentReportSchedules::class,
    ];
}
