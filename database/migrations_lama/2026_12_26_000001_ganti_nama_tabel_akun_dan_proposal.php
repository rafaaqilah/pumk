<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Nama "akun" dan "proposal" dipakai oleh tabel asli database pkbl,
 * jadi tabel milik aplikasi memakai nama akun_sistem dan proposal_mitra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('akun', 'akun_sistem');
        Schema::rename('proposal', 'proposal_mitra');
    }

    public function down(): void
    {
        Schema::rename('proposal_mitra', 'proposal');
        Schema::rename('akun_sistem', 'akun');
    }
};
