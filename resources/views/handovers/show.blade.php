@extends('layouts.app')

@section('title', 'Detail Serah Terima')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <a href="{{ route('fixed-assets.handovers.index', $handover->fixedAsset) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">&larr; Kembali ke riwayat aset</a>
            <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $handover->document_number }}</h1>
            <p class="mt-1 text-sm text-gray-600">Dokumen serah terima aset {{ $handover->fixedAsset?->kode }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('handovers.print', $handover) }}" target="_blank"
               class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700">
                <i class="fas fa-print mr-2"></i> Cetak
            </a>
            <a href="{{ route('fixed-assets.handovers.index', $handover->fixedAsset) }}"
               class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">
                Riwayat
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Tanggal</p>
            <p class="mt-1 text-lg font-semibold text-gray-900">{{ $handover->handover_date->format('d/m/Y') }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Status</p>
            <p class="mt-1">
                <span class="inline-flex rounded-full bg-green-100 px-2 py-1 text-sm font-semibold text-green-800">{{ ucfirst($handover->status) }}</span>
            </p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Dibuat oleh</p>
            <p class="mt-1 text-sm font-semibold text-gray-900">{{ $handover->creator?->nama_lengkap ?? '-' }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">PIC</h2>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="rounded-md border border-gray-200 p-4">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">PIC Lama</p>
                        <p class="mt-1 text-base font-semibold text-gray-900">{{ $handover->from_pic_name ?: '-' }}</p>
                        <p class="text-sm text-gray-500">{{ $handover->fromUnit?->nama_unit ?? '-' }}</p>
                    </div>
                    <div class="rounded-md border border-green-200 bg-green-50 p-4">
                        <p class="text-xs font-medium uppercase tracking-wide text-green-700">PIC Baru</p>
                        <p class="mt-1 text-base font-semibold text-gray-900">{{ $handover->to_pic_name }}</p>
                        <p class="text-sm text-gray-600">{{ $handover->toUnit?->nama_unit ?? '-' }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Catatan</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-gray-800">{{ $handover->notes ?: 'Tidak ada catatan.' }}</p>
            </div>
        </div>

        <div class="lg:col-span-1">
            <div class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Aset</h2>
                <dl class="mt-3 space-y-3 text-sm">
                    <div>
                        <dt class="text-gray-500">Nama</dt>
                        <dd class="font-medium text-gray-900">{{ $handover->fixedAsset?->nama_fixed_asset ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Kode</dt>
                        <dd class="font-medium text-gray-900">{{ $handover->fixedAsset?->kode ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Lokasi</dt>
                        <dd class="font-medium text-gray-900">{{ $handover->location?->name ?? $handover->fixedAsset?->location?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Kondisi</dt>
                        <dd class="font-medium text-gray-900">{{ $handover->conditionRef?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Status Aset</dt>
                        <dd class="font-medium text-gray-900">{{ $handover->statusRef?->name ?? '-' }}</dd>
                    </div>
                </dl>

                @if($handover->attachment_path)
                    <a href="{{ route('handovers.attachment', $handover) }}" class="mt-4 inline-flex items-center text-sm font-medium text-indigo-600 hover:text-indigo-900">
                        <i class="fas fa-paperclip mr-2"></i> Unduh lampiran
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
