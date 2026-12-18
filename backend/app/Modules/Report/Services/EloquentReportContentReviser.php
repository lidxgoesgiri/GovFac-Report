<?php

namespace App\Modules\Report\Services;

use App\Modules\Report\Contracts\ReportContentReviser;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Repositories\ReportRepository;
use App\Modules\Report\Repositories\TagRepository;

class EloquentReportContentReviser implements ReportContentReviser
{
    private const MIN_TITLE_LENGTH = 5;

    private const MAX_TITLE_LENGTH = 100;

    private const MAX_DESCRIPTION_LENGTH = 2000;

    private const MAX_TAGS = 5;

    private const MAX_TAG_LENGTH = 30;

    public function __construct(
        private readonly ReportRepository $reports,
        private readonly TagRepository $tags,
    ) {}

    /**
     * @param  list<string>|null  $tags
     */
    public function reviseContent(Report $report, ?string $title = null, ?string $description = null, ?array $tags = null): bool
    {
        $nextTitle = $this->sanitizeTitle($title) ?? $report->title;
        $nextDescription = $this->sanitizeDescription($description) ?? $report->description;
        $nextTags = $this->sanitizeTags($tags);

        $currentTags = $report->tags()->pluck('name')->values()->all();
        $contentChanged = $nextTitle !== $report->title || $nextDescription !== $report->description;
        $tagsChanged = $nextTags !== null && $this->tagsDiffer($currentTags, $nextTags);

        if (! $contentChanged && ! $tagsChanged) {
            return false;
        }

        if ($contentChanged) {
            $this->reports->updateContent($report, $nextTitle, $nextDescription);
        }

        if ($tagsChanged) {
            $tagIds = [];

            foreach ($nextTags as $name) {
                $tagIds[] = $this->tags->firstOrCreate($name)->id;
            }

            $this->reports->syncTags($report, $tagIds);
            $report->load('tags');
        }

        return true;
    }

    private function sanitizeTitle(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $title));

        if (mb_strlen($clean) < self::MIN_TITLE_LENGTH) {
            return null;
        }

        return mb_substr($clean, 0, self::MAX_TITLE_LENGTH);
    }

    private function sanitizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $clean = trim(str_replace(["\r\n", "\r"], "\n", $description));

        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, self::MAX_DESCRIPTION_LENGTH);
    }

    /**
     * @param  list<string>|null  $rawTags
     * @return list<string>|null
     */
    private function sanitizeTags(?array $rawTags): ?array
    {
        if ($rawTags === null || $rawTags === []) {
            return null;
        }

        $normalized = [];

        foreach ($rawTags as $raw) {
            if (! is_string($raw)) {
                continue;
            }

            $clean = mb_strtolower(ltrim(trim($raw), '#'));
            $clean = (string) preg_replace('/[\s\-]+/u', '_', $clean);
            $clean = (string) preg_replace('/[^\pL\pN_]+/u', '', $clean);
            $clean = trim($clean, '_');
            $clean = mb_substr($clean, 0, self::MAX_TAG_LENGTH);

            if ($clean === '' || preg_match('/\A[\pL\pN_]+\z/u', $clean) !== 1 || in_array($clean, $normalized, true)) {
                continue;
            }

            $normalized[] = $clean;

            if (count($normalized) >= self::MAX_TAGS) {
                break;
            }
        }

        return $normalized !== [] ? $normalized : null;
    }

    /**
     * @param  list<string>  $current
     * @param  list<string>  $next
     */
    private function tagsDiffer(array $current, array $next): bool
    {
        sort($current);
        sort($next);

        return $current !== $next;
    }
}
