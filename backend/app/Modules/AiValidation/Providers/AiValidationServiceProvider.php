<?php

namespace App\Modules\AiValidation\Providers;

use App\Modules\AiValidation\Contracts\AiValidationReader;
use App\Modules\AiValidation\Contracts\AiValidator;
use App\Modules\AiValidation\Listeners\QueueReportValidation;
use App\Modules\AiValidation\Services\EloquentAiValidationReader;
use App\Modules\AiValidation\Services\GeminiAiValidator;
use App\Modules\AiValidation\Services\RuleBasedAiValidator;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Shared\Providers\ModuleServiceProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;

class AiValidationServiceProvider extends ModuleServiceProvider
{
    /**
     * Daftarkan binding Contracts => implementasi milik modul ini.
     *
     * @var array<class-string, class-string>
     */
    protected array $contracts = [
        AiValidationReader::class => EloquentAiValidationReader::class,
    ];

    public function register(): void
    {
        parent::register();

        // SCRUM-81: Gemini once GEMINI_API_KEY is set. Without a key (local development, tests) we keep the rule-based validator.
        // Resolved on every use, so the key is read when a job runs rather than when the app boots.
        $this->app->bind(AiValidator::class, fn (Application $app): AiValidator => filled(config('services.gemini.key'))
            ? $app->make(GeminiAiValidator::class)
            : $app->make(RuleBasedAiValidator::class));
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(ReportSubmitted::class, QueueReportValidation::class);
    }
}
