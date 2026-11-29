<?php

namespace App\Modules\Report\Contracts;

use App\Modules\Report\Models\Report;

/**
 * Renders the report PDF of PBI-10 for other modules, such as the signed copy of PBI-20.
 */
interface ReportPdfRenderer
{
    /**
     * @param  Report  $report  with photos, tags and reporter loaded
     * @return string the PDF bytes
     */
    public function render(Report $report): string;
}
