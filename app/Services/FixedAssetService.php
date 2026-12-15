<?php

namespace App\Services;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\Brand;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Models\User;
use App\Models\Vendor;
use App\Support\LikeSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class FixedAssetService
{
    /**
     * Query daftar aset dengan filter halaman index.
     *
     * Pencarian teks bebas (`q`) mencakup nama aset, kode, kode manual, asset
     * number, lokasi (relasi maupun teks legacy), dan PIC (teks legacy maupun
     * user terhubung). Filter lain bersifat kategorikal.
     */
    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = FixedAsset::with([
            'location',
            'statusRef',
            'conditionRef',
            'vendorRef',
            'brandRef',
            'typeRef',
            'picUser.unit',
        ]);

        $this->applySearch($query, $filters['q'] ?? null);

        if (! empty($filters['asset_type_id'])) {
            $query->where('asset_type_id', $filters['asset_type_id']);
        }

        if (! empty($filters['status_id'])) {
            $query->where('status_id', $filters['status_id']);
        }

        if (! empty($filters['condition_id'])) {
            $query->where('condition_id', $filters['condition_id']);
        }

        if (! empty($filters['pic_status'])) {
            if ($filters['pic_status'] === 'linked') {
                $query->whereNotNull('pic_user_id');
            } elseif ($filters['pic_status'] === 'unlinked') {
                $query->whereNull('pic_user_id')
                    ->whereNotNull('pic')
                    ->where('pic', '<>', '');
            }
        }

        if (! empty($filters['pic_user_id'])) {
            $query->where('pic_user_id', $filters['pic_user_id']);
        }

        if (! empty($filters['unit_id'])) {
            $query->whereHas(
                'picUser',
                fn (Builder $relation) => $relation->where('unit_id', $filters['unit_id'])
            );
        }

        if (! empty($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('efektif_mulai', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('efektif_mulai', '<=', $filters['date_to']);
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Cari tipe aset dari kunci URL.
     *
     * Kunci boleh berupa: id numerik, nama lengkap ("F/A PERALATAN KOMPUTER"),
     * nama tanpa prefiks ("PERALATAN KOMPUTER"), slug
     * ("peralatan-komputer"), atau kata kunci unik ("komputer").
     */
    public function findType(string $key): ?AssetType
    {
        $key = trim(rawurldecode($key));

        if ($key === '') {
            return null;
        }

        if (ctype_digit($key)) {
            return AssetType::find((int) $key);
        }

        $types = AssetType::query()->get(['id', 'name', 'code']);
        $needle = self::normalizeTypeText($key);

        if ($needle === '') {
            return null;
        }

        // Kode eksplisit (dipakai bila nanti admin mengisi kolom code).
        $byCode = $types->first(
            fn (AssetType $type) => $type->code !== null
                && self::normalizeTypeText($type->code) === $needle
        );

        if ($byCode) {
            return $byCode;
        }

        // Nama lengkap atau nama tanpa prefiks "F/A".
        $byName = $types->first(function (AssetType $type) use ($needle) {
            $name = self::normalizeTypeText($type->name);

            return $name === $needle || self::stripTypePrefix($name) === $needle;
        });

        if ($byName) {
            return $byName;
        }

        // Kata kunci unik: "komputer" -> "peralatan komputer".
        $matches = $types->filter(function (AssetType $type) use ($needle) {
            $name = self::stripTypePrefix(self::normalizeTypeText($type->name));

            return $name !== '' && str_contains(' '.$name.' ', ' '.$needle.' ');
        });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Daftar aset untuk satu tipe saja.
     *
     * Dipakai endpoint GET /api/assets/tipe/{tipe}. Query memilih kolom yang
     * dipakai FixedAssetResource saja, eager-load relasi dengan kolom minimal,
     * dan mengisi relasi tipe dari objek $type (tanpa query tambahan).
     */
    public function paginateByType(AssetType $type, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = FixedAsset::query()
            ->select([
                'id',
                'asset_type_id',
                'kode',
                'kode_manual',
                'asset_number',
                'nama_fixed_asset',
                'tipe_fixed_asset',
                'nilai_awal',
                'efektif_mulai',
                'taksiran_umur',
                'serial_number',
                'brand',
                'brand_id',
                'vendor',
                'vendor_id',
                'pic',
                'pic_user_id',
                'lokasi',
                'location_id',
                'status',
                'status_id',
                'kondisi',
                'condition_id',
                'created_at',
                'updated_at',
            ])
            ->with([
                'location:id,name',
                'statusRef:id,name',
                'conditionRef:id,name',
                'vendorRef:id,name',
                'brandRef:id,name',
                'picUser:id,nama_lengkap,name,username,nip,unit_id',
                'picUser.unit:id,nama_unit',
            ])
            ->where('asset_type_id', $type->id);

        $this->applySearch($query, $filters['q'] ?? null);

        if (! empty($filters['status_id'])) {
            $query->where('status_id', $filters['status_id']);
        }

        if (! empty($filters['condition_id'])) {
            $query->where('condition_id', $filters['condition_id']);
        }

        if (! empty($filters['pic_status'])) {
            if ($filters['pic_status'] === 'linked') {
                $query->whereNotNull('pic_user_id');
            } elseif ($filters['pic_status'] === 'unlinked') {
                $query->whereNull('pic_user_id')
                    ->whereNotNull('pic')
                    ->where('pic', '<>', '');
            }
        }

        if (! empty($filters['pic_user_id'])) {
            $query->where('pic_user_id', $filters['pic_user_id']);
        }

        if (! empty($filters['unit_id'])) {
            $query->whereHas(
                'picUser',
                fn (Builder $relation) => $relation->where('unit_id', $filters['unit_id'])
            );
        }

        if (! empty($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('efektif_mulai', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('efektif_mulai', '<=', $filters['date_to']);
        }

        $assets = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Tipe sudah diketahui dari route: hindari query typeRef per baris.
        $assets->getCollection()->each(
            fn (FixedAsset $asset) => $asset->setRelation('typeRef', $type)
        );

        return $assets;
    }

    private static function normalizeTypeText(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = str_replace(['&', '/', '\\', '.', '_', '-'], ' ', $value);
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    private static function stripTypePrefix(string $name): string
    {
        return trim(preg_replace('/^(?:f\s*a|fa)\s+/u', '', $name) ?? $name);
    }

    /**
     * Satu pencarian teks untuk nama aset, lokasi, PIC, dan asset number.
     *
     * Memakai LikeSearch (LOWER(...) LIKE ...) agar perilakunya sama di
     * PostgreSQL (produksi) dan SQLite (test).
     */
    private function applySearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $query) use ($term) {
            // Kolom teks pada tabel aset, termasuk kolom legacy (`pic`, `lokasi`)
            // yang masih terisi untuk aset lama yang belum terhubung ke master.
            LikeSearch::any($query, [
                'nama_fixed_asset',
                'kode',
                'kode_manual',
                'asset_number',
                'pic',
                'lokasi',
            ], $term);

            // Lokasi master (nama lokasi).
            $query->orWhereHas(
                'location',
                fn (Builder $relation) => LikeSearch::any($relation, ['name'], $term)
            );

            // PIC yang sudah terhubung ke tabel user.
            $query->orWhereHas(
                'picUser',
                fn (Builder $relation) => LikeSearch::any(
                    $relation,
                    ['nama_lengkap', 'name', 'username', 'nip'],
                    $term
                )
            );
        });
    }

    /**
     * Opsi dropdown filter index (master data kategorikal).
     */
    public function filterOptions(): array
    {
        return [
            'types' => AssetType::orderBy('name')->pluck('name', 'id'),
            'statuses' => AssetStatus::orderBy('name')->pluck('name', 'id'),
            'conditions' => AssetCondition::orderBy('name')->pluck('name', 'id'),
        ];
    }

    /**
     * Master data untuk form create/edit.
     */
    public function formData(): array
    {
        return [
            'locations' => Location::orderBy('name')->pluck('name', 'id'),
            'statuses' => AssetStatus::orderBy('name')->pluck('name', 'id'),
            'conditions' => AssetCondition::orderBy('name')->pluck('name', 'id'),
            'vendors' => Vendor::orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'types' => AssetType::orderBy('name')->pluck('name', 'id'),
        ];
    }

    /**
     * Master data untuk API pm-it, berbentuk daftar objek {id, name}.
     */
    public function optionLists(): array
    {
        $rows = fn ($query) => $query->orderBy('name')->get(['id', 'name'])
            ->map(fn ($row) => ['id' => $row->id, 'name' => $row->name])
            ->values();

        return [
            'locations' => Location::orderBy('name')->get(['id', 'name'])
                ->map(fn ($row) => ['id' => $row->id, 'name' => $row->name])->values(),
            'statuses' => $rows(AssetStatus::query()),
            'conditions' => $rows(AssetCondition::query()),
            'vendors' => $rows(Vendor::query()),
            'brands' => $rows(Brand::query()),
            'types' => $rows(AssetType::query()),
        ];
    }

    public function create(array $data): FixedAsset
    {
        return FixedAsset::create($this->prepareData($data, true));
    }

    public function update(FixedAsset $asset, array $data): FixedAsset
    {
        $asset->update($this->prepareData($data, false, $asset));

        return $asset;
    }

    public function delete(FixedAsset $asset): void
    {
        $asset->delete();
    }

    /**
     * Samakan perilaku lama: kolom legacy tetap diisi dari master terpilih.
     *
     * PIC mengikuti form lama: input teks `pic` disimpan apa adanya. Bila
     * `pic` kosong tetapi `pic_user_id` dikirim (API), teks PIC diisi dari
     * snapshot user aset. Pada update, tautan `pic_user_id` dilepas bila teks
     * PIC diubah agar tampilan mengikuti teks baru.
     */
    private function prepareData(array $data, bool $creating, ?FixedAsset $asset = null): array
    {
        $data['harus_dicek_fisik'] = (bool) ($data['harus_dicek_fisik'] ?? false);

        unset($data['pic_user_id_text']);

        if ($creating) {
            if (empty($data['pic']) && ! empty($data['pic_user_id'])) {
                $data['pic'] = $this->resolvePicSnapshot($data['pic_user_id']);
            }
        } else {
            // Perpindahan PIC antar user tetap lewat serah terima; form edit
            // hanya mengubah teks PIC.
            unset($data['pic_user_id']);

            if ($asset && array_key_exists('pic', $data)) {
                $newPic = trim((string) $data['pic']);
                $oldPic = trim((string) $asset->pic);

                if ($newPic !== $oldPic) {
                    $data['pic_user_id'] = null;
                }
            }
        }

        if (empty($data['tipe_fixed_asset']) && ! empty($data['asset_type_id'])) {
            $data['tipe_fixed_asset'] = AssetType::find($data['asset_type_id'])?->name;
        }

        if (empty($data['lokasi']) && ! empty($data['location_id'])) {
            $data['lokasi'] = Location::find($data['location_id'])?->name;
        }

        if (empty($data['vendor']) && ! empty($data['vendor_id'])) {
            $data['vendor'] = Vendor::find($data['vendor_id'])?->name;
        }

        if (empty($data['brand']) && ! empty($data['brand_id'])) {
            $data['brand'] = Brand::find($data['brand_id'])?->name;
        }

        return $data;
    }

    /**
     * Snapshot teks PIC dari user aset yang dipilih.
     */
    private function resolvePicSnapshot(mixed $picUserId): ?string
    {
        if (! $picUserId) {
            return null;
        }

        $user = User::find($picUserId);

        return $user ? mb_substr($user->display_name, 0, 255) : null;
    }
}
