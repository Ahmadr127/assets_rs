<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DownloadQrCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'size' => ['nullable', 'integer', 'min:100', 'max:1000'],
            'format' => ['nullable', 'in:png,svg'],
        ];
    }
}
