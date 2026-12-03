<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat serah terima aset.
     *
     * from/to user dan unit adalah ID shared (db_user) tanpa FK.
     * Nama PIC disimpan sebagai snapshot agar riwayat tetap terbaca
     * walaupun user dihapus atau namanya berubah.
     */
    public function up(): void
    {
        Schema::create('asset_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')
                ->constrained('fixed_assets')
                ->restrictOnDelete();
            $table->string('document_number', 100)->unique();
            $table->date('handover_date');

            $table->bigInteger('from_user_id')->nullable();
            $table->string('from_pic_name', 255)->nullable();
            $table->bigInteger('from_unit_id')->nullable();

            $table->bigInteger('to_user_id')->nullable();
            $table->string('to_pic_name', 255);
            $table->bigInteger('to_unit_id')->nullable();

            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('condition_id')->nullable()->constrained('asset_conditions')->nullOnDelete();
            $table->foreignId('status_id')->nullable()->constrained('asset_statuses')->nullOnDelete();

            $table->text('notes')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->string('status', 20)->default('completed');

            $table->bigInteger('created_by')->nullable();
            $table->bigInteger('updated_by')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['fixed_asset_id', 'handover_date']);
            $table->index('from_user_id');
            $table->index('to_user_id');
            $table->index('status');
        });

        // Nomor dokumen global: BAST/YYYY/0001.
        // Sequence hanya ada di PostgreSQL; test SQLite memakai MAX(document_number).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE SEQUENCE IF NOT EXISTS asset_handover_number_seq START 1');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP SEQUENCE IF EXISTS asset_handover_number_seq');
        }

        Schema::dropIfExists('asset_handovers');
    }
};
