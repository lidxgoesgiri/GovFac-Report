<?php

namespace App\Modules\CallTranscript\Services\Gemini;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Models\Call;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * What Gemini made of one hotline recording, checked against the response schema before anything is stored.
 */
final readonly class Transcript
{
    /**
     * @var list<string>
     */
    public const SPEAKERS = [Call::SPEAKER_STAFF, Call::SPEAKER_CALLER];

    /**
     * @param  list<array{speaker: string, start_ms: int, end_ms: int, text: string}>  $segments
     * @param  list<string>  $actionItems
     * @param  list<string>  $suggestedTags
     */
    public function __construct(
        public array $segments,
        public string $suggestedTitle,
        public string $summary,
        public CallCategory $category,
        public array $suggestedTags,
        public array $actionItems,
        public float $speakerConfidence,
        public bool $oneSided,
    ) {}

    /**
     * @param  array<mixed>  $data  the decoded JSON Gemini returned
     * @param  list<string>  $availableTags  allowed tag names from the tags table
     *
     * @throws RuntimeException when the JSON does not match the schema
     */
    public static function fromArray(array $data, array $availableTags = []): self
    {
        $tagRules = ['required', 'string'];

        if ($availableTags !== []) {
            $tagRules[] = Rule::in($availableTags);
        }

        $validator = Validator::make($data, [
            'segments' => ['present', 'array'],
            'segments.*.speaker' => ['required', Rule::in(self::SPEAKERS)],
            'segments.*.start_seconds' => ['required', 'numeric', 'min:0'],
            'segments.*.end_seconds' => ['required', 'numeric', 'gte:segments.*.start_seconds'],
            'segments.*.text' => ['required', 'string'],
            'suggested_title' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string'],
            'category' => ['required', Rule::enum(CallCategory::class)],
            'suggested_tags' => ['present', 'array'],
            'suggested_tags.*' => $tagRules,
            'action_items' => ['present', 'array'],
            'action_items.*' => ['required', 'string'],
            'speaker_confidence' => ['required', 'numeric', 'between:0,1'],
            'one_sided' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new RuntimeException('Respons Gemini tidak sesuai schema: '.$validator->errors()->first());
        }

        $suggestedTags = $availableTags === []
            ? []
            : array_values(array_unique(array_map('trim', $data['suggested_tags'])));

        return new self(
            segments: array_map(fn (array $segment): array => [
                'speaker' => $segment['speaker'],
                'start_ms' => (int) round($segment['start_seconds'] * 1000),
                'end_ms' => (int) round($segment['end_seconds'] * 1000),
                'text' => trim($segment['text']),
            ], array_values($data['segments'])),
            suggestedTitle: trim($data['suggested_title']),
            summary: trim($data['summary']),
            category: CallCategory::from($data['category']),
            suggestedTags: $suggestedTags,
            actionItems: array_values(array_filter(array_map('trim', $data['action_items']))),
            speakerConfidence: (float) $data['speaker_confidence'],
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
     * @param  list<string>  $availableTags
     * @return array<string, mixed>
     */
    public static function schema(array $availableTags = []): array
    {
        $tagItemSchema = ['type' => 'STRING'];

        if ($availableTags !== []) {
            $tagItemSchema['enum'] = array_values($availableTags);
        }

        return [
            'type' => 'OBJECT',
            'properties' => [
                'segments' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'speaker' => ['type' => 'STRING', 'enum' => self::SPEAKERS],
                            'start_seconds' => ['type' => 'NUMBER'],
                            'end_seconds' => ['type' => 'NUMBER'],
                            'text' => ['type' => 'STRING'],
                        ],
                        'required' => ['speaker', 'start_seconds', 'end_seconds', 'text'],
                    ],
                ],
                'suggested_title' => ['type' => 'STRING'],
                'summary' => ['type' => 'STRING'],
                'category' => ['type' => 'STRING', 'enum' => array_column(CallCategory::cases(), 'value')],
                'suggested_tags' => ['type' => 'ARRAY', 'items' => $tagItemSchema],
                'action_items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'speaker_confidence' => ['type' => 'NUMBER'],
                'one_sided' => ['type' => 'BOOLEAN'],
            ],
            'required' => [
                'segments',
                'suggested_title',
                'summary',
                'category',
                'suggested_tags',
                'action_items',
                'speaker_confidence',
                'one_sided',
            ],
        ];
    }
}
