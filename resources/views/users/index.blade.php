@extends('layouts.app')

@section('title', 'Kelola Users')

@section('content')
<div class="w-full">
    <!-- Header -->
    <div class="flex items-center justify-between mb-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Kelola Users</h1>
            <p class="text-sm text-gray-600">Kelola replika user dari sistem-user. Data induk hanya berubah lewat sinkronisasi.</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('users.sync') }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center px-3 py-1.5 bg-green-600 border border-transparent rounded text-xs text-white hover:bg-green-700 transition">
                    <i class="fas fa-rotate mr-1"></i>
                    Sinkronkan
                </button>
            </form>
            <a href="{{ route('users.index') }}"
               class="inline-flex items-center px-3 py-1.5 bg-white border border-gray-300 rounded text-xs text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrows-rotate mr-1"></i>
                Muat ulang
            </a>
        </div>
    </div>

    <!-- Ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 mb-3">
        <div class="bg-white p-3 border border-gray-200 shadow rounded">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total user</p>
            <p class="mt-1 text-xl font-bold text-gray-900">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-3 border border-gray-200 shadow rounded">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Tanpa role</p>
            <p class="mt-1 text-xl font-bold {{ $stats['tanpa_role'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">
                {{ number_format($stats['tanpa_role']) }}
            </p>
        </div>
        <div class="bg-white p-3 border border-gray-200 shadow rounded">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Tanpa unit</p>
            <p class="mt-1 text-xl font-bold {{ $stats['tanpa_unit'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">
                {{ number_format($stats['tanpa_unit']) }}
            </p>
        </div>
        <div class="bg-white p-3 border border-gray-200 shadow rounded">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Sinkron terakhir</p>
            <p class="mt-1 text-sm font-semibold text-gray-900">
                {{ $stats['terakhir_sync'] ? \Illuminate\Support\Carbon::parse($stats['terakhir_sync'])->format('d/m/Y H:i') : 'Belum pernah' }}
            </p>
        </div>
    </div>

    <!-- Filters: satu baris -->
    <div class="bg-white p-3 border border-gray-200 shadow rounded mb-3">
        <form method="GET" action="{{ route('users.index') }}">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                <!-- Pencarian -->
                <div class="md:col-span-4">
                    <label for="search" class="block text-xs font-medium text-gray-700 mb-1">Pencarian</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400 text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               id="search"
                               value="{{ request('search') }}"
                               placeholder="Cari nama, NIP, username, atau email..."
                               autocomplete="off"
                               class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded text-xs bg-white placeholder:text-gray-400 focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500">
                    </div>
                </div>

                <!-- Unit -->
                <div class="md:col-span-3">
                    <x-form.search-select
                        name="unit_id"
                        label="Unit"
                        size="sm"
                        :options="$units"
                        :value="request('unit_id')"
                        placeholder="Semua unit"
                        search-placeholder="Cari unit..."
                    />
                </div>

                <!-- Role -->
                <div class="md:col-span-3">
                    <x-form.search-select
                        name="role_id"
                        label="Role"
                        size="sm"
                        :options="$roles"
                        :value="request('role_id')"
                        placeholder="Semua role"
                        search-placeholder="Cari role..."
                    />
                </div>

                <!-- Aksi -->
                <div class="md:col-span-2 flex items-end gap-2">
                    <button type="submit"
                            class="flex-1 inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded text-xs text-white bg-green-600 hover:bg-green-700 transition">
                        <i class="fas fa-search mr-1"></i>
                        Cari
                    </button>
                    <a href="{{ route('users.index') }}"
                       class="flex-1 inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded text-xs text-gray-700 bg-white hover:bg-gray-50 transition">
                        <i class="fas fa-times mr-1"></i>
                        Reset
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white shadow border border-gray-200 rounded overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Nama</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">NIP / Username</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Unit</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Role</th>
                        <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($users as $user)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2">
                                <div class="text-xs font-medium text-gray-900">{{ $user->display_name }}</div>
                                <div class="text-xs text-gray-500">{{ $user->email ?: '-' }}</div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="text-xs text-gray-900">{{ $user->nip ?: '-' }}</div>
                                <div class="text-xs text-gray-500">{{ $user->username ?: '-' }}</div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                {{ $user->unit?->nama_unit ?? '-' }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                @if($user->role)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium
                                        @if($user->role->name === 'admin') bg-red-100 text-red-800 @else bg-green-100 text-green-800 @endif">
                                        {{ $user->role->display_name }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                        Belum ada role
                                    </span>
                                @endif
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs font-medium">
                                <div class="flex items-center justify-end space-x-1">
                                    <a href="{{ route('users.edit', $user) }}"
                                       class="text-indigo-600 hover:text-indigo-900 p-1" title="Atur role">
                                        <i class="fas fa-user-shield text-xs"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-xs text-gray-500">
                                <i class="fas fa-inbox text-2xl text-gray-300 mb-1"></i>
                                <div>Tidak ada data</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="border-t border-gray-200 px-3 py-2">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
