<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jaminan: hapus kolom buatan aplikasi yang tidak ada di PKBL dan tidak ada isiannya di form. Tabel bawaan PKBL tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        $hapus = array_values(array_filter(['nomor_dokumen', 'atas_nama', 'nilai_taksiran'], fn ($k) => Schema::hasColumn('jaminan', $k)));
        if ($hapus) {
            Schema::table('jaminan', fn (Blueprint $t) => $t->dropColumn($hapus));
        }
    }

    public function down(): void
    {
        // Sengaja kosong: kolomnya tidak dipakai lagi.
    }
};
