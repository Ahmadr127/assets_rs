@extends('layouts.app')

@section('title', 'Review PIC')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <a href="{{ route('pic-aliases.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">&larr; Kembali ke Mapping PIC</a>
            <h1 class="mt-2 text-2xl font-bold text-gray-900">Review PIC: {{ $picAlias->alias }}</h1>
            <p class="mt-1 text-sm text-gray-600">Tentukan user yang benar atau tandai alias ini sebagai non-user.</p>
        </div>
        <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-700">{{ number_format($picAlias->fixed_assets_count) }} aset</span>
    </div>

    @if(session('success'))
        <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <form action="{{ route('pic-aliases.update', $picAlias) }}" method="POST" class="space-y-5 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                @csrf
                @method('PATCH')

                <div>
                    <label for="status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select name="status" id="status" class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="pending" @selected(old('status', $picAlias->status) === 'pending')>Pending — belum diputuskan</option>
                        <option value="mapped" @selected(old('status', $picAlias->status) === 'mapped')>Mapped — hubungkan ke user</option>
                        <option value="ignored" @selected(old('status', $picAlias->status) === 'ignored')>Ignored — bukan user / abaikan</option>
                    </select>
                    @error('status')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <x-form.user-picker
                        name="user_id"
                        label="User tujuan"
                        :value="$picAlias->user_id"
                        :text="$picAlias->user ? trim($picAlias->user->nama_lengkap . ($picAlias->user->unit ? ' — ' . $picAlias->user->unit->nama_unit : '')) : ''"
                        placeholder="Cari nama, NIP, atau username..."
                    />
                    <p class="mt-1 text-xs text-gray-500">Wajib dipilih jika status Mapped. Kosongkan jika Pending atau Ignored.</p>
                </div>

                <div>
                    <label for="notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan review</label>
                    <textarea name="notes" id="notes" rows="4"
                              class="block w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                              placeholder="Contoh: nama panggilan, unit, atau alasan diabaikan">{{ old('notes', $picAlias->notes) }}</textarea>
                    @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-4">
                    <a href="{{ route('pic-aliases.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</a>
                    <button type="submit" class="rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">Simpan Review</button>
                </div>
            </form>
        </div>

        <div class="space-y-4">
            <div class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Data Alias</h2>
                <dl class="mt-3 space-y-3 text-sm">
                    <div>
                        <dt class="text-gray-500">Teks asli</dt>
                        <dd class="font-medium text-gray-900">{{ $picAlias->alias }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Normalisasi</dt>
                        <dd class="font-medium text-gray-900">{{ $picAlias->normalized_alias ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Confidence kandidat</dt>
                        <dd class="font-medium text-gray-900">{{ $picAlias->confidence !== null ? number_format($picAlias->confidence, 4) : '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Jumlah aset</dt>
                        <dd class="font-medium text-gray-900">{{ number_format($picAlias->fixed_assets_count) }}</dd>
                    </div>
                </dl>
            </div>

            @if($picAlias->notes)
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-5">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-800">Saran sistem</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-amber-900">{{ $picAlias->notes }}</p>
                    <p class="mt-3 text-xs text-amber-700">Saran bukan keputusan final. Verifikasi nama dan unit sebelum memilih Mapped.</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
