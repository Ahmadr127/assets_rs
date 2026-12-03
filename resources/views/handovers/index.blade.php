@extends('layouts.app')

@section('title', 'Riwayat Serah Terima')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <a href="{{ route('fixed-assets.show', $fixedAsset) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">&larr; Kembali ke aset</a>
            <h1 class="mt-2 text-2xl font-bold text-gray-900">Riwayat Serah Terima</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $fixedAsset->nama_fixed_asset ?: '-' }} &middot; {{ $fixedAsset->kode }}</p>
        </div>
        <a href="{{ route('fixed-assets.handovers.create', $fixedAsset) }}"
           class="inline-flex items-center justify-center rounded-md bg-green-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-700">
            <i class="fas fa-right-left mr-2"></i> Serah Terima Baru
        </a>
    </div>

    @if(session('success'))
        <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">PIC Saat Ini</p>
            <p class="mt-1 text-lg font-semibold text-gray-900">{{ $fixedAsset->pic_display }}</p>
            <p class="text-sm text-gray-500">{{ $fixedAsset->picUser?->unit?->nama_unit ?? ($fixedAsset->pic_user_id ? 'User shared' : 'Belum terhubung ke user') }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total Dokumen</p>
            <p class="mt-1 text-lg font-semibold text-gray-900">{{ number_format($handovers->total()) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Kode Aset</p>
            <p class="mt-1 text-lg font-semibold text-gray-900">{{ $fixedAsset->kode ?: '-' }}</p>
        </div>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Dokumen</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Tanggal</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">PIC Lama</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">PIC Baru</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($handovers as $handover)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="text-sm font-semibold text-gray-900">{{ $handover->document_number }}</div>
                                <div class="text-xs text-gray-500">{{ $handover->fixedAsset?->kode }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700">{{ $handover->handover_date->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">
                                <div class="text-sm text-gray-900">{{ $handover->from_pic_name ?: '-' }}</div>
                                <div class="text-xs text-gray-500">{{ $handover->fromUnit?->nama_unit ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-sm text-gray-900">{{ $handover->to_pic_name }}</div>
                                <div class="text-xs text-gray-500">{{ $handover->toUnit?->nama_unit ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if($handover->status === \App\Models\AssetHandover::STATUS_COMPLETED)
                                    <span class="inline-flex rounded-full bg-green-100 px-2 py-1 text-xs font-semibold text-green-800">Selesai</span>
                                @elseif($handover->status === \App\Models\AssetHandover::STATUS_CANCELLED)
                                    <span class="inline-flex rounded-full bg-red-100 px-2 py-1 text-xs font-semibold text-red-800">Dibatalkan</span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Draft</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-sm">
                                <a href="{{ route('handovers.show', $handover) }}" class="font-medium text-indigo-600 hover:text-indigo-900">Detail</a>
                                <a href="{{ route('handovers.print', $handover) }}" target="_blank" class="ml-3 font-medium text-gray-600 hover:text-gray-900">Cetak</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-500">Belum ada riwayat serah terima untuk aset ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($handovers->hasPages())
            <div class="border-t border-gray-200 px-4 py-3">{{ $handovers->links() }}</div>
        @endif
    </div>
</div>
@endsection
