@extends('layouts.app')

@section('title', 'Serah Terima Aset')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <a href="{{ route('fixed-assets.handovers.index', $fixedAsset) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">&larr; Kembali ke riwayat</a>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">Serah Terima Aset</h1>
        <p class="mt-1 text-sm text-gray-600">PIC aset akan berpindah setelah dokumen ini disimpan.</p>
    </div>

    @if($errors->any())
        <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <form action="{{ route('fixed-assets.handovers.store', $fixedAsset) }}" method="POST" enctype="multipart/form-data"
                  class="space-y-5 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                @csrf

                <div>
                    <x-form.user-picker
                        name="to_user_id"
                        label="PIC Baru"
                        :value="old('to_user_id')"
                        :text="old('to_user_id_text', '')"
                        placeholder="Cari nama, NIP, atau username..."
                    />
                    <p class="mt-1 text-xs text-gray-500">PIC baru wajib user dari tabel user aset (replika sistem-user).</p>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="handover_date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Serah Terima <span class="text-red-500">*</span></label>
                        <input type="date" name="handover_date" id="handover_date"
                               value="{{ old('handover_date', now()->toDateString()) }}"
                               class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('handover_date')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="location_id" class="mb-1 block text-sm font-medium text-gray-700">Lokasi</label>
                        <select name="location_id" id="location_id" class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Ikuti data aset</option>
                            @foreach($locations as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('location_id', $fixedAsset->location_id) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('location_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="condition_id" class="mb-1 block text-sm font-medium text-gray-700">Kondisi</label>
                        <select name="condition_id" id="condition_id" class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Ikuti data aset</option>
                            @foreach($conditions as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('condition_id', $fixedAsset->condition_id) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('condition_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="status_id" class="mb-1 block text-sm font-medium text-gray-700">Status Aset</label>
                        <select name="status_id" id="status_id" class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Ikuti data aset</option>
                            @foreach($statuses as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('status_id', $fixedAsset->status_id) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('status_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" id="notes" rows="4"
                              class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                              placeholder="Catatan kondisi, kelengkapan, atau keterangan lain">{{ old('notes') }}</textarea>
                    @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="attachment" class="mb-1 block text-sm font-medium text-gray-700">Lampiran (opsional)</label>
                    <input type="file" name="attachment" id="attachment" accept=".pdf,.jpg,.jpeg,.png"
                           class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700">
                    <p class="mt-1 text-xs text-gray-500">PDF/JPG/PNG, maksimal 5 MB.</p>
                    @error('attachment')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-4">
                    <a href="{{ route('fixed-assets.handovers.index', $fixedAsset) }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</a>
                    <button type="submit" class="rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">Simpan Serah Terima</button>
                </div>
            </form>
        </div>

        <div class="space-y-4">
            <div class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Aset</h2>
                <dl class="mt-3 space-y-3 text-sm">
                    <div>
                        <dt class="text-gray-500">Nama</dt>
                        <dd class="font-medium text-gray-900">{{ $fixedAsset->nama_fixed_asset ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Kode</dt>
                        <dd class="font-medium text-gray-900">{{ $fixedAsset->kode ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">PIC lama</dt>
                        <dd class="font-medium text-gray-900">{{ $fixedAsset->pic_display }}</dd>
                        <dd class="text-xs text-gray-500">{{ $fixedAsset->picUser?->unit?->nama_unit ?? '-' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-lg border border-blue-200 bg-blue-50 p-5 text-sm text-blue-900">
                <p class="font-semibold">Setelah disimpan:</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    <li>Nomor dokumen dibuat otomatis.</li>
                    <li>PIC aset berubah ke user baru.</li>
                    <li>Nama PIC lama dan baru disimpan sebagai snapshot.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
