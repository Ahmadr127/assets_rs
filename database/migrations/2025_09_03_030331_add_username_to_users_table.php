<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'username')) {
                $table->string('username')->nullable()->after('name');
            }
        });

        // Update existing users with a default username based on their id.
        // CONCAT hanya ada di MySQL/PostgreSQL; SQLite memakai operator ||.
        $concat = DB::getDriverName() === 'sqlite'
            ? "('user_' || id)"
            : "CONCAT('user_', id)";

        DB::table('users')->whereNull('username')->update([
            'username' => DB::raw($concat),
        ]);

        // Make username not null and unique
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
            $table->unique('username');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
