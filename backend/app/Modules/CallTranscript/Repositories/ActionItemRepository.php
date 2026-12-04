<?php

namespace App\Modules\CallTranscript\Repositories;

use App\Modules\CallTranscript\Models\ActionItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ActionItemRepository
{
    /**
     * Every open action item, newest call first, with its call loaded.
     *
     * @return Collection<int, ActionItem>
     */
    public function open(): Collection
    {
        return ActionItem::query()
            ->whereNull('done_at')
            ->with('call')
            ->orderByDesc('call_id')
            ->orderBy('position')
            ->get();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function findOrFail(int $id): ActionItem
    {
        return ActionItem::query()->findOrFail($id);
    }

    public function setDone(ActionItem $item, bool $done): void
    {
        $item->update(['done_at' => $done ? now() : null]);
    }
}
