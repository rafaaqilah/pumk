<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data lama hanya boleh berisi yang benar-benar tercatat di PKBL. Saat data lama dipindahkan, tabel buatan aplikasi
 * (penyaluran dan jaminan) sempat diisi tanggal kontrak dan perkiraan rekening. Isian itu dikosongkan di sini.
 * Tabel bawaan PKBL tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penyaluran', fn (Blueprint $t) => $t->date('tanggal')->nullable()->change());
        DB::table('penyaluran')->where('keterangan', 'Data lama')->whereNull('dicatat_oleh')->whereNull('id_transaksi')
            ->update(['tanggal' => null, 'rekening_sumber' => null]);

        // Hanya baris hasil pemindahan yang belum pernah diubah pengguna
        DB::table('jaminan')->join('mitra', 'mitra.id', '=', 'jaminan.id_mitra')
            ->whereColumn('jaminan.tanggal_terima', 'mitra.tglkontrak')->whereColumn('jaminan.created_at', 'jaminan.updated_at')
            ->whereNull('jaminan.nomor_dokumen')->whereNull('jaminan.tempat_simpan')->whereNull('jaminan.alamat_jaminan')->whereNull('jaminan.tanggal_kembali')
            ->where('mitra.tglkontrak', '<=', '2024-06-30')
            ->update(['jaminan.tanggal_terima' => null]);
    }

    public function down(): void
    {
        // Sengaja kosong.
    }
};
