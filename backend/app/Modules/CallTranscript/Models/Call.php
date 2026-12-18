<?php

namespace App\Modules\CallTranscript\Models;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Database\Factories\CallFactory;
use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Support\PhoneMasker;
use App\Modules\Report\Models\Report;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One hotline phone recording found in the Drive inbox, and what Gemini made of it.
 */
#[Fillable([
    'drive_file_id', 'file_name', 'md5_checksum', 'size_bytes', 'phone_number', 'contact_name', 'called_at',
    'observed_at', 'stable_at', 'status', 'error_message', 'audio_path', 'audio_deleted_at', 'drive_deleted_at',
    'gemini_file_name', 'duration_seconds', 'summary', 'category', 'suggested_title', 'suggested_tags', 'tags',
    'me_speaker', 'me_confidence', 'one_sided', 'speakers_swapped', 'processed_at', 'report_id', 'converted_by',
])]
class Call extends Model
{
    /** @use HasFactory<CallFactory> */
    use HasFactory;

    public const SPEAKER_STAFF = 'petugas';

    public const SPEAKER_CALLER = 'penelepon';

    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CallStatus::class,
            'category' => CallCategory::class,
            'size_bytes' => 'integer',
            'called_at' => 'datetime',
            'observed_at' => 'datetime',
            'stable_at' => 'datetime',
            'audio_deleted_at' => 'datetime',
            'drive_deleted_at' => 'datetime',
            'processed_at' => 'datetime',
            'duration_seconds' => 'integer',
            'suggested_tags' => 'array',
            'tags' => 'array',
            'me_confidence' => 'float',
            'one_sided' => 'boolean',
            'speakers_swapped' => 'boolean',
            'report_id' => 'integer',
            'converted_by' => 'integer',
        ];
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_id');
    }

    /** @return BelongsTo<User, $this> */
    public function converter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    /** @return HasMany<CallSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(CallSegment::class)->orderBy('position');
    }

    /** @return HasMany<ActionItem, $this> */
    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class)->orderBy('position');
    }

    /**
     * Resolves a stored segment speaker into 'petugas' or 'penelepon', taking speakers_swapped into account.
     * Supports both hotline labels ('petugas'/'penelepon') and legacy labels ('A'/'B').
     */
    public function resolvedSpeaker(string $speaker): string
    {
        $isStaff = match ($speaker) {
            self::SPEAKER_STAFF => true,
            self::SPEAKER_CALLER => false,
            default => $speaker === ($this->me_speaker ?? 'A'),
        };

        if ($this->speakers_swapped) {
            $isStaff = ! $isStaff;
        }

        return $isStaff ? self::SPEAKER_STAFF : self::SPEAKER_CALLER;
    }

    public function maskedPhoneNumber(): ?string
    {
        return PhoneMasker::mask($this->phone_number);
    }

    /**
     * Suggested title, else contact name, else raw phone number, else file name.
     */
    public function label(): string
    {
        return $this->suggested_title ?? $this->contact_name ?? $this->phone_number ?? $this->file_name;
    }

    /**
     * Label safe for list views without exposing the raw caller phone number.
     */
    public function maskedLabel(): string
    {
        return $this->suggested_title ?? $this->contact_name ?? $this->maskedPhoneNumber() ?? $this->file_name;
    }

    protected static function newFactory(): CallFactory
    {
        return CallFactory::new();
    }
}
