<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetQrCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'size' => ['nullable', 'integer', 'min:100', 'max:500'],
            'format' => ['nullable', 'in:png,svg'],
            'margin' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }
}
