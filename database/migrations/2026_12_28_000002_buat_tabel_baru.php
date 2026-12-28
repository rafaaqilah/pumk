<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tabel untuk data yang tidak ada tempatnya di PKBL. Tabel proposal bawaan PKBL (rekap per lokasi) tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_mitra', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 20)->unique();
            $t->date('tanggal');
            $t->string('nama', 100);
            $t->string('nama_usaha', 150)->nullable();
            $t->string('no_ktp', 20)->nullable();
            $t->string('no_telp', 20)->nullable();
            $t->string('alamat')->nullable();
            $t->string('alamat_usaha')->nullable();
            $t->string('provinsi', 40);
            $t->string('kabupaten', 60);
            $t->string('sektor', 30);
            $t->string('jenis', 10)->default('Baru');
            $t->decimal('nilai_pengajuan', 18, 2);
            $t->string('status', 20)->default('Diajukan')->index();
            $t->date('tanggal_keputusan')->nullable();
            $t->decimal('nilai_disetujui', 18, 2)->nullable();
            $t->text('catatan_kelayakan')->nullable();
            $t->foreignId('dinilai_oleh')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('survei', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_proposal')->constrained('proposal_mitra')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('petugas', 100);
            $t->string('petugas_2')->nullable();
            $t->decimal('omzet_bulanan', 18, 2)->nullable();
            $t->date('mulai_usaha')->nullable();
            $t->string('rekomendasi', 20)->nullable();
            $t->decimal('nilai_rekomendasi', 18, 2)->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
        });
        Schema::create('jaminan', function (Blueprint $t) {
            $t->id();
            $this->mitra($t);
            $t->string('jenis', 50);
            $t->string('nomor_dokumen', 80)->nullable();
            $t->string('atas_nama', 100)->nullable();
            $t->decimal('nilai_taksiran', 18, 2)->nullable();
            $t->date('tanggal_terima')->nullable();
            $t->date('tanggal_kembali')->nullable();
            $t->string('tempat_simpan')->nullable();
            $t->string('alamat_jaminan')->nullable();
            $t->timestamps();
        });
        Schema::create('penyaluran', function (Blueprint $t) {
            $t->id();
            $this->mitra($t)->unique();
            $t->date('tanggal')->index();
            $t->string('rekening_sumber', 20)->nullable();
            $t->string('atas_nama', 100)->nullable();
            $t->string('no_referensi', 60)->nullable();
            $t->string('file_bukti')->nullable();
            $t->string('keterangan')->nullable();
            $t->integer('id_transaksi')->nullable()->unique();
            $t->foreignId('dicatat_oleh')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('penagihan', function (Blueprint $t) {
            $t->id();
            $this->mitra($t);
            $t->date('tanggal')->index();
            $t->string('cara', 20)->index();
            $t->string('nomor_surat', 40)->nullable()->unique();
            $t->unsignedTinyInteger('surat_ke')->nullable();
            $t->decimal('tunggakan', 18, 2)->default(0);
            $t->unsignedInteger('telat')->default(0);
            $t->string('kolektibilitas', 20)->nullable();
            $t->string('hasil')->nullable();
            $t->date('janji_bayar')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('bukti_penagihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_penagihan')->constrained('penagihan')->cascadeOnDelete();
            $t->string('nama_file');
            $t->string('path');
            $t->string('mime', 100);
            $t->unsignedInteger('ukuran');
            $t->foreignId('diunggah_oleh')->nullable()->constrained('users');
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('konfirmasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_user')->constrained('users');
            $t->unsignedSmallInteger('angsuran_ke')->nullable();
            $t->date('tanggal_bayar');
            $t->decimal('jumlah', 18, 2);
            $t->string('nama_pengirim', 100)->nullable();
            $t->string('bank_pengirim', 30)->nullable();
            $t->string('catatan')->nullable();
            $t->string('file_bukti');
            $t->string('status', 20)->default('Menunggu')->index();
            $t->string('alasan_tolak')->nullable();
            $t->integer('id_transaksi')->nullable()->unique();
            $t->uuid('token')->unique();
            $t->foreignId('diverifikasi_oleh')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('kritik_saran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_user')->constrained('users');
            $t->text('isi');
            $t->string('status', 20)->default('Baru')->index();
            $t->text('tanggapan')->nullable();
            $t->foreignId('ditanggapi_oleh')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->foreign('id_mitra')->references('id')->on('mitra'));
        Schema::table('mitra', fn (Blueprint $t) => $t->foreign('id_proposal')->references('id')->on('proposal_mitra')->nullOnDelete());
    }

    /** Penghubung ke mitra.id. */
    private function mitra(Blueprint $t): \Illuminate\Database\Schema\ColumnDefinition
    {
        $kolom = $t->integer('id_mitra');
        $t->foreign('id_mitra')->references('id')->on('mitra');

        return $kolom;
    }

    public function down(): void
    {
        // Sengaja kosong: lihat migration sebelumnya.
    }
};
