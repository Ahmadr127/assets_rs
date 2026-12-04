<?php

namespace App\Http\Resources;

use App\Models\FixedAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi aset untuk API.
 *
 * Urutan field mengikuti kolom tabel index aset:
 * No, Kode, Nama Asset, Tipe, Lokasi, Status, Kondisi, PIC, Nilai Awal,
 * Efektif Mulai, Taksiran Umur (thn).
 *
 * `no` diisi controller saat mode daftar (berdasarkan nomor urut halaman).
 * Pada mode detail nilainya null karena tidak bermakna di luar tabel.
 *
 * @mixin FixedAsset
 */
class FixedAssetResource extends JsonResource
{
    /** @var int|null */
    public $no;

    public function withNo(?int $no): static
    {
        $this->no = $no;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->statusRef?->name ?? $this->status_display;
        $condition = $this->conditionRef?->name ?? $this->condition_display;

        return [
            'no' => $this->no,
            'id' => $this->id,
            'kode' => $this->kode,
            'kode_manual' => $this->kode_manual,
            'nama_asset' => $this->nama_fixed_asset,
            'tipe' => $this->typeRef?->name ?? $this->tipe_fixed_asset,
            'lokasi' => $this->location?->name ?? $this->lokasi,
            'status' => $status,
            'kondisi' => $condition,
            'pic' => $this->pic_display,
            'nilai_awal' => $this->nilai_awal !== null ? (float) $this->nilai_awal : null,
            'efektif_mulai' => $this->efektif_mulai?->toDateString(),
            'taksiran_umur' => $this->taksiran_umur,
            // Field tambahan untuk integrasi (bukan kolom tabel).
            'asset_number' => $this->asset_number,
            'serial_number' => $this->serial_number,
            'brand' => $this->brandRef?->name ?? $this->brand,
            'vendor' => $this->vendorRef?->name ?? $this->vendor,
            'pic_user_id' => $this->pic_user_id,
            'pic_user' => $this->picUser ? [
                'id' => $this->picUser->id,
                'nama_lengkap' => $this->picUser->display_name,
                'nip' => $this->picUser->nip,
                'username' => $this->picUser->username,
                'unit_id' => $this->picUser->unit_id,
                'unit' => $this->picUser->unit?->nama_unit,
            ] : null,
            'umur' => $this->age_display,
            'status_id' => $this->status_id,
            'condition_id' => $this->condition_id,
            'location_id' => $this->location_id,
            'asset_type_id' => $this->asset_type_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
