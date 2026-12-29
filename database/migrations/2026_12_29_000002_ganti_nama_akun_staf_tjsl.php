<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nama akun bawaan "Staf Operasional" dan "Staf Akuntansi" diganti "Staf TJSL". Nama orang yang sudah diisi sendiri tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('peran', 'Unit TJSL')->whereIn('nama', ['Staf Operasional', 'Staf Akuntansi'])->update(['nama' => 'Staf TJSL']);
    }

    public function down(): void
    {
        // Sengaja kosong.
    }
};
