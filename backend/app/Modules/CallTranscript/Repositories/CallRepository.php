<?php

namespace App\Modules\CallTranscript\Repositories;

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
     * Newest calls first. With a keyword, only calls whose transcript contains it, each with its
     * first matching segment loaded. On PostgreSQL the search is ILIKE, served by the pg_trgm index.
     *
     * @return LengthAwarePaginator<int, Call>
     */
    public function paginate(string $keyword, ?string $tag, ?CallStatus $status, int $perPage): LengthAwarePaginator
    {
        $matches = fn (Builder|HasMany $segments) => $segments->whereLike('text', '%'.$keyword.'%');

        return Call::query()
            ->when($keyword !== '', fn (Builder $query) => $query
                ->whereHas('segments', $matches)
                ->with(['segments' => fn (HasMany $segments) => $matches($segments)->limit(1)]))
            ->when($tag !== null, fn (Builder $query) => $query->whereJsonContains('tags', $tag))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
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
    public function findWithTranscriptOrFail(int $id): Call
    {
        return Call::query()->with(['segments', 'actionItems'])->findOrFail($id);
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

    public function markFailed(int $id, string $message): void
    {
        Call::query()->whereKey($id)->update(['status' => CallStatus::Failed, 'error_message' => $message]);
    }

    /**
     * @return bool whether the call had failed and is now pending again
     */
    public function resetFailed(int $id): bool
    {
        return Call::query()->whereKey($id)->where('status', CallStatus::Failed)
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
                'summary' => $transcript->summary,
                'tags' => $transcript->tags,
                'me_speaker' => $transcript->meSpeaker,
                'me_confidence' => $transcript->meConfidence,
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
