<?php

namespace App\Modules\CallTranscript\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CallTranscript\Http\Requests\CallListRequest;
use App\Modules\CallTranscript\Http\Resources\CallListItemResource;
use App\Modules\CallTranscript\Http\Resources\CallResource;
use App\Modules\CallTranscript\Services\CallService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CallController extends Controller
{
    public function __construct(private readonly CallService $calls) {}

    /**
     * GET /api/v1/admin/calls
     */
    public function index(CallListRequest $request): AnonymousResourceCollection
    {
        return CallListItemResource::collection(
            $this->calls->list(
                $request->keyword(),
                $request->category(),
                $request->tag(),
                $request->status(),
                $request->perPage(),
            ),
        );
    }

    /**
     * GET /api/v1/admin/calls/{id}
     */
    public function show(int $id): CallResource
    {
        return new CallResource($this->calls->detail($id));
    }

    /**
     * GET /api/v1/admin/calls/{id}/audio
     *
     * Streams the local copy with range requests so the player can seek. No public Drive link is
     * ever created.
     */
    public function audio(int $id): BinaryFileResponse
    {
        $audio = $this->calls->audio($id);

        return response()->file($audio['path'], [
            'Content-Type' => $audio['mime_type'],
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * POST /api/v1/admin/calls/{id}/retry
     */
    public function retry(int $id): CallResource
    {
        return new CallResource($this->calls->retry($id));
    }

    /**
     * PATCH /api/v1/admin/calls/{id}/speakers
     */
    public function swapSpeakers(int $id): CallResource
    {
        return new CallResource($this->calls->swapSpeakers($id));
    }

    /**
     * DELETE /api/v1/admin/calls/{id}
     */
    public function destroy(int $id): Response
    {
        $this->calls->destroy($id);

        return response()->noContent();
    }
}
