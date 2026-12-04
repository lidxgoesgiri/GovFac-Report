<?php

namespace App\Modules\CallTranscript\Services\Gemini;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * What Gemini made of one recording, checked against the response schema before anything is stored.
 */
final readonly class Transcript
{
    /**
     * Category tags Gemini may choose from, so the feed filter stays a fixed list.
     */
    public const TAGS = ['keluarga', 'teman', 'pekerjaan', 'klien', 'janji_temu', 'keuangan', 'kesehatan', 'lainnya'];

    /**
     * @param  list<array{speaker: string, start_ms: int, end_ms: int, text: string}>  $segments
     * @param  list<string>  $actionItems
     * @param  list<string>  $tags
     */
    public function __construct(
        public array $segments,
        public string $summary,
        public array $actionItems,
        public array $tags,
        public string $meSpeaker,
        public float $meConfidence,
        public bool $oneSided,
    ) {}

    /**
     * @param  array<mixed>  $data  the decoded JSON Gemini returned
     *
     * @throws RuntimeException when the JSON does not match the schema
     */
    public static function fromArray(array $data): self
    {
        $validator = Validator::make($data, [
            'segments' => ['present', 'array'],
            'segments.*.speaker' => ['required', Rule::in(['A', 'B'])],
            'segments.*.start_seconds' => ['required', 'numeric', 'min:0'],
            'segments.*.end_seconds' => ['required', 'numeric', 'gte:segments.*.start_seconds'],
            'segments.*.text' => ['required', 'string'],
            'summary' => ['required', 'string'],
            'action_items' => ['present', 'array'],
            'action_items.*' => ['required', 'string'],
            'tags' => ['present', 'array'],
            'tags.*' => ['required', Rule::in(self::TAGS)],
            'me_speaker' => ['required', Rule::in(['A', 'B'])],
            'me_confidence' => ['required', 'numeric', 'between:0,1'],
            'one_sided' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new RuntimeException('Respons Gemini tidak sesuai schema: '.$validator->errors()->first());
        }

        return new self(
            segments: array_map(fn (array $segment): array => [
                'speaker' => $segment['speaker'],
                'start_ms' => (int) round($segment['start_seconds'] * 1000),
                'end_ms' => (int) round($segment['end_seconds'] * 1000),
                'text' => trim($segment['text']),
            ], array_values($data['segments'])),
            summary: trim($data['summary']),
            actionItems: array_values(array_filter(array_map('trim', $data['action_items']))),
            tags: array_values(array_unique($data['tags'])),
            meSpeaker: $data['me_speaker'],
            meConfidence: (float) $data['me_confidence'],
            oneSided: (bool) $data['one_sided'],
        );
    }

    public function durationSeconds(): int
    {
        return (int) ceil(max([0, ...array_column($this->segments, 'end_ms')]) / 1000);
    }

    /**
     * The response schema Gemini must follow (OpenAPI subset of generateContent).
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'segments' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'speaker' => ['type' => 'STRING', 'enum' => ['A', 'B']],
                            'start_seconds' => ['type' => 'NUMBER'],
                            'end_seconds' => ['type' => 'NUMBER'],
                            'text' => ['type' => 'STRING'],
                        ],
                        'required' => ['speaker', 'start_seconds', 'end_seconds', 'text'],
                    ],
                ],
                'summary' => ['type' => 'STRING'],
                'action_items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'tags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING', 'enum' => self::TAGS]],
                'me_speaker' => ['type' => 'STRING', 'enum' => ['A', 'B']],
                'me_confidence' => ['type' => 'NUMBER'],
                'one_sided' => ['type' => 'BOOLEAN'],
            ],
            'required' => ['segments', 'summary', 'action_items', 'tags', 'me_speaker', 'me_confidence', 'one_sided'],
        ];
    }
}
