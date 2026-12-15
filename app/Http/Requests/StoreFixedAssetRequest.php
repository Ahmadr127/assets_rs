<?php

namespace App\Http\Requests;

use App\Models\FixedAsset;
use App\Services\MasterLookupService;
use Illuminate\Foundation\Http\FormRequest;

class StoreFixedAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Resolve/create master dari field *_text sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(app(MasterLookupService::class)->resolveIds($this->all()));
    }

    public function rules(): array
    {
        return FixedAsset::rules();
    }

    public function attributes(): array
    {
        return [
            'pic' => 'PIC',
            'pic_user_id' => 'PIC',
            'nama_fixed_asset' => 'nama aset',
            'asset_type_id' => 'tipe aset',
            'location_id' => 'lokasi',
            'status_id' => 'status',
            'condition_id' => 'kondisi',
        ];
    }
}
