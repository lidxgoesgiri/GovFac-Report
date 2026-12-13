<?php

namespace App\Modules\Report\Contracts;

use Carbon\CarbonInterface;

/**
 * The government's signed approval of a report, as the report PDF prints it.
 */
final readonly class ReportApproval
{
    /**
     * @param  string  $signaturePath  path of the signature image on the default disk
     * @param  string|null  $documentPath  path of the signed PDF on the default disk; null only while it is being written
     */
    public function __construct(
        public string $signerName,
        public string $signerTitle,
        public CarbonInterface $signedAt,
        public string $signaturePath,
        public ?string $documentPath,
    ) {}
}
