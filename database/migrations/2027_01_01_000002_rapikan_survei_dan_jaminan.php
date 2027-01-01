<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jaminan: tambah nama_jaminan (boleh kosong, data lama tidak diisi).
 * Survei: hapus kolom buatan aplikasi yang tidak ada di PKBL (omzet_bulanan, rekomendasi, nilai_rekomendasi).
 * Tabel bawaan PKBL tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jaminan', 'nama_jaminan')) {
            Schema::table('jaminan', fn (Blueprint $t) => $t->string('nama_jaminan', 150)->nullable()->after('id_mitra'));
        }
        $hapus = array_values(array_filter(['omzet_bulanan', 'rekomendasi', 'nilai_rekomendasi'], fn ($k) => Schema::hasColumn('survei', $k)));
        if ($hapus) {
            Schema::table('survei', fn (Blueprint $t) => $t->dropColumn($hapus));
        }
    }

    public function down(): void
    {
        // Sengaja kosong supaya nama jaminan yang sudah diisi tidak terhapus.
    }
};
