<?php

namespace App\Modules\AiValidation\Contracts;

final readonly class AiContentCorrection
{
    /**
     * @param  list<string>|null  $tags
     * @param  list<string>  $summary
     */
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?array $tags = null,
        public array $summary = [],
    ) {}
}
