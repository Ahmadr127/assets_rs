@extends('layouts.app')

@section('title', 'Fixed Assets')

@section('content')
<div class="w-full">
    <!-- Header -->
    <div class="flex items-center justify-between mb-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Fixed Assets</h1>
            <p class="text-sm text-gray-600">Kelola aset tetap rumah sakit</p>
        </div>
        <a href="{{ route('fixed-assets.create') }}" 
           class="inline-flex items-center px-3 py-1.5 bg-green-600 border border-transparent rounded text-xs text-white hover:bg-green-700 transition">
            <i class="fas fa-plus mr-1"></i>
            Tambah
        </a>
    </div>

    <!-- Filters -->
    <div class="bg-white p-3 border border-gray-200 shadow rounded mb-3">
        <form method="GET" action="{{ route('fixed-assets.index') }}">
            <!-- Row 1: Satu pencarian teks bebas -->
            <div class="mb-2">
                <label for="q" class="block text-xs font-medium text-gray-700 mb-1">Pencarian</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none">
                        <i class="fas fa-search text-gray-400 text-xs"></i>
                    </div>
                    <input type="text"
                           name="q"
                           id="q"
                           value="{{ request('q') }}"
                           placeholder="Cari nama asset, lokasi, PIC, atau asset number..."
                           autocomplete="off"
                           class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded text-xs bg-white placeholder:text-gray-400 focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                {{-- <p class="mt-1 text-xs text-gray-500">
                    Satu kotak untuk nama asset, lokasi, PIC, dan asset number.
                </p> --}}
            </div>

            <!-- Row 2: Filter kategorikal -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-2">
                <!-- Type Filter -->
                <div>
                    <x-filter-dropdown 
                        name="asset_type_id" 
                        label="Semua Tipe" 
                        :options="$types" 
                        :value="request('asset_type_id')" 
                    />
                </div>
                <!-- Status Filter -->
                <div>
                    <x-filter-dropdown 
                        name="status_id" 
                        label="Semua Status" 
                        :options="$statuses" 
                        :value="request('status_id')" 
                    />
                </div>
                <!-- Condition Filter -->
                <div>
                    <x-filter-dropdown 
                        name="condition_id" 
                        label="Semua Kondisi" 
                        :options="$conditions" 
                        :value="request('condition_id')" 
                    />
                </div>
                <!-- PIC Linkage Filter -->
                <div>
                    <x-filter-dropdown 
                        name="pic_status" 
                        label="Semua Status PIC" 
                        :options="['linked' => 'Sudah terhubung ke user', 'unlinked' => 'Belum terhubung ke user']" 
                        :value="request('pic_status')" 
                    />
                </div>
                <!-- Aksi -->
                <div class="flex items-start space-x-2">
                    <button type="submit"
                            class="flex-1 inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded text-xs text-white bg-green-600 hover:bg-green-700 transition">
                        <i class="fas fa-search mr-1"></i>
                        Cari
                    </button>
                    <button type="button" onclick="clearAllFilters()"
                            class="flex-1 inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded text-xs text-gray-700 bg-white hover:bg-gray-50 transition">
                        <i class="fas fa-times mr-1"></i>
                        Reset
                    </button>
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
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">No</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Kode</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Nama Asset</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tipe</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Lokasi</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Kondisi</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">PIC</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Nilai Awal</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Efektif Mulai</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Taksiran Umur (thn)</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($fixedAssets as $index => $asset)
                    <tr class="hover:bg-gray-50">
                        <td class="px-2 py-2 text-xs text-gray-900 font-medium text-center">
                            {{ ($fixedAssets->currentPage() - 1) * $fixedAssets->perPage() + $index + 1 }}
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            <div class="font-medium">{{ $asset->kode }}</div>
                            @if($asset->kode_manual)
                                <div class="text-xs text-gray-500">{{ $asset->kode_manual }}</div>
                            @endif
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            <div class="font-medium">{{ Str::limit($asset->nama_fixed_asset, 30) }}</div>
                            @if(optional($asset->brandRef)->name)
                                <div class="text-xs text-gray-500">{{ $asset->brandRef->name }}</div>
                            @endif
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">{{ optional($asset->typeRef)->name ?? '-' }}</td>
                        <td class="px-2 py-2 text-xs text-gray-900">{{ optional($asset->location)->name ?? '-' }}</td>
                        <td class="px-2 py-2 text-xs">
                            @php($statusSlug = optional($asset->statusRef)->slug)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium
                                @if($statusSlug === 'aktif') bg-green-100 text-green-800
                                @elseif($statusSlug === 'maintenance') bg-yellow-100 text-yellow-800
                                @elseif($statusSlug === 'rusak') bg-red-100 text-red-800
                                @else bg-gray-100 text-gray-800
                                @endif">
                                {{ optional($asset->statusRef)->name ?? $asset->status_display }}
                            </span>
                        </td>
                        <td class="px-2 py-2 text-xs">
                            @php($condSlug = optional($asset->conditionRef)->slug)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium
                                @if($condSlug === 'baik') bg-green-100 text-green-800
                                @elseif($condSlug === 'rusak_ringan') bg-yellow-100 text-yellow-800
                                @elseif($condSlug === 'rusak_berat') bg-red-100 text-red-800
                                @else bg-gray-100 text-gray-800
                                @endif">
                                {{ optional($asset->conditionRef)->name ?? $asset->condition_display }}
                            </span>
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            <div>{{ Str::limit($asset->pic_display, 20) }}</div>
                            @if($asset->picUser?->unit)
                                <div class="text-gray-500">{{ Str::limit($asset->picUser->unit->nama_unit, 20) }}</div>
                            @endif
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            @if($asset->nilai_awal)
                                Rp {{ number_format($asset->nilai_awal, 0, ',', '.') }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            @if($asset->efektif_mulai)
                                {{ $asset->efektif_mulai->format('d/m/Y') }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-2 py-2 text-xs text-gray-900">
                            {{ $asset->taksiran_umur ? $asset->taksiran_umur . ' thn' : '-' }}
                        </td>
                        <td class="px-2 py-2 text-xs font-medium">
                            <div class="flex items-center space-x-1">
                                <a href="{{ route('fixed-assets.show', $asset) }}" 
                                   class="text-indigo-600 hover:text-indigo-900 p-1" title="Lihat">
                                    <i class="fas fa-eye text-xs"></i>
                                </a>
                                <a href="{{ route('fixed-assets.edit', $asset) }}" 
                                   class="text-yellow-600 hover:text-yellow-900 p-1" title="Edit">
                                    <i class="fas fa-edit text-xs"></i>
                                </a>
                                <form action="{{ route('fixed-assets.destroy', $asset) }}" method="POST" 
                                      class="inline" onsubmit="return confirm('Hapus asset ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-900 p-1" title="Hapus">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="12" class="px-2 py-6 text-center text-xs text-gray-500">
                            <i class="fas fa-inbox text-2xl text-gray-300 mb-1"></i>
                            <div>Tidak ada data</div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    @if($fixedAssets->hasPages())
    <div class="mt-3">
        {{ $fixedAssets->links() }}
    </div>
    @endif
</div>

<script>
function clearAllFilters() {
    const url = new URL(window.location);
    url.search = '';
    window.location.href = url.toString();
}
</script>
@endsection
