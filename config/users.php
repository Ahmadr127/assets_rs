<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sinkronisasi user dari sistem-user
    |--------------------------------------------------------------------------
    |
    | `users:sync` menyalin seluruh user/unit. Selain lewat command, aplikasi
    | juga dapat menarik satu user saat login (just-in-time) agar user baru di
    | sistem-user bisa langsung masuk tanpa menjalankan command manual.
    |
    */

    'enabled' => env('USERS_SYNC_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Just-in-time sync saat login
    |--------------------------------------------------------------------------
    |
    | Bila true, login yang tidak menemukan user di tabel lokal akan mencoba
    | mengambil user tersebut dari db_user lalu menyalinnya.
    |
    */

    'jit_enabled' => env('USERS_SYNC_JIT', true),

    /*
    |--------------------------------------------------------------------------
    | Masa tenggang saat sumber tidak tersedia (detik)
    |--------------------------------------------------------------------------
    |
    | Jika koneksi db_user gagal, aplikasi tidak mencoba lagi selama durasi ini
    | agar login tidak menunggu timeout berulang kali.
    |
    */

    'unavailable_cooldown' => env('USERS_SYNC_COOLDOWN', 60),

];
