<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Setelah `users` menjadi tabel lokal (replika sistem-user), pivot
     * `user_roles` tidak lagi diperlukan: role aset disimpan di `users.role_id`.
     *
     * Sekaligus pasang FK lokal untuk `pic_aliases.user_id` dan
     * `pic_aliases.verified_by` yang sebelumnya hanya ID tanpa integritas.
     */
    public function up(): void
    {
        Schema::dropIfExists('user_roles');

        Schema::table('pic_aliases', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pic_aliases', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['verified_by']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });
    }
};
