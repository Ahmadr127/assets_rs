<?php

namespace App\Services;

use App\Models\AssetHandover;
use App\Models\FixedAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetHandoverService
{
    /**
     * Buat serah terima dan pindahkan PIC aset dalam satu transaksi db_asset.
     *
     * PIC lama/baru memakai user lokal (replika sistem-user). Semua tabel yang
     * terlibat berada di database yang sama, sehingga operasi ini atomik.
     *
     * @param  array{to_user_id:int, handover_date:string, location_id?:int|null, condition_id?:int|null, status_id?:int|null, notes?:string|null, attachment_path?:string|null}  $data
     */
    public function create(FixedAsset $asset, array $data, ?int $actorId = null): AssetHandover
    {
        if (empty($data['to_user_id'])) {
            throw ValidationException::withMessages([
                'to_user_id' => 'PIC baru wajib dipilih.',
            ]);
        }

        if (empty($data['handover_date'])) {
            throw ValidationException::withMessages([
                'handover_date' => 'Tanggal serah terima wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($asset, $data, $actorId) {
            $locked = FixedAsset::query()
                ->whereKey($asset->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $fromUser = $locked->picUser;
            $toUser = User::with('unit')->find($data['to_user_id']);

            if (! $toUser) {
                throw ValidationException::withMessages([
                    'to_user_id' => 'User PIC baru tidak ditemukan di tabel user aset.',
                ]);
            }

            if ($fromUser && (int) $fromUser->id === (int) $toUser->id) {
                throw ValidationException::withMessages([
                    'to_user_id' => 'PIC baru tidak boleh sama dengan PIC lama.',
                ]);
            }

            $toName = mb_substr($toUser->display_name, 0, 255);

            $handover = AssetHandover::create([
                'fixed_asset_id' => $locked->id,
                'document_number' => $this->nextDocumentNumber($data['handover_date']),
                'handover_date' => $data['handover_date'],
                'from_user_id' => $fromUser?->id,
                'from_pic_name' => $fromUser ? mb_substr($fromUser->display_name, 0, 255) : $locked->pic,
                'from_unit_id' => $fromUser?->unit_id,
                'to_user_id' => $toUser->id,
                'to_pic_name' => $toName,
                'to_unit_id' => $toUser->unit_id,
                'location_id' => $data['location_id'] ?? null,
                'condition_id' => $data['condition_id'] ?? null,
                'status_id' => $data['status_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'attachment_path' => $data['attachment_path'] ?? null,
                'status' => AssetHandover::STATUS_COMPLETED,
                'created_by' => $actorId ?? auth()->id(),
            ]);

            $assetUpdate = [
                'pic_user_id' => $toUser->id,
                'pic' => $toName,
            ];

            // Field opsional: hanya ubah aset jika user memilih nilai baru.
            foreach (['location_id', 'condition_id', 'status_id'] as $field) {
                if (! empty($data[$field])) {
                    $assetUpdate[$field] = $data[$field];
                }
            }

            $locked->update($assetUpdate);

            return $handover;
        });
    }

    /**
     * Nomor dokumen global: BAST/YYYY/0001.
     *
     * PostgreSQL memakai sequence agar aman terhadap konkurensi. Driver lain
     * (SQLite untuk test) memakai MAX nomor yang sudah ada.
     */
    public function nextDocumentNumber(string $date): string
    {
        $year = date('Y', strtotime($date));

        if (DB::getDriverName() === 'pgsql') {
            $sequence = DB::selectOne("SELECT nextval('asset_handover_number_seq') AS value");
            $next = (int) $sequence->value;
        } else {
            $prefix = "BAST/{$year}/";
            $last = AssetHandover::withTrashed()
                ->where('document_number', 'like', $prefix.'%')
                ->orderByDesc('document_number')
                ->value('document_number');

            $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        }

        return sprintf('BAST/%s/%04d', $year, $next);
    }
}
