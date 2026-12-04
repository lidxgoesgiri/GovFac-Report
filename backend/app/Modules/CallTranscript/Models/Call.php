<?php

namespace App\Modules\CallTranscript\Models;

use App\Modules\CallTranscript\Database\Factories\CallFactory;
use App\Modules\CallTranscript\Enums\CallStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One phone recording found in the owner's Drive inbox, and what Gemini made of it.
 */
#[Fillable([
    'drive_file_id', 'file_name', 'md5_checksum', 'size_bytes', 'phone_number', 'contact_name', 'called_at',
    'observed_at', 'stable_at', 'status', 'error_message', 'audio_path', 'audio_deleted_at', 'drive_deleted_at',
    'gemini_file_name', 'duration_seconds', 'summary', 'tags', 'me_speaker', 'me_confidence', 'one_sided',
    'speakers_swapped', 'processed_at',
])]
class Call extends Model
{
    /** @use HasFactory<CallFactory> */
    use HasFactory;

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
            'size_bytes' => 'integer',
            'called_at' => 'datetime',
            'observed_at' => 'datetime',
            'stable_at' => 'datetime',
            'audio_deleted_at' => 'datetime',
            'drive_deleted_at' => 'datetime',
            'processed_at' => 'datetime',
            'duration_seconds' => 'integer',
            'tags' => 'array',
            'me_confidence' => 'float',
            'one_sided' => 'boolean',
            'speakers_swapped' => 'boolean',
        ];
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
     * The speaker (A or B) shown as "Saya": Gemini's guess, flipped when the owner swapped the labels.
     */
    public function ownerSpeaker(): string
    {
        $guess = $this->me_speaker ?? 'A';

        if (! $this->speakers_swapped) {
            return $guess;
        }

        return $guess === 'A' ? 'B' : 'A';
    }

    /**
     * Contact name, else phone number, else the file name.
     */
    public function label(): string
    {
        return $this->contact_name ?? $this->phone_number ?? $this->file_name;
    }

    protected static function newFactory(): CallFactory
    {
        return CallFactory::new();
    }
}
