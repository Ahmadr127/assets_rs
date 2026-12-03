<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * User aset (replika sistem-user) untuk API.
 *
 * Dipakai endpoint daftar user serah terima dan data PIC pada dokumen.
 * Password/remember_token tidak pernah ikut karena ada di $hidden model.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama_lengkap' => $this->display_name,
            'nip' => $this->nip,
            'username' => $this->username,
            'email' => $this->email,
            'unit_id' => $this->unit_id,
            'unit' => $this->unit?->nama_unit,
            'kode_unit' => $this->unit?->kode_unit,
            'role' => $this->role?->display_name,
        ];
    }
}
