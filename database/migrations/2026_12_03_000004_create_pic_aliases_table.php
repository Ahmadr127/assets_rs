<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemetaan teks PIC lama ke user shared (db_user.users).
     *
     * normalized_alias sengaja tidak unique: varian teks seperti
     * "Umar / Anshar IT" dan "Umar/Anshar IT" dapat memiliki
     * normalisasi yang sama dan tetap perlu disimpan sebagai alias.
     */
    public function up(): void
    {
        Schema::create('pic_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('alias', 255)->unique();
            $table->string('normalized_alias', 255);
            $table->bigInteger('user_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->text('notes')->nullable();
            $table->bigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index('normalized_alias');
            $table->index('user_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pic_aliases');
    }
};
