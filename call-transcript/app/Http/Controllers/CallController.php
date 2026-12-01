<?php

namespace App\Http\Controllers;

use App\Enums\CallStatus;
use App\Jobs\ProcessCall;
use App\Models\ActionItem;
use App\Models\Call;
use App\Models\CallSegment;
use App\Services\CallEraser;
use App\Services\Gemini\Transcript;
use App\Services\Google\DriveDeleteRefused;
use App\Support\AudioFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CallController extends Controller
{
    /**
     * Newest calls first, with optional keyword search over every transcript.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tag' => ['nullable', Rule::in(Transcript::TAGS)],
            'status' => ['nullable', Rule::enum(CallStatus::class)],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));
        // On PostgreSQL this is ILIKE, served by the pg_trgm index on call_segments.text.
        $matches = fn ($segments) => $segments->whereLike('text', '%'.$keyword.'%');

        $calls = Call::query()
            ->when($keyword !== '', fn (Builder $query) => $query
                ->whereHas('segments', $matches)
                ->with(['segments' => fn ($segments) => $matches($segments)->limit(1)]))
            ->when($filters['tag'] ?? null, fn (Builder $query, string $tag) => $query->whereJsonContains('tags', $tag))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderByDesc(DB::raw('coalesce(called_at, created_at)'))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Call $call) => [
                ...$this->summary($call),
                'excerpt' => Str::limit((string) $call->summary, 160),
                'match' => $keyword !== '' ? $call->segments->first()?->text : null,
            ]);

        return Inertia::render('calls/index', [
            'calls' => $calls,
            'filters' => ['q' => $keyword, 'tag' => $filters['tag'] ?? null, 'status' => $filters['status'] ?? null],
            'tags' => Transcript::TAGS,
            'statuses' => array_column(CallStatus::cases(), 'value'),
        ]);
    }

    public function show(Call $call): Response
    {
        $call->load(['segments', 'actionItems']);
        $owner = $call->ownerSpeaker();

        return Inertia::render('calls/show', [
            'call' => [
                ...$this->summary($call),
                'summary' => $call->summary,
                'error' => $call->error_message,
                'one_sided' => $call->one_sided,
                'me_confidence' => $call->me_confidence,
                'audio_url' => $call->audio_path !== null ? route('calls.audio', $call) : null,
                'audio_deleted' => $call->audio_deleted_at !== null,
                'segments' => $call->segments->map(fn (CallSegment $segment) => [
                    'id' => $segment->id,
                    'mine' => $segment->speaker === $owner,
                    'start_ms' => $segment->start_ms,
                    'text' => $segment->text,
                ]),
                'action_items' => $call->actionItems->map(fn (ActionItem $item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'done' => $item->done_at !== null,
                ]),
            ],
        ]);
    }

    /**
     * Streams the local copy to the signed-in owner only, with range requests so the player can seek.
     * No public Drive link is ever created.
     */
    public function audio(Call $call): BinaryFileResponse
    {
        abort_if($call->audio_deleted_at !== null, 410, 'Audio sudah dihapus sesuai masa simpan.');
        abort_if($call->audio_path === null || ! Storage::disk('local')->exists($call->audio_path), 404);

        return response()->file(Storage::disk('local')->path($call->audio_path), [
            'Content-Type' => AudioFormat::mimeType($call->file_name) ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function retry(Call $call): RedirectResponse
    {
        $reset = Call::query()->whereKey($call->id)->where('status', CallStatus::Failed)
            ->update(['status' => CallStatus::Pending, 'error_message' => null]);

        if ($reset === 1) {
            ProcessCall::dispatch($call->id);
        }

        return back()->with('success', 'Panggilan masuk antrean lagi.');
    }

    /**
     * Swaps which speaker is shown as "Saya".
     */
    public function swapSpeakers(Call $call): RedirectResponse
    {
        $call->update(['speakers_swapped' => ! $call->speakers_swapped]);

        return back();
    }

    public function destroy(Call $call, CallEraser $eraser): RedirectResponse
    {
        if ($call->status === CallStatus::Processing) {
            return back()->with('error', 'Panggilan sedang diproses. Hapus setelah prosesnya selesai.');
        }

        try {
            $eraser->erase($call);
        } catch (DriveDeleteRefused) {
            return back()->with('error', 'Google Drive menolak menghapus rekaman karena service account bukan pemilik file. Hapus file itu di Drive, lalu ulangi.');
        }

        return to_route('calls.index')->with('success', 'Panggilan dan rekamannya sudah dihapus permanen.');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Call $call): array
    {
        return [
            'id' => $call->id,
            'label' => $call->label(),
            'phone_number' => $call->phone_number,
            'called_at' => ($call->called_at ?? $call->created_at)?->toIso8601String(),
            'duration_seconds' => $call->duration_seconds,
            'status' => $call->status->value,
            'tags' => $call->tags ?? [],
        ];
    }
}
