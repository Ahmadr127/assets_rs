@extends('layouts.app')

@section('title', 'Kelola Users')

@section('content')
<div class="w-full mx-auto space-y-6">
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6 border-b border-gray-200">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-900">Kelola Users</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        Data user adalah replika dari <span class="font-semibold">sistem-user</span>. Nama, NIP, username, email, dan unit
                        tersinkron otomatis saat user login, dan bisa ditarik sekaligus dengan tombol
                        <span class="font-semibold">Sinkronkan</span>. Di halaman ini Anda mengatur role aset.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('users.sync') }}">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">
                            <i class="fas fa-rotate mr-2"></i>Sinkronkan
                        </button>
                    </form>
                    <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-md bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-200">
                        Muat ulang
                    </a>
                </div>
            </div>

            <dl class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-lg border border-gray-200 p-4">
                    <dt class="text-xs uppercase tracking-wide text-gray-500">Total user</dt>
                    <dd class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($stats['total']) }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 p-4">
                    <dt class="text-xs uppercase tracking-wide text-gray-500">Belum punya role</dt>
                    <dd class="mt-1 text-2xl font-bold {{ $stats['tanpa_role'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">
                        {{ number_format($stats['tanpa_role']) }}
                    </dd>
                </div>
                <div class="rounded-lg border border-gray-200 p-4">
                    <dt class="text-xs uppercase tracking-wide text-gray-500">Tanpa unit</dt>
                    <dd class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($stats['tanpa_unit']) }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 p-4">
                    <dt class="text-xs uppercase tracking-wide text-gray-500">Sinkron terakhir</dt>
                    <dd class="mt-1 text-sm font-semibold text-gray-900">
                        {{ $stats['terakhir_sync'] ? \Illuminate\Support\Carbon::parse($stats['terakhir_sync'])->format('d/m/Y H:i') : 'Belum pernah' }}
                    </dd>
                </div>
            </dl>
        </div>

        <form method="GET" action="{{ route('users.index') }}" class="border-b border-gray-200 bg-gray-50 p-4">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div class="md:col-span-2">
                    <label for="search" class="block text-sm font-medium text-gray-700">Pencarian</label>
                    <input type="text" name="search" id="search" value="{{ request('search') }}"
                           placeholder="Nama, NIP, username, atau email..."
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                </div>

                <div>
                    <label for="unit_id" class="block text-sm font-medium text-gray-700">Unit</label>
                    <select name="unit_id" id="unit_id"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        <option value="">Semua unit</option>
                        @foreach($units as $id => $nama)
                            <option value="{{ $id }}" @selected((string) request('unit_id') === (string) $id)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="role_id" class="block text-sm font-medium text-gray-700">Role</label>
                    <select name="role_id" id="role_id"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        <option value="">Semua role</option>
                        @foreach($roles as $id => $nama)
                            <option value="{{ $id }}" @selected((string) request('role_id') === (string) $id)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-3 flex gap-2">
                <button type="submit" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    Filter
                </button>
                <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    Reset
                </a>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Nama</th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">NIP / Username</th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Unit</th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Role</th>
                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($users as $user)
                        <tr>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">{{ $user->display_name }}</div>
                                <div class="text-xs text-gray-500">{{ $user->email }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900">{{ $user->nip ?: '-' }}</div>
                                <div class="text-xs text-gray-500">{{ $user->username }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                {{ $user->unit?->nama_unit ?? '-' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($user->role)
                                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold
                                        @if($user->role->name === 'admin') bg-red-100 text-red-800 @else bg-green-100 text-green-800 @endif">
                                        {{ $user->role->display_name }}
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-600">
                                        Belum ada role
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <a href="{{ route('users.edit', $user) }}" class="text-indigo-600 hover:text-indigo-900">Atur role</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">
                                Belum ada user tersinkron. Jalankan <code class="rounded bg-gray-100 px-1 py-0.5">php artisan users:sync</code>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="border-t border-gray-200 px-6 py-3">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
