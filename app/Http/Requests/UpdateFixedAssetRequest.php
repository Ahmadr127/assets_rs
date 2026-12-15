<?php

namespace App\Http\Requests;

use App\Models\FixedAsset;
use App\Services\MasterLookupService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFixedAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * PIC pada form edit mengikuti form lama: teks `pic` boleh diubah.
     * Perpindahan PIC antar user aset tetap lewat serah terima, sehingga
     * `pic_user_id`/`pic_user_id_text` dibuang sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $this->request->remove('pic_user_id');
        $this->request->remove('pic_user_id_text');

        $this->merge(app(MasterLookupService::class)->resolveIds($this->all()));
    }

    public function rules(): array
    {
        $asset = $this->route('fixed_asset') ?? $this->route('asset');

        return FixedAsset::rules($asset instanceof FixedAsset ? $asset->id : $asset);
    }

    public function attributes(): array
    {
        return [
            'nama_fixed_asset' => 'nama aset',
            'asset_type_id' => 'tipe aset',
            'location_id' => 'lokasi',
            'status_id' => 'status',
            'condition_id' => 'kondisi',
        ];
    }
}
