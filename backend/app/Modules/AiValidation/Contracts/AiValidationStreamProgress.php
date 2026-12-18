<?php

namespace App\Modules\AiValidation\Contracts;

final readonly class AiValidationStreamProgress
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $stage,
        public ?string $verdict = null,
        public ?string $criticality = null,
        public ?float $score = null,
        public array $reasons = [],
        public ?string $model = null,
    ) {}
}
