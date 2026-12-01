<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActionItemController extends Controller
{
    /**
     * Every open action item, newest call first.
     */
    public function index(): Response
    {
        $items = ActionItem::query()
            ->whereNull('done_at')
            ->with('call')
            ->orderByDesc('call_id')
            ->orderBy('position')
            ->get()
            ->map(fn (ActionItem $item) => [
                'id' => $item->id,
                'description' => $item->description,
                'call' => [
                    'id' => $item->call->id,
                    'label' => $item->call->label(),
                    'called_at' => ($item->call->called_at ?? $item->call->created_at)?->toIso8601String(),
                ],
            ]);

        return Inertia::render('action-items/index', ['items' => $items]);
    }

    public function update(Request $request, ActionItem $actionItem): RedirectResponse
    {
        $done = $request->validate(['done' => ['required', 'boolean']])['done'];

        $actionItem->update(['done_at' => $done ? now() : null]);

        return back();
    }
}
