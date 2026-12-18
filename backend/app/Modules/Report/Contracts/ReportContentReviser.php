<?php

namespace App\Modules\Report\Contracts;

use App\Modules\Report\Models\Report;

/**
 * Lets the AiValidation module apply sanitized typo/tag polish directly to a report
 * without advancing its revision or bypassing Report module rules.
 */
interface ReportContentReviser
{
    /**
     * Updates title, description, and/or tags when sanitized values differ from the current ones.
     *
     * @param  list<string>|null  $tags
     * @return bool true when at least one field was actually updated
     */
    public function reviseContent(Report $report, ?string $title = null, ?string $description = null, ?array $tags = null): bool;
}
