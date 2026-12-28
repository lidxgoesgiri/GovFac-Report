<?php

namespace App\Modules\CallTranscript\Repositories;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Services\Gemini\Transcript;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class CallRepository
{
    /**
     * Newest calls first. With a keyword, only calls whose title, summary or transcript contains it, each
     * with its first matching segment loaded. On PostgreSQL the search is ILIKE; a pg_trgm index serves the transcript.
     *
     * @return LengthAwarePaginator<int, Call>
     */
    public function paginate(
        string $keyword,
        ?CallCategory $category,
        ?string $tag,
        ?CallStatus $status,
        int $perPage,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): LengthAwarePaginator {
        $matches = fn (Builder|HasMany $segments) => $segments->whereLike('text', '%'.$keyword.'%');

        return Call::query()
            ->with(['report:id,code,title,status', 'converter:id,name'])
            ->when($keyword !== '', fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereLike('suggested_title', '%'.$keyword.'%')
                    ->orWhereLike('summary', '%'.$keyword.'%')
                    ->orWhereHas('segments', $matches))
                ->with(['segments' => fn (HasMany $segments) => $matches($segments)->limit(1)]))
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->when($tag !== null, fn (Builder $query) => $query->whereJsonContains('suggested_tags', $tag))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($from !== null, fn (Builder $query) => $query->where(DB::raw('coalesce(called_at, created_at)'), '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where(DB::raw('coalesce(called_at, created_at)'), '<=', $to))
            ->orderByDesc(DB::raw('coalesce(called_at, created_at)'))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function findOrFail(int $id): Call
    {
        return Call::query()->findOrFail($id);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function lockByIdOrFail(int $id): Call
    {
        return Call::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function findWithTranscriptOrFail(int $id): Call
    {
        return Call::query()->with(['segments', 'actionItems.doneBy:id,name', 'report:id,code,title,status', 'converter:id,name'])->findOrFail($id);
    }

    public function markConverted(Call $call, int $reportId, int $convertedBy): void
    {
        $call->update([
            'report_id' => $reportId,
            'converted_by' => $convertedBy,
        ]);
    }

    /**
     * The row of a Drive file, new and unsaved when the file was never seen.
     */
    public function forDriveFile(string $driveFileId): Call
    {
        return Call::query()->firstOrNew(['drive_file_id' => $driveFileId]);
    }

    /**
     * Pending files first seen before the given moment and not yet confirmed as fully uploaded.
     * Iterated by id, not by offset, because rows leave the filter as they are confirmed.
     *
     * @return LazyCollection<int, Call>
     */
    public function awaitingSecondLook(CarbonInterface $seenBefore): LazyCollection
    {
        return Call::query()
            ->where('status', CallStatus::Pending)
            ->whereNull('stable_at')
            ->where('observed_at', '<', $seenBefore)
            ->lazyById();
    }

    /**
     * Moves the call to processing when its status is one of the given ones.
     *
     * @param  list<CallStatus>  $from
     * @return bool whether this caller got the call
     */
    public function claim(int $id, array $from): bool
    {
        return Call::query()->whereKey($id)->whereIn('status', $from)
            ->update(['status' => CallStatus::Processing, 'error_message' => null]) === 1;
    }

    /**
     * Only a call still pending or processing: a late failure, such as an attempt that timed out
     * after the transcript was stored, never overwrites a finished call.
     */
    public function markFailed(int $id, string $message): void
    {
        Call::query()->whereKey($id)->whereIn('status', [CallStatus::Pending, CallStatus::Processing])
            ->update(['status' => CallStatus::Failed, 'error_message' => $message]);
    }

    /**
     * Pending again when the call failed, or when it was confirmed as uploaded but has not moved
     * since the given moment. The update refreshes updated_at, so a stuck call is requeued at most
     * once per period.
     *
     * @return bool whether the call may be queued again
     */
    public function resetForRetry(int $id, CarbonInterface $stuckSince): bool
    {
        return Call::query()->whereKey($id)
            ->where(fn (Builder $query) => $query
                ->where('status', CallStatus::Failed)
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', CallStatus::Pending)
                    ->whereNotNull('stable_at')
                    ->where('updated_at', '<', $stuckSince)))
            ->update(['status' => CallStatus::Pending, 'error_message' => null]) === 1;
    }

    /**
     * Replaces the segments and action items with Gemini's result and marks the call done.
     */
    public function storeTranscript(Call $call, Transcript $transcript): void
    {
        DB::transaction(function () use ($call, $transcript): void {
            $call->segments()->delete();
            $call->actionItems()->delete();

            $call->segments()->createMany(array_map(
                fn (array $segment, int $position): array => [...$segment, 'position' => $position],
                $transcript->segments,
                array_keys($transcript->segments),
            ));

            $call->actionItems()->createMany(array_map(
                fn (string $description, int $position): array => ['description' => $description, 'position' => $position],
                $transcript->actionItems,
                array_keys($transcript->actionItems),
            ));

            $call->update([
                'status' => CallStatus::Done,
                'suggested_title' => $transcript->suggestedTitle,
                'summary' => $transcript->summary,
                'category' => $transcript->category,
                'suggested_tags' => $transcript->suggestedTags,
                'me_confidence' => $transcript->speakerConfidence,
                'one_sided' => $transcript->oneSided,
                'duration_seconds' => $transcript->durationSeconds(),
                'processed_at' => now(),
            ]);
        });
    }

    /**
     * Calls made before the given moment. The call time is the one in the file name, else when the
     * file was first seen, as in the feed.
     *
     * @return LazyCollection<int, Call>
     */
    public function calledBefore(CarbonInterface $moment): LazyCollection
    {
        return Call::query()->where(DB::raw('coalesce(called_at, created_at)'), '<', $moment)->lazyById();
    }

    /**
     * Finished calls made before the given moment whose audio is still kept here or in Drive.
     *
     * @return LazyCollection<int, Call>
     */
    public function finishedWithAudioBefore(CarbonInterface $moment): LazyCollection
    {
        return Call::query()
            ->where(DB::raw('coalesce(called_at, created_at)'), '<', $moment)
            ->whereIn('status', [CallStatus::Done, CallStatus::Failed])
            ->where(fn (Builder $query) => $query->whereNull('audio_deleted_at')->orWhereNull('drive_deleted_at'))
            ->lazyById();
    }
}
