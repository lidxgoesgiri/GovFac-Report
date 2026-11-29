<?php

namespace App\Modules\Government\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ApproveGovReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `mimes:png` checks the real MIME type of the file, not its name.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signature' => ['required', 'file', 'mimes:png', 'max:2048'],
            'signer_name' => ['required', 'string', 'max:100'],
            'signer_title' => ['required', 'string', 'max:100'],
        ];
    }

    public function signature(): UploadedFile
    {
        return $this->file('signature');
    }

    public function signerName(): string
    {
        return $this->validated('signer_name');
    }

    public function signerTitle(): string
    {
        return $this->validated('signer_title');
    }
}
