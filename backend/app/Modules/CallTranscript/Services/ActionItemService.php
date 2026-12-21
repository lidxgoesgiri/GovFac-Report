<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Models\ActionItem;
use App\Modules\CallTranscript\Repositories\ActionItemRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ActionItemService
{
    public function __construct(private readonly ActionItemRepository $items) {}

    /**
     * @return Collection<int, ActionItem>
     */
    public function open(): Collection
    {
        return $this->items->open();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function setDone(int $id, bool $done, User $admin): ActionItem
    {
        $item = $this->items->findOrFail($id);
        $this->items->setDone($item, $done, $admin->getKey());

        return $item->load('doneBy:id,name');
    }
}
