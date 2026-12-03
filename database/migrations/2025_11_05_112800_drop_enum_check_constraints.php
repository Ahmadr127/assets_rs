<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Drop CHECK constraints yang dibuat PostgreSQL saat kolom memakai ENUM.
     * Di driver lain (mis. SQLite untuk test) tidak ada constraint ini.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Find and drop status check constraint
        $statusConstraint = DB::select("
            SELECT conname
            FROM pg_constraint
            WHERE conrelid = 'fixed_assets'::regclass
            AND contype = 'c'
            AND conname LIKE '%status%check%'
        ");

        if (! empty($statusConstraint)) {
            $constraintName = $statusConstraint[0]->conname;
            DB::statement("ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS {$constraintName}");
        }

        // Find and drop kondisi check constraint
        $kondisiConstraint = DB::select("
            SELECT conname
            FROM pg_constraint
            WHERE conrelid = 'fixed_assets'::regclass
            AND contype = 'c'
            AND conname LIKE '%kondisi%check%'
        ");

        if (! empty($kondisiConstraint)) {
            $constraintName = $kondisiConstraint[0]->conname;
            DB::statement("ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS {$constraintName}");
        }

        // Also try with exact names (fallback)
        DB::statement('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_status_check');
        DB::statement('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_kondisi_check');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Re-create check constraints for ENUM values
        DB::statement("
            ALTER TABLE fixed_assets
            ADD CONSTRAINT fixed_assets_status_check
            CHECK (status IN ('aktif', 'tidak_aktif', 'maintenance', 'rusak'))
        ");

        DB::statement("
            ALTER TABLE fixed_assets
            ADD CONSTRAINT fixed_assets_kondisi_check
            CHECK (kondisi IN ('baik', 'rusak_ringan', 'rusak_berat', 'tidak_layak'))
        ");
    }
};
