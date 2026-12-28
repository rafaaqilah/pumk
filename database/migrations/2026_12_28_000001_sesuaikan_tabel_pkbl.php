<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu database (PKBL): tabel opex diganti nama menjadi jurnal, dan kolom yang belum ada ditambahkan ke
 * tabel mitra, akun, dan jurnal. Tidak ada tabel, kolom, atau isi lama yang dihapus maupun diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('opex') && ! Schema::hasTable('jurnal')) {
            Schema::rename('opex', 'jurnal');
        }
        $this->tabelDasar();

        Schema::table('mitra', function (Blueprint $t) {
            $t->date('mulai_usaha')->nullable();
            $t->unsignedBigInteger('id_proposal')->nullable()->index();
            $t->date('tanggal_realisasi')->nullable();
            $t->text('catatan')->nullable();
        });
        Schema::table('akun', function (Blueprint $t) {
            $t->string('golongan', 40)->nullable();
            $t->char('posisi', 1)->nullable();
            $t->boolean('kas')->default(false);
            $t->boolean('aktif')->default(true);
        });
        Schema::table('jurnal', function (Blueprint $t) {
            $t->integer('id_transaksi')->nullable()->index();
            $t->string('jenis', 20)->nullable();
            $nokontrak = $t->string('nokontrak', 30)->nullable()->index();
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $nokontrak->charset('utf8')->collation('utf8_unicode_ci'); // sama dengan mitra.nokontrak
            }
            $t->boolean('otomatis')->default(false);
            $t->string('referensi', 80)->nullable()->unique();
            $t->boolean('dikecualikan')->default(false);
            $t->index(['jenis', 'tanggal']);
        });
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            // Indeks supaya pencarian cepat (kolomnya bertipe text, jadi dipakai awalannya)
            Schema::getConnection()->statement('CREATE INDEX mitra_nokontrak_index ON mitra (nokontrak(20))');
            Schema::getConnection()->statement('CREATE INDEX jurnal_nobukti_index ON jurnal (nobukti(40))');
            Schema::getConnection()->statement('CREATE INDEX angsuranpinjaman_id_peminjam_index ON angsuranpinjaman (id_peminjam, tgl)');
        }
    }

    public function down(): void
    {
        // Sengaja kosong: struktur dan data perusahaan tidak boleh dibongkar otomatis.
    }

    /** Hanya untuk database kosong (pengujian): tabel PKBL yang dipakai sistem dibuat dengan kolom yang sama. */
    private function tabelDasar(): void
    {
        $buat = function (string $tabel, string $kunci, array $kolom) {
            if (Schema::hasTable($tabel)) {
                return;
            }
            Schema::create($tabel, function (Blueprint $t) use ($kunci, $kolom) {
                $t->integer($kunci, true);
                foreach ($kolom as $jenis => $nama) {
                    foreach (explode(' ', $nama) as $n) {
                        match ($jenis) {
                            'int' => $t->integer($n), 'tgl' => $t->date($n), 'waktu' => $t->dateTime($n), 'uang' => $t->decimal($n, 20, 2), default => $t->text($n),
                        };
                    }
                }
            });
        };
        $buat('mitra', 'id', [
            'teks' => 'nokontrak nama_peminjam lokasiUsaha sektorUsaha kolektibilitas provinsi updated alamat_rumah alamat_usaha hp ktp barulanjutan korek jaminan noRekBank bankAccount username password googlemaps VA namaPerusahaan hasil tdkbermasalah pelaksanaanProgram sumberDana kondisiPinjaman jenisPembayaran subSektor prodJasa tambahanDana skalaUsaha',
            'tgl' => 'startcicil tglcicilanterakhir tglUpdate tglproposal tglkontrak tglSurvey tgljatuhtempo tglmonitor tglpenagihan tgl_rekondisi',
            'int' => 'pinjpokok pinjjasa pinjjumlah angpokok angjasa angjumlah saldopokok saldojasa saldojumlah jasa pinjaman lama_pinjam cicilanperbln nilaiAset nilaiOmset jumlahSDM kelebihanAngsuran rekondisi selisihHari',
        ]);
        $buat('jurnal', 'id_opex', ['teks' => 'id_akun deskripsi keterangan updated nobukti', 'tgl' => 'tanggal', 'uang' => 'pemasukan pengeluaran tot_pemasukan tot_pengeluaran', 'waktu' => 'tglUpdate', 'int' => 'tampil']);
        $buat('akun', 'id', ['teks' => 'korek deskripsiAkun']);
        $buat('angsuranpinjaman', 'id', ['tgl' => 'tgl tglUpdate', 'teks' => 'ket kolektibilitaskartu updated nobukti', 'int' => 'pokok jasa jumlah saldo id_peminjam korek']);
        $buat('kodebank', 'id', ['teks' => 'bank bankAccount']);
    }
};
