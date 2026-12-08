<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mempercepat endpoint GET /api/assets/tipe/{tipe}.
 *
 * Query utamanya: WHERE asset_type_id = ? ORDER BY created_at DESC, id DESC.
 * Index gabungan ini membuat PostgreSQL membaca hanya baris tipe tersebut
 * dalam urutan yang dibutuhkan, tanpa full scan + sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->index(
                ['asset_type_id', 'created_at', 'id'],
                'fixed_assets_type_created_id_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropIndex('fixed_assets_type_created_id_index');
        });
    }
};
