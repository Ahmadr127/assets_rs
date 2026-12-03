@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="space-y-6">
    <!-- Welcome Section -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6">
            <h2 class="text-2xl font-bold text-gray-900 mb-2">Selamat Datang, {{ $user->name }}!</h2>
            <p class="text-gray-600">Dashboard Aset RS - Sistem Manajemen Aset Rumah Sakit</p>
        </div>
    </div>

    <!-- Statistik Aset -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="text-sm font-medium text-gray-500">Total Aset</div>
            <div class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($statistics['total_assets'], 0, ',', '.') }}</div>
        </div>
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="text-sm font-medium text-gray-500">PIC Terhubung</div>
            <div class="mt-2 text-3xl font-bold text-green-600">{{ number_format($statistics['assets_with_pic'], 0, ',', '.') }}</div>
        </div>
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="text-sm font-medium text-gray-500">PIC Belum Terhubung</div>
            <div class="mt-2 text-3xl font-bold text-amber-600">{{ number_format($statistics['assets_without_pic'], 0, ',', '.') }}</div>
        </div>
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="text-sm font-medium text-gray-500">Serah Terima Bulan Ini</div>
            <div class="mt-2 text-3xl font-bold text-indigo-600">{{ number_format($statistics['handovers_this_month'], 0, ',', '.') }}</div>
        </div>
    </div>

    <!-- Quick Actions Card -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Aksi Cepat</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @if($user->hasPermission('manage_fixed_assets'))
                <a href="{{ route('fixed-assets.index') }}" class="flex items-center p-4 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition-colors group">
                    <div class="w-10 h-10 bg-indigo-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-indigo-700 transition-colors">
                        <i class="fas fa-boxes text-white"></i>
                    </div>
                    <div>
                        <div class="text-indigo-900 font-medium">Daftar Aset</div>
                        <div class="text-sm text-indigo-600">Lihat dan kelola aset tetap</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_fixed_assets'))
                <a href="{{ route('imports.index') }}" class="flex items-center p-4 bg-emerald-50 rounded-lg hover:bg-emerald-100 transition-colors group">
                    <div class="w-10 h-10 bg-emerald-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-emerald-700 transition-colors">
                        <i class="fas fa-file-import text-white"></i>
                    </div>
                    <div>
                        <div class="text-emerald-900 font-medium">Import Aset</div>
                        <div class="text-sm text-emerald-600">Unggah data aset dari Excel</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_users'))
                <a href="{{ route('users.index') }}" class="flex items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors group">
                    <div class="w-10 h-10 bg-blue-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-blue-700 transition-colors">
                        <i class="fas fa-users text-white"></i>
                    </div>
                    <div>
                        <div class="text-blue-900 font-medium">Kelola Pengguna</div>
                        <div class="text-sm text-blue-600">Manajemen data pengguna</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_roles'))
                <a href="{{ route('roles.index') }}" class="flex items-center p-4 bg-green-50 rounded-lg hover:bg-green-100 transition-colors group">
                    <div class="w-10 h-10 bg-green-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-green-700 transition-colors">
                        <i class="fas fa-user-tag text-white"></i>
                    </div>
                    <div>
                        <div class="text-green-900 font-medium">Kelola Role</div>
                        <div class="text-sm text-green-600">Manajemen role pengguna</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_permissions'))
                <a href="{{ route('permissions.index') }}" class="flex items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors group">
                    <div class="w-10 h-10 bg-purple-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-purple-700 transition-colors">
                        <i class="fas fa-key text-white"></i>
                    </div>
                    <div>
                        <div class="text-purple-900 font-medium">Kelola Permission</div>
                        <div class="text-sm text-purple-600">Manajemen izin akses</div>
                    </div>
                </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
