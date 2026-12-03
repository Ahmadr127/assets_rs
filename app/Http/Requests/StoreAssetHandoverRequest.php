<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAssetHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to_user_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
            'handover_date' => ['required', 'date'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'condition_id' => ['nullable', 'integer', 'exists:asset_conditions,id'],
            'status_id' => ['nullable', 'integer', 'exists:asset_statuses,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return [
            'to_user_id' => 'PIC baru',
            'handover_date' => 'tanggal serah terima',
            'location_id' => 'lokasi',
            'condition_id' => 'kondisi',
            'status_id' => 'status aset',
            'notes' => 'catatan',
            'attachment' => 'lampiran',
        ];
    }
}
