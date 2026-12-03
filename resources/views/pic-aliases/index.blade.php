@extends('layouts.app')

@section('title', 'Mapping PIC')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Mapping PIC</h1>
            <p class="mt-1 text-sm text-gray-600">Hubungkan teks PIC lama ke user dari tabel user aset (replika sistem-user).</p>
        </div>
        <form action="{{ route('pic-aliases.apply') }}" method="POST" onsubmit="return confirm('Terapkan semua alias berstatus mapped ke data aset? Tindakan ini hanya mengisi pic_user_id, teks PIC lama tidak diubah.')">
            @csrf
            <button type="submit" @disabled($stats['mapped'] === 0)
                    class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 disabled:bg-gray-300 disabled:cursor-not-allowed">
                <i class="fas fa-link mr-2"></i> Terapkan {{ $stats['mapped'] }} Mapping
            </button>
        </form>
    </div>

    @if(session('success'))
        <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Belum diputuskan</p>
            <p class="mt-1 text-2xl font-bold text-amber-600">{{ number_format($stats['pending']) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Sudah mapped</p>
            <p class="mt-1 text-2xl font-bold text-green-600">{{ number_format($stats['mapped']) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Diabaikan</p>
            <p class="mt-1 text-2xl font-bold text-gray-600">{{ number_format($stats['ignored']) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Aset dengan PIC teks</p>
            <p class="mt-1 text-2xl font-bold text-indigo-600">{{ number_format($stats['assets']) }}</p>
        </div>
    </div>

    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <form method="GET" action="{{ route('pic-aliases.index') }}" class="flex flex-col gap-3 border-b border-gray-200 p-4 md:flex-row md:items-end">
            <div class="flex-1">
                <label for="search" class="mb-1 block text-xs font-medium text-gray-700">Cari teks PIC</label>
                <input type="text" name="search" id="search" value="{{ request('search') }}"
                       placeholder="Contoh: Zr. Dian"
                       class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div class="w-full md:w-52">
                <label for="status" class="mb-1 block text-xs font-medium text-gray-700">Status</label>
                <select name="status" id="status" class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Semua status</option>
                    <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                    <option value="mapped" @selected(request('status') === 'mapped')>Mapped</option>
                    <option value="ignored" @selected(request('status') === 'ignored')>Ignored</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Filter</button>
                <a href="{{ route('pic-aliases.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Reset</a>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">PIC Lama</th>
                        <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Aset</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Kandidat User</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Confidence</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($aliases as $alias)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="text-sm font-medium text-gray-900">{{ $alias->alias }}</div>
                                <div class="text-xs text-gray-500">Normalisasi: {{ $alias->normalized_alias ?: '-' }}</div>
                            </td>
                            <td class="px-4 py-3 text-right text-sm font-semibold text-gray-900">{{ number_format($alias->fixed_assets_count) }}</td>
                            <td class="px-4 py-3">
                                @if($alias->user)
                                    <div class="text-sm text-gray-900">{{ $alias->user->nama_lengkap }}</div>
                                    <div class="text-xs text-gray-500">{{ $alias->user->unit?->nama_unit ?? 'Tanpa unit' }}</div>
                                @else
                                    <span class="text-sm text-gray-400">Belum ada kandidat</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700">
                                {{ $alias->confidence !== null ? number_format($alias->confidence, 4) : '-' }}
                            </td>
                            <td class="px-4 py-3">
                                @if($alias->status === \App\Models\PicAlias::STATUS_MAPPED)
                                    <span class="inline-flex rounded-full bg-green-100 px-2 py-1 text-xs font-semibold text-green-800">Mapped</span>
                                @elseif($alias->status === \App\Models\PicAlias::STATUS_IGNORED)
                                    <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-700">Ignored</span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Pending</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-sm">
                                <a href="{{ route('pic-aliases.edit', $alias) }}" class="font-medium text-indigo-600 hover:text-indigo-900">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-500">Tidak ada alias yang cocok dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($aliases->hasPages())
            <div class="border-t border-gray-200 px-4 py-3">{{ $aliases->links() }}</div>
        @endif
    </div>
</div>
@endsection
