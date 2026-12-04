<?php

namespace App\Modules\CallTranscript\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateActionItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'done' => ['required', 'boolean'],
        ];
    }

    public function done(): bool
    {
        return $this->boolean('done');
    }
}
