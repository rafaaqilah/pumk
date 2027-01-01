<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Nama tabel penyaluran (buatan aplikasi) menjadi penyaluran_dana. Isi, kolom, dan relasinya tetap. Tabel bawaan PKBL tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('penyaluran') && ! Schema::hasTable('penyaluran_dana')) {
            Schema::rename('penyaluran', 'penyaluran_dana');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('penyaluran_dana') && ! Schema::hasTable('penyaluran')) {
            Schema::rename('penyaluran_dana', 'penyaluran');
        }
    }
};
