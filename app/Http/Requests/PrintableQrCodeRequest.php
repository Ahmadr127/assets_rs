<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PrintableQrCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'format' => ['nullable', 'exists:print_formats,code'],
        ];
    }
}
