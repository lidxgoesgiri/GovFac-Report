<?php

namespace App\Modules\Government\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Database\Factories\GovApprovalFactory;
use App\Modules\Report\Models\Report;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['report_id', 'signer_id', 'signer_name', 'signer_title', 'signature_path', 'document_path', 'document_hash', 'signed_at'])]
class GovApproval extends Model
{
    /** @use HasFactory<GovApprovalFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // An approval cannot be revoked.
        static::deleting(fn (): never => throw new LogicException('Persetujuan pemerintah tidak bisa dihapus.'));
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    protected static function newFactory(): GovApprovalFactory
    {
        return GovApprovalFactory::new();
    }
}
