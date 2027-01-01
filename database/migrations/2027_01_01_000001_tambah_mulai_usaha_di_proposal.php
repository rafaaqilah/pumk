<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tambah kolom mulai_usaha di proposal_mitra (boleh kosong). Data yang sudah ada tidak diubah, tabel bawaan PKBL tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('proposal_mitra', 'mulai_usaha')) {
            Schema::table('proposal_mitra', fn (Blueprint $t) => $t->date('mulai_usaha')->nullable()->after('nama_usaha'));
        }
    }

    public function down(): void
    {
        // Sengaja kosong supaya isian tidak terhapus.
    }
};
