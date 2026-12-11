<?php

namespace App\Http\Resources;

use App\Models\AssetHandover;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dokumen serah terima aset untuk API.
 *
 * Nama PIC/unit disimpan sebagai snapshot pada tabel, jadi tetap terbaca
 * walaupun user di sumber berubah atau dihapus.
 *
 * @mixin AssetHandover
 */
class AssetHandoverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'handover_date' => $this->handover_date?->toDateString(),
            'status' => $this->status,
            'fixed_asset_id' => $this->fixed_asset_id,
            'asset' => $this->whenLoaded('fixedAsset', fn () => [
                'id' => $this->fixedAsset->id,
                'kode' => $this->fixedAsset->kode,
                'nama_asset' => $this->fixedAsset->nama_fixed_asset,
                'tipe' => $this->fixedAsset->typeRef?->name ?? $this->fixedAsset->tipe_fixed_asset,
                'lokasi' => $this->fixedAsset->location?->name ?? $this->fixedAsset->lokasi,
            ]),
            'from' => [
                'user_id' => $this->from_user_id,
                'nama' => $this->from_pic_name,
                'nip' => $this->whenLoaded('fromUser', fn () => $this->fromUser?->nip),
                'username' => $this->whenLoaded('fromUser', fn () => $this->fromUser?->username),
                'unit_id' => $this->from_unit_id,
                'unit' => $this->whenLoaded('fromUnit', fn () => $this->fromUnit?->nama_unit),
            ],
            'to' => [
                'user_id' => $this->to_user_id,
                'nama' => $this->to_pic_name,
                'nip' => $this->whenLoaded('toUser', fn () => $this->toUser?->nip),
                'username' => $this->whenLoaded('toUser', fn () => $this->toUser?->username),
                'unit_id' => $this->to_unit_id,
                'unit' => $this->whenLoaded('toUnit', fn () => $this->toUnit?->nama_unit),
            ],
            'location_id' => $this->location_id,
            'location' => $this->whenLoaded('location', fn () => $this->location?->name),
            'condition_id' => $this->condition_id,
            'condition' => $this->whenLoaded('conditionRef', fn () => $this->conditionRef?->name),
            'status_id' => $this->status_id,
            'asset_status' => $this->whenLoaded('statusRef', fn () => $this->statusRef?->name),
            'notes' => $this->notes,
            'has_attachment' => $this->attachment_path !== null,
            'attachment_url' => $this->attachment_path !== null
                ? route('handovers.attachment', $this->resource, absolute: false)
                : null,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
