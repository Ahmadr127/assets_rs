<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Opsi B: PIC menunjuk ke db_user.users.id.
     * Sengaja tanpa foreign key karena berada di database berbeda.
     */
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->bigInteger('pic_user_id')->nullable()->after('pic');
            $table->index('pic_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropIndex(['pic_user_id']);
            $table->dropColumn('pic_user_id');
        });
    }
};
