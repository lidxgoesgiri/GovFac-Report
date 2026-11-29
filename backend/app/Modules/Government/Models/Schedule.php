<?php

namespace App\Modules\Government\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Database\Factories\ScheduleFactory;
use App\Modules\Report\Models\Report;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['report_id', 'start_date', 'target_end_date', 'executor_name', 'note', 'created_by'])]
class Schedule extends Model
{
    /** @use HasFactory<ScheduleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'target_end_date' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        // An agreed schedule is a public commitment: it can be moved, never removed.
        static::deleting(fn (): never => throw new LogicException('Jadwal tidak bisa dihapus.'));
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** @return HasMany<ScheduleChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(ScheduleChange::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): ScheduleFactory
    {
        return ScheduleFactory::new();
    }
}
