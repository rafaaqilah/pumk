<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jaminan lama yang pengembaliannya tertulis di PKBL: kontrak 188, "... diambil 08/01/2013".
 * Hanya tabel jaminan (buatan aplikasi) yang diisi; tabel mitra tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('jaminan')->whereNull('tanggal_kembali')
            ->whereIn('id_mitra', DB::table('mitra')->where('nokontrak', '188')->where('jaminan', 'like', '%diambil 08/01/2013%')->pluck('id'))
            ->update(['tanggal_kembali' => '2013-01-08']);
    }

    public function down(): void
    {
        // Sengaja kosong.
    }
};
