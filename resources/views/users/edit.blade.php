@extends('layouts.app')

@section('title', 'Atur Role User')

@section('content')
<div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6 border-b border-gray-200">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">Atur Role User</h2>
                <p class="mt-1 text-sm text-gray-600">
                    Data induk user berasal dari sistem-user dan tidak diubah di sini.
                </p>
            </div>
            <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-md bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-200">
                Kembali
            </a>
        </div>

        <dl class="mt-6 grid grid-cols-1 gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs uppercase tracking-wide text-gray-500">Nama lengkap</dt>
                <dd class="mt-1 text-sm font-semibold text-gray-900">{{ $user->display_name }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-gray-500">NIP</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $user->nip ?: '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-gray-500">Username / Email</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $user->username }} &middot; {{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-gray-500">Unit</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $user->unit?->nama_unit ?? '-' }}</dd>
            </div>
        </dl>

        <form action="{{ route('users.update', $user) }}" method="POST" class="mt-6">
            @csrf
            @method('PUT')

            <div class="max-w-md">
                <x-form.search-select
                    name="role_id"
                    label="Role aset"
                    :options="$roles->pluck('display_name', 'id')->all()"
                    :value="$user->role_id"
                    placeholder="Tanpa role"
                    :clearable="true"
                    search-placeholder="Cari role..."
                />
                @error('role_id')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
                <p class="mt-2 text-xs text-gray-500">
                    Role menentukan akses menu aset. Hanya <code class="rounded bg-gray-100 px-1 py-0.5">admin</code> dan
                    <code class="rounded bg-gray-100 px-1 py-0.5">user</code> yang dipakai.
                </p>
            </div>

            <div class="mt-6 flex justify-end">
                <button type="submit" class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">
                    Simpan Role
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
