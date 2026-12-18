<?php

namespace App\Modules\AiValidation\Contracts;

use App\Modules\Report\Models\Report;

interface StreamingAiValidator extends AiValidator
{
    /**
     * Validates a report while emitting live progress updates as the provider streams tokens.
     *
     * @param  callable(AiValidationStreamProgress): void  $onProgress
     */
    public function validateStreaming(Report $report, callable $onProgress): AiValidationResult;
}
