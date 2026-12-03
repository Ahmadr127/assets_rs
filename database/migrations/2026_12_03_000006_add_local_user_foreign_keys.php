<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PIC sekarang menunjuk ke users lokal (replika sistem-user),
     * jadi foreign key lintas database tidak lagi diperlukan.
     */
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->foreign('pic_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::table('asset_handovers', function (Blueprint $table) {
            $table->foreign('from_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('to_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('from_unit_id')->references('id')->on('units')->nullOnDelete();
            $table->foreign('to_unit_id')->references('id')->on('units')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('asset_handovers', function (Blueprint $table) {
            $table->dropForeign(['from_user_id']);
            $table->dropForeign(['to_user_id']);
            $table->dropForeign(['from_unit_id']);
            $table->dropForeign(['to_unit_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
        });

        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropForeign(['pic_user_id']);
        });
    }
};
