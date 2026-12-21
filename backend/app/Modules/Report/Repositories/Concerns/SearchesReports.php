<?php

namespace App\Modules\Report\Repositories\Concerns;

use App\Modules\Report\Models\Report;
use Illuminate\Database\Eloquent\Builder;

trait SearchesReports
{
    /**
     * Case-insensitive match on the title, description or code.
     *
     * @param  Builder<Report>  $query
     */
    private function search(Builder $query, string $term): void
    {
        // lower() on both sides keeps the match case-insensitive on PostgreSQL and SQLite alike.
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $any) use ($pattern): void {
            foreach (['title', 'description', 'code'] as $column) {
                $any->orWhereRaw("lower({$column}) LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}
