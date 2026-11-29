<?php

namespace App\Modules\Government\Models;

use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry of the schedule audit log. Append-only.
 */
#[Fillable(['schedule_id', 'old_start_date', 'old_target_end_date', 'new_start_date', 'new_target_end_date', 'reason', 'changed_by'])]
class ScheduleChange extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_start_date' => 'immutable_date',
            'old_target_end_date' => 'immutable_date',
            'new_start_date' => 'immutable_date',
            'new_target_end_date' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Catatan perubahan jadwal tidak bisa diubah.'));
        static::deleting(fn (): never => throw new LogicException('Catatan perubahan jadwal tidak bisa dihapus.'));
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
