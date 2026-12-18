<?php

namespace App\Modules\CallTranscript\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateReportFromCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:5'],
            'tags.*' => ['required', 'string', 'max:30', 'regex:/\A[\pL\pN_-]+\z/u'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('tags'))) {
            $this->merge([
                'tags' => array_map(
                    fn (mixed $tag): mixed => is_string($tag) ? mb_strtolower(ltrim(trim($tag), '#')) : $tag,
                    $this->input('tags'),
                ),
            ]);
        }
    }
}
