<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Peran "Staf Operasional" dan "Staf Akuntansi" digabung menjadi "Unit TJSL".
 * Hanya kolom peran di tabel users yang diubah. Username, sandi, nama, dan status akun tetap.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereIn('peran', ['Staf Operasional', 'Staf Akuntansi'])->update(['peran' => 'Unit TJSL']);
    }

    public function down(): void
    {
        // Sengaja kosong: peran lama tiap akun tidak disimpan, jadi tidak ditebak.
    }
};
