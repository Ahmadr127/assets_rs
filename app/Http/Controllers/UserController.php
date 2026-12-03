<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\UserSyncService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * User aset adalah replika dari sistem-user (db_user.users).
 *
 * Karena itu assets_rs tidak membuat/menghapus user: data induk (nama, NIP,
 * username, email, unit) hanya berubah lewat sinkronisasi.
 *
 * Sinkronisasi bisa dijalankan dari sini (tombol "Sinkronkan") sehingga tidak
 * perlu akses command line. Login juga menarik user baru secara otomatis
 * (just-in-time), jadi user yang baru dibuat di sistem-user langsung bisa masuk.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserSyncService $sync) {}

    public function index(Request $request): View
    {
        $query = User::query()->with(['role', 'unit']);

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            LikeSearch::any($query, ['nama_lengkap', 'name', 'username', 'email', 'nip'], $search);
        }

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->query('unit_id'));
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->query('role_id'));
        }

        $users = $query
            ->orderBy('nama_lengkap')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => User::count(),
            'tanpa_role' => User::whereNull('role_id')->count(),
            'tanpa_unit' => User::whereNull('unit_id')->count(),
            'terakhir_sync' => User::max('synced_at'),
        ];

        return view('users.index', [
            'users' => $users,
            'stats' => $stats,
            'units' => Unit::orderBy('nama_unit')->pluck('nama_unit', 'id'),
            'roles' => Role::orderBy('name')->pluck('display_name', 'id'),
        ]);
    }

    /**
     * Jalankan sinkronisasi user/unit dari sistem-user tanpa command line.
     */
    public function sync(): RedirectResponse
    {
        if (! $this->sync->enabled()) {
            return redirect()
                ->route('users.index')
                ->with('error', 'Sinkronisasi dinonaktifkan (USERS_SYNC_ENABLED=false).');
        }

        try {
            $stats = $this->sync->sync();
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()
                ->route('users.index')
                ->with('error', 'Sinkronisasi gagal: '.$exception->getMessage());
        }

        $pesan = sprintf(
            'Sinkronisasi selesai. Unit: %d baru, %d diperbarui. User: %d baru, %d diperbarui, %d tetap.',
            $stats['units_created'],
            $stats['units_updated'],
            $stats['users_created'],
            $stats['users_updated'],
            $stats['users_unchanged'],
        );

        return redirect()->route('users.index')->with('success', $pesan);
    }

    public function create(): RedirectResponse
    {
        return redirect()
            ->route('users.index')
            ->with('error', 'User aset tidak dibuat di sini. Tambahkan user di aplikasi sistem-user; user akan tersinkron otomatis saat login, atau tekan tombol "Sinkronkan".');
    }

    public function store(): RedirectResponse
    {
        return $this->create();
    }

    public function edit(User $user): View
    {
        return view('users.edit', [
            'user' => $user->load(['unit', 'role']),
            'roles' => Role::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ]);

        // Hanya role lokal yang boleh diubah; kolom replika diabaikan.
        $user->update(['role_id' => $data['role_id'] ?? null]);

        return redirect()
            ->route('users.index')
            ->with('success', 'Role user berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        return redirect()
            ->route('users.index')
            ->with('error', 'User aset tidak dihapus di sini. Nonaktifkan di aplikasi sistem-user; perubahan akan terbawa saat sinkronisasi berikutnya.');
    }
}
