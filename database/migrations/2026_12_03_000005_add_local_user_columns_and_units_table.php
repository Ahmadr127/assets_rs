<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Revisi plan: user aset TIDAK dibaca live dari db_user.
     *
     * Tabel `users` dan `units` di db_asset adalah replika yang disinkronkan
     * dari sistem-user. PIC dipilih dari `db_asset.users` (FK lokal).
     */
    public function up(): void
    {
        if (! Schema::hasTable('units')) {
            Schema::create('units', function (Blueprint $table) {
                $table->id();
                $table->string('kode_unit')->unique();
                $table->string('nama_unit');
                $table->text('deskripsi_unit')->nullable();
                $table->string('status_unit')->default('aktif');
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'nama_lengkap')) {
                $table->string('nama_lengkap')->nullable()->after('name');
            }
            if (! Schema::hasColumn('users', 'nip')) {
                $table->string('nip')->nullable()->after('nama_lengkap');
            }
            if (! Schema::hasColumn('users', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('nip')
                    ->constrained('units')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'synced_at')) {
                $table->timestamp('synced_at')->nullable();
            }
        });

        // Backfill nama_lengkap dari kolom name lama agar data lama tetap valid.
        DB::table('users')->whereNull('nama_lengkap')->update([
            'nama_lengkap' => DB::raw('name'),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->index('nip');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['nip']);
            $table->dropForeign(['unit_id']);
            $table->dropColumn(['nama_lengkap', 'nip', 'unit_id', 'synced_at']);
        });

        Schema::dropIfExists('units');
    }
};
