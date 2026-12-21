<?php

namespace App\Modules\Report\Contracts;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;

/**
 * Pintu pembuatan laporan dari modul lain (seperti Hotline Pengaduan).
 *
 * Laporan dari hotline langsung masuk status `admin_review` tanpa melalui
 * `ai_validation` dan diperbolehkan tanpa lampiran foto.
 */
interface ReportCreator
{
    /**
     * Buat laporan dari panggilan hotline yang langsung berstatus `admin_review`.
     *
     * @param  array{title: string, description: string, tags: list<string>, latitude?: float|null, longitude?: float|null, location?: string|null}  $data
     */
    public function createFromHotline(User $actor, array $data): Report;
}
