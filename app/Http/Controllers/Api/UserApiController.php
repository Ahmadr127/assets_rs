<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Unit;
use App\Models\User;
use App\Support\LikeSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API daftar user aset (replika sistem-user) untuk kebutuhan serah terima.
 *
 * Read-only: user hanya lahir dari `users:sync`, tidak dibuat lewat API.
 */
class UserApiController extends Controller
{
    /**
     * GET /api/users
     *
     * Query: q (nama/NIP/username/email), unit_id, role_id, per_page, page.
     * Dipakai untuk memilih PIC baru pada serah terima.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with(['unit:id,kode_unit,nama_unit', 'role:id,display_name']);

        $search = trim((string) $request->query('q', ''));

        LikeSearch::any($query, ['nama_lengkap', 'name', 'username', 'email', 'nip'], $search);

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->query('unit_id'));
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->query('role_id'));
        }

        $users = $query
            ->orderBy('nama_lengkap')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $users,
            UserResource::collection($users->getCollection())->resolve(),
            'Daftar user'
        );
    }

    /**
     * GET /api/users/{user}
     */
    public function show(User $user): JsonResponse
    {
        $user->load(['unit', 'role']);

        $data = (new UserResource($user))->toArray(request());
        $data['jumlah_aset_dikelola'] = $user->fixedAssets()->count();

        return ApiResponse::success($data, 'Detail user');
    }

    /**
     * GET /api/units
     *
     * Daftar unit untuk filter/pilihan pada form serah terima.
     */
    public function units(): JsonResponse
    {
        $units = Unit::query()
            ->orderBy('nama_unit')
            ->get(['id', 'kode_unit', 'nama_unit']);

        return ApiResponse::success($units, 'Daftar unit');
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 20);

        return max(1, min($perPage, 100));
    }
}
