<?php

namespace App\Modules\CallTranscript\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CallTranscript\Http\Requests\UpdateActionItemRequest;
use App\Modules\CallTranscript\Http\Resources\ActionItemResource;
use App\Modules\CallTranscript\Services\ActionItemService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActionItemController extends Controller
{
    public function __construct(private readonly ActionItemService $items) {}

    /**
     * GET /api/v1/calls/action-items
     */
    public function index(): AnonymousResourceCollection
    {
        return ActionItemResource::collection($this->items->open());
    }

    /**
     * PATCH /api/v1/calls/action-items/{id}
     */
    public function update(UpdateActionItemRequest $request, int $id): ActionItemResource
    {
        return new ActionItemResource($this->items->setDone($id, $request->done(), $request->user()));
    }
}
