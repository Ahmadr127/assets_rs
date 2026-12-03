<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserLookupController extends Controller
{
    /**
     * GET /lookup/users?q=...
     * Pencarian user aset (replika sistem-user) untuk picker PIC/handover.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $query = User::query()->with('unit:id,kode_unit,nama_unit');

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function ($query) use ($like) {
                $query->where('nama_lengkap', 'ilike', $like)
                    ->orWhere('nip', 'ilike', $like)
                    ->orWhere('username', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like);
            });
        }

        $users = $query
            ->orderBy('nama_lengkap')
            ->limit(20)
            ->get(['id', 'nama_lengkap', 'nip', 'username', 'unit_id']);

        return response()->json([
            'data' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'text' => trim(($user->nama_lengkap ?? '').($user->unit ? ' — '.$user->unit->nama_unit : '')),
                'nama_lengkap' => $user->nama_lengkap,
                'nip' => $user->nip,
                'username' => $user->username,
                'unit_id' => $user->unit_id,
                'unit' => $user->unit?->nama_unit,
            ]),
        ]);
    }
}
