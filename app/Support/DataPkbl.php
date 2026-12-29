<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membaca tabel asli database pkbl untuk DITAMPILKAN saja (tidak pernah mengubah isinya):
 * data tambahan Mitra Binaan dan arsip laporan 2022 s.d. Juni 2024.
 */
class DataPkbl
{
    public const BULAN = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'ags', 'sep', 'okt', 'nop', 'des'];

    /** Data pkbl diambil per awal Juli 2024; kolom setelah bulan ini hanya cadangan, bukan data. */
    private const AKHIR = 202406;

    /** Selisih pembulatan data lama yang masih dianggap seimbang (Rp10, dalam sen). */
    private const PEMBULATAN = 1000;

    public static function ada(string $tabel): bool
    {
        static $hasil = [];

        return $hasil[$tabel] ??= Schema::hasTable($tabel);
    }

    /* =========================================================
     |  DATA TAMBAHAN MITRA BINAAN
     * ========================================================= */

    /**
     * Data mitra yang tidak punya tempat di tabel sistem. Hanya isian yang terisi yang dikembalikan.
     *
     * @return array{jenis:?string, isi:array<int, array{0:string, 1:string}>, triwulan:\Illuminate\Support\Collection}
     */
    public static function mitra(\App\Models\Mitra $mitra): array
    {
        $m = DB::table('mitra')->where('id', $mitra->id)->first();
        $nama = fn (string $tabel, string $kolom, mixed $id) => is_numeric($id) && self::ada($tabel)
            ? (DB::table($tabel)->where('id', (int) $id)->value($kolom) ?? '')
            : ((string) $id === '0' ? '' : trim((string) $id));
        $tanggal = fn (?string $t) => $t && $t >= '1980-01-01' ? Fungsi::tanggal($t) : '';
        $uang = fn (mixed $n) => (int) $n > 0 ? Fungsi::rupiah((int) $n * 100) : '';

        // Kolom googlemaps pada data lama berisi jenis produk/usaha; sebagian terisi kategori kolektibilitas (diabaikan)
        $produk = trim((string) $m->googlemaps);
        if (in_array(strtolower($produk), ['lancar', 'kurang lancar', 'diragukan', 'macet', 'lunas'], true)) {
            $produk = '';
        }
        $rekondisi = (int) $m->rekondisi === 1 ? trim('Ya '.($tanggal($m->tgl_rekondisi) ? '('.$tanggal($m->tgl_rekondisi).')' : '')) : '';

        $isi = [
            ['Produk / jenis usaha', $produk],
            ['Produk / jasa (nama usaha di PKBL)', in_array(trim((string) $m->prodJasa), ['0', '-'], true) ? '' : trim((string) $m->prodJasa)],
            ['Skala usaha', ucfirst($nama('skalausaha', 'skala', $m->skalaUsaha))],
            ['Nilai aset', $uang($m->nilaiAset)],
            ['Omzet', $uang($m->nilaiOmset)],
            ['Jumlah tenaga kerja (SDM)', (int) $m->jumlahSDM > 0 ? $m->jumlahSDM.' orang' : ''],
            ['Pelaksanaan program', ucfirst($nama('pelaksanaanprogram', 'program', $m->pelaksanaanProgram))],
            ['Kondisi pinjaman', $nama('kondisipinjaman', 'sikon', $m->kondisiPinjaman)],
            ['Cara pembayaran', ucfirst($nama('jenispembayaran', 'cara', $m->jenisPembayaran))],
            ['Tambahan dana', $nama('yatidak', 'status', $m->tambahanDana)],
            ['Rekondisi pinjaman', $rekondisi],
            ['Hasil evaluasi', strtoupper(trim((string) $m->hasil))],
            ['Tanggal proposal', $tanggal($m->tglproposal)],
            ['Tanggal survei', $tanggal($m->tglSurvey)],
            ['Tanggal monitoring', $tanggal($m->tglmonitor)],
            ['Tanggal penagihan', $tanggal($m->tglpenagihan)],
        ];

        return [
            'jenis' => trim((string) $m->barulanjutan) !== '' ? ucfirst(strtolower(trim($m->barulanjutan))) : null,
            'isi' => array_values(array_filter($isi, fn ($b) => $b[1] !== '')),
            'triwulan' => self::ada('updatetriwulanmitra')
                ? DB::table('updatetriwulanmitra')->where('nokontrak', $m->nokontrak)->orderBy('tgl')->get()
                : collect(),
        ];
    }

    /* =========================================================
     |  ARSIP LAPORAN
     * ========================================================= */

    /** Nama tabel laporan untuk satu tahun; null bila tidak ada. */
    private static function tabel(string $awalan, int $tahun): ?string
    {
        $yy = substr((string) $tahun, -2);
        foreach ([$awalan.$yy, $awalan.'kan'.$yy] as $nama) { // danayangdisalurkankan24
            if (self::ada($nama)) {
                return $nama;
            }
        }

        return null;
    }

    /** @return \Illuminate\Support\Collection<int, object> baris tabel laporan, kunci = id */
    private static function baris(string $awalan, int $tahun): \Illuminate\Support\Collection
    {
        $tabel = self::tabel($awalan, $tahun);

        return $tabel ? DB::table($tabel)->orderBy('id')->get()->keyBy('id') : collect();
    }

    private static function sen(?object $baris, string $kolom): int
    {
        return $baris && isset($baris->{$kolom}) ? Fungsi::sen((string) $baris->{$kolom}) : 0;
    }

    private static function sampai(int $tahun, int $bulan): bool
    {
        return $tahun * 100 + $bulan <= self::AKHIR;
    }

    /** Bulan yang benar-benar berisi data untuk satu jenis laporan. @return array<int, array<int, int>> tahun => [bulan] */
    public static function periodeTersedia(string $jenis): array
    {
        $hasil = [];
        foreach ([2022, 2023, 2024] as $tahun) {
            $yy = substr((string) $tahun, -2);
            $baris = match ($jenis) {
                'posisi' => self::baris('neraca', $tahun)->only([14]),
                'aktivitas' => self::baris('perubahanasetnetotidakterikat', $tahun)->only([30]),
                'arus-kas' => self::baris('aktivitasoperasikasditerima', $tahun)->filter(fn ($b) => str_contains($b->keterangan, 'AKHIR TAHUN')),
                'kinerja' => self::baris('tingkatpengembalianhasil', $tahun)->only([5]),
                'calk' => self::baris('catatanataslapkeu', $tahun)->only([1, 3]),
                'neraca-saldo' => self::baris('neracasaldo', $tahun),
                default => collect(),
            };
            foreach (self::BULAN as $i => $b) {
                if (! self::sampai($tahun, $i + 1)) {
                    continue;
                }
                $kolom = ($jenis === 'neraca-saldo' ? 'saldo' : '').$b.$yy;
                $isi = $jenis === 'piutang'
                    ? collect(['piutangbermasalah', 'piutangtdkbermasalah'])->contains(fn ($t) => self::ada($t.$b.$yy) && DB::table($t.$b.$yy)->exists())
                    : $baris->contains(fn ($r) => self::sen($r, $kolom) !== 0);
                if ($isi) {
                    $hasil[$tahun][] = $i + 1;
                }
            }
        }

        return $hasil;
    }

    /** Buang nomor/tanda di depan nama baris data lama ("1. Kas" / "- Mandiri"). */
    private static function rapikan(string $nama): string
    {
        return trim(preg_replace(['/\s+/', '/^(\d+\.|-)\s*/'], [' ', ''], trim($nama)));
    }

    /** @return array{0:string, 1:string, 2:string} kolom bulan ini, s.d. bulan ini, dan 31 Des tahun lalu */
    private static function kolom(int $tahun, int $bulan): array
    {
        $yy = substr((string) $tahun, -2);
        $lalu = substr((string) ($tahun - 1), -2);

        return [self::BULAN[$bulan - 1].$yy, 'sd'.self::BULAN[$bulan - 1].$yy, 'des'.$lalu];
    }

    /** Baris laporan lama per kunci susunan LaporanSistem: kunci => id baris (beberapa id dijumlahkan). */
    private static function nilai(\Illuminate\Support\Collection $data, array $peta, array $kolom): \Closure
    {
        return fn (string $kunci) => array_map(fn ($k) => array_sum(array_map(fn ($id) => self::sen($data->get($id), $k), (array) ($peta[$kunci] ?? []))), $kolom);
    }

    public static function posisi(int $tahun, int $bulan): array
    {
        [$kini, , $lalu] = self::kolom($tahun, $bulan);
        $n = self::nilai(self::baris('neraca', $tahun), [
            'kas' => 1, 'bank' => 2, 'piutang' => 3, 'alokasi' => 4, 'inventaris' => 7, 'penyusutan' => 8, 'bermasalah' => 11, 'alokasi_bermasalah' => 12, 'bri' => 26,
            'kelebihan' => 17, 'belum' => 18, 'panjang' => 19, 'terikat' => 22, 'tidak_terikat' => 23,
            'j_lancar' => 5, 'j_tetap' => 9, 'j_lain' => [13, 27], 'j_aset' => 14, 'j_liabilitas' => 20, 'j_neto' => 24, 'j_pasiva' => 25,
        ], [$kini, $lalu]);

        return LaporanSistem::susunPosisi($n, [], ['lancar' => $n('j_lancar'), 'tetap' => $n('j_tetap'), 'lain' => $n('j_lain'), 'aset' => $n('j_aset'),
            'liabilitas' => $n('j_liabilitas'), 'neto' => $n('j_neto'), 'pasiva' => $n('j_pasiva')]);
    }

    public static function aktivitas(int $tahun, int $bulan): array
    {
        [$kini, $sd, $lalu] = self::kolom($tahun, $bulan);
        $n = self::nilai(self::baris('perubahanasetnetotidakterikat', $tahun), [
            'jasa' => 1, 'bunga' => 2, 'lain' => [3, 4], 'peduli' => 6, 'pemenuhan' => 7, 'waktu' => 8,
            'kemitraan' => 12, 'lingkungan' => 13, 'umum' => 14, 'penyusutan' => 15, 'pemeliharaan' => 16, 'penyisihan' => 17, 'beban_lain' => 18,
            'terbebaskan' => 22, 'penyisihan_peduli' => 23, 'sumbangan' => 26, 'awal' => 29, 'akhir' => 30,
            'j_pendapatan' => 5, 'j_alokasi' => 9, 'j_semua' => 10, 'j_beban' => 19, 'j_tidak_terikat' => 20, 'j_temporer' => 24, 'j_permanen' => 27, 'j_kenaikan' => 28,
        ], [$kini, $sd, 'sd'.$lalu]);

        return LaporanSistem::susunAktivitas($n, ['beban' => array_filter($n('beban_lain')) ? [['Beban dan Pengeluaran lainnya', $n('beban_lain')]] : []], [
            'pendapatan' => $n('j_pendapatan'), 'alokasi' => $n('j_alokasi'), 'jumlah_pendapatan' => $n('j_semua'), 'beban' => $n('j_beban'), 'tidak_terikat' => $n('j_tidak_terikat'),
            'temporer' => $n('j_temporer'), 'permanen' => $n('j_permanen'), 'kenaikan' => $n('j_kenaikan'),
        ]);
    }

    public static function arusKas(int $tahun, int $bulan): array
    {
        $data = self::baris('aktivitasoperasikasditerima', $tahun);
        [$kini, $sd, $lalu] = self::kolom($tahun, $bulan);
        // Nomor baris tabel 2022 dan 2023 berbeda, jadi dicari dari keterangannya
        $cari = fn (string $teks) => $data->filter(fn ($b) => str_contains(mb_strtolower($b->keterangan), mb_strtolower($teks)))->keys()->all();
        $n = self::nilai($data, [
            'pengembalian' => $cari('Pengembalian Pinjaman'), 'belum' => $cari('Belum Teridentifikasi'), 'jasa' => $cari('Jasa Administrasi'), 'giro' => $cari('Jasa Giro'), 'lain' => $cari('Pendapatan lain-lain'),
            'penyaluran' => $cari('Penyaluran Pinjaman'), 'kemitraan' => $cari('Dana Pembinaan'), 'lingkungan' => $cari('Bina Lingkungan'), 'pembinaan' => $cari('Beban Pembinaan'), 'upah' => $cari('Upah Tenaga'),
            'umum' => $cari('Administrasi dan Umum'), 'pemeliharaan' => $cari('Pemeliharaan'), 'bri' => $cari('Kerjasama BRI'), 'kelebihan' => $cari('Kelebihan Angsuran'), 'aktiva' => $cari('Pembelian Aktiva'),
            'awal' => $cari('PADA AWAL TAHUN'), 'akhir' => $cari('PADA AKHIR TAHUN'), 'j_operasi' => $cari('UNTUK AKTIVITAS OPERASI'), 'j_investasi' => $cari('UNTUK AKTIVITAS INVESTASI'), 'j_kenaikan' => $cari('KENAIKAN'),
        ], [$kini, $sd, 'sd'.$lalu]);

        return LaporanSistem::susunArusKas($n, ['keluar' => array_filter($n('kelebihan')) ? [['Pembayaran Kelebihan Angsuran', $n('kelebihan')]] : []],
            ['operasi' => $n('j_operasi'), 'investasi' => $n('j_investasi'), 'kenaikan' => $n('j_kenaikan')]);
    }

    public static function calk(int $tahun, int $bulan): array
    {
        [$kini, , $lalu] = self::kolom($tahun, $bulan);

        return self::baris('catatanataslapkeu', $tahun)->map(function ($b) use ($kini, $lalu) {
            $nama = self::rapikan($b->keterangan);

            return ['gaya' => $nama === mb_strtoupper($nama) ? 'jumlah' : null, 'nama' => $nama,
                'nilai' => [self::sen($b, $kini), self::sen($b, $lalu)], 'no' => null];
        })->values()->all();
    }

    /** Baris induk tabel neracasaldo dan rentang id rincian akunnya. Liabilitas dan aset neto mulai dari id 53. */
    private const INDUK_NS = [1 => [3, 52], 2 => [3, 52], 3 => [4, 7], 8 => [9, 9], 10 => [12, 28], 11 => [12, 19], 20 => [21, 28], 29 => [30, 37], 38 => [39, 46], 47 => [48, 48],
        49 => [50, 50], 51 => [52, 52], 53 => [56, 80], 54 => [56, 57], 55 => [56, 57], 58 => [59, 80], 60 => [61, 67], 68 => [69, 69], 70 => [71, 78], 79 => [80, 80]];

    /**
     * Susunan sama dengan LaporanSistem::neracaSaldo(): saldo akhir tahun lalu, mutasi sejak Januari, dan saldo bulan ini.
     * Kolom debet dan kredit di tabel PKBL sudah kumulatif sejak Januari, jadi tidak dijumlahkan lagi.
     * Bila baris total PKBL tidak seimbang, totalnya dihitung dari rincian akun PKBL sendiri; dipakai hanya bila hasilnya seimbang.
     */
    public static function neracaSaldo(int $tahun, int $bulan): array
    {
        $yy = substr((string) $tahun, -2);
        $b = self::BULAN[$bulan - 1].$yy;
        $lalu = 'des'.substr((string) ($tahun - 1), -2);
        $data = self::baris('neracasaldo', $tahun);
        $asli = $data->map(fn ($r) => [self::sen($r, $lalu), self::sen($r, 'debet'.$b), self::sen($r, 'kredit'.$b), self::sen($r, 'saldo'.$b)])->all();

        // Penyaluran Kerjasama BRI tidak punya baris di tabel neracasaldo, tetapi tercatat di tabel neraca PKBL
        $barisBri = self::baris('neraca', $tahun)->first(fn ($r) => str_contains((string) $r->nama_akun, 'Penyaluran Kerjasama BRI'));
        $saldoBri = $barisBri ? self::sen($barisBri, $b) : 0;
        $bri = [0, max($saldoBri, 0), max(-$saldoBri, 0), $saldoBri];

        $hitung = $asli;
        foreach (self::INDUK_NS as $id => [$dari, $sampai]) {
            $hitung[$id] = [0, 0, 0, 0];
            foreach ($data as $i => $r) {
                if ($i >= $dari && $i <= $sampai && (int) $r->id_akun !== 0) {
                    $hitung[$id] = array_map(fn ($x, $y) => $x + $y, $hitung[$id], $asli[$i]);
                }
            }
            $hitung[$id][0] = $asli[$id][0] ?? 0; // saldo akhir tahun lalu: total PKBL sudah seimbang
            if ($id <= 2) {
                $hitung[$id] = array_map(fn ($x, $y) => $x + $y, $hitung[$id], $bri);
            }
        }
        $beda = fn (array $n) => [($n[1][3] ?? 0) - ($n[53][3] ?? 0), ($n[1][1] ?? 0) + ($n[53][1] ?? 0) - ($n[1][2] ?? 0) - ($n[53][2] ?? 0)];
        $seimbang = fn (array $n) => max(array_map('abs', $beda($n))) <= self::PEMBULATAN;
        $dihitung = ! $seimbang($asli) && $seimbang($hitung);
        $nilai = $dihitung ? $hitung : $asli;

        $baris = [];
        foreach ($data as $id => $r) {
            $induk = (int) $r->id_akun === 0;
            if ($id === 47 && $dihitung && $saldoBri) {
                $baris[] = ['induk' => true, 'korek' => '', 'nama' => 'Penyaluran Kerjasama BRI', 'nilai' => $bri];
                $baris[] = ['induk' => false, 'korek' => '103080000', 'nama' => 'Penyaluran Kerjasama BRI', 'nilai' => $bri];
            }
            $baris[] = ['induk' => $induk, 'korek' => $induk ? '' : (string) $r->id_akun, 'nama' => self::rapikan($r->nama_akun), 'nilai' => $nilai[$id]];
        }

        return ['baris' => $baris, 'tahun' => $tahun - 1, 'selisih' => $beda($nilai)[0], 'seimbang' => $seimbang($nilai),
            'debet' => ($nilai[1][1] ?? 0) + ($nilai[53][1] ?? 0), 'kredit' => ($nilai[1][2] ?? 0) + ($nilai[53][2] ?? 0)];
    }

    /** Susunan data sama dengan Fungsi::laporanKinerja() supaya memakai template Kinerja yang sama. */
    public static function kinerja(int $tahun, int $bulan): array
    {
        $kolom = self::kolom($tahun, $bulan)[0];
        $kembali = self::baris('tingkatpengembalianhasil', $tahun);
        $tersedia = self::baris('danatersedia', $tahun);
        $salur = self::baris('danayangdisalurkan', $tahun);
        $bobot = [1 => 100, 2 => 75, 3 => 25, 4 => 0];
        $rinci = fn ($data, array $id) => array_map(fn ($i) => [self::rapikan($data->get($i)?->sektor ?? ''), self::sen($data->get($i), $kolom)], $id);

        return [
            'arsip' => true,
            'kolektibilitas' => array_map(fn ($id) => ['nama' => self::rapikan($kembali->get($id)?->sektor ?? ''), 'saldo' => self::sen($kembali->get($id), $kolom),
                'bobot' => $bobot[$id], 'timbang' => self::sen($kembali->get($id), 'timbang'.$kolom)], [1, 2, 3, 4]),
            'total_saldo' => self::sen($kembali->get(5), $kolom),
            'total_timbang' => self::sen($kembali->get(5), 'timbang'.$kolom),
            'persen_kolektibilitas' => self::sen($kembali->get(6), $kolom) / 100,
            'skor_kolektibilitas' => intdiv(self::sen($kembali->get(7), $kolom), 100),
            'tersedia' => $rinci($tersedia, [1, 2, 3, 4, 5]),
            'jumlah_tersedia' => self::sen($tersedia->get(6), $kolom),
            'disalurkan' => $rinci($salur, [1, 2]),
            'jumlah_disalurkan' => self::sen($salur->get(3), $kolom),
            'persen_efektivitas' => self::sen($tersedia->get(7), $kolom) / 100,
            'skor_efektivitas' => intdiv(self::sen($tersedia->get(8), $kolom), 100),
        ];
    }

    /** Sisa pinjaman per mitra pada satu bulan (tabel piutang bermasalah dan tidak bermasalah). */
    public static function piutang(int $tahun, int $bulan): \Illuminate\Support\Collection
    {
        $akhiran = self::BULAN[$bulan - 1].substr((string) $tahun, -2);
        $mitra = \App\Models\Mitra::query()->get(['id', 'nokontrak', 'nama_peminjam', 'lokasiUsaha', 'sektorUsaha'])->keyBy('no_kontrak');
        $hasil = collect();
        foreach (['Tidak Bermasalah' => 'piutangtdkbermasalah', 'Bermasalah' => 'piutangbermasalah'] as $kelompok => $tabel) {
            if (! self::ada($tabel.$akhiran)) {
                continue;
            }
            foreach (DB::table($tabel.$akhiran)->orderBy('id')->get() as $b) {
                $no = str_replace('/', '-', trim($b->nokontrak));
                $m = $mitra->get($no);
                $hasil->push(['kelompok' => $kelompok, 'no' => $no, 'nama' => $m?->nama_peminjam ?? '–', 'kabupaten' => $m?->kabupaten ?? '–',
                    'sektor' => $m?->sektor ?? '–', 'status' => ucwords(strtolower(trim($b->status))), 'sisa' => Fungsi::sen((string) $b->sisapinjaman),
                    'ada' => $m !== null, 'sisih' => isset($b->alokasisisih) ? Fungsi::sen((string) $b->alokasisisih) : null]);
            }
        }

        // Satu mitra cukup muncul sekali
        return $hasil->unique('no')->values();
    }

    /**
     * Penyisihan piutang 2024 di jurnal PKBL tidak sama dengan yang tercatat di tabel neraca24 (penyisihan Desember 2023 dijurnal dua kali,
     * lalu Januari 2024 dijurnal sebesar saldo penuh). Angkanya tidak diubah; hanya diberi catatan sampai ada penyisihan baru.
     */
    public static function catatanPenyisihan(string $sampai): ?string
    {
        if ($sampai < '2024-01-31' || DB::table('jurnal')->where('jenis', 'Penyisihan')->where('dikecualikan', 0)->whereBetween('tanggal', ['2024-07-01', $sampai])->exists()) {
            return null;
        }
        $baris = self::baris('neraca', 2024)->get(4);
        $pkbl = null;
        foreach (self::BULAN as $i => $b) {
            if (self::sampai(2024, $i + 1) && sprintf('2024-%02d-01', $i + 1) <= $sampai && ($n = self::sen($baris, $b.'24')) !== 0) {
                $pkbl = [$n, Carbon::create(2024, $i + 1, 1)];
            }
        }
        $jurnal = -(Fungsi::saldoSemuaAkun($sampai)[config('tjsl.akun.penyisihan_piutang')] ?? 0);
        if (! $pkbl || $pkbl[0] === $jurnal) {
            return null;
        }

        return 'Perlu dicek akuntansi: Alokasi Penyisihan Piutang Mitra Binaan di jurnal PKBL '.Fungsi::rupiah($jurnal).', sedangkan di tabel neraca PKBL per '
            .Fungsi::tanggal($pkbl[1], 'F Y').' '.Fungsi::rupiah($pkbl[0]).'. Laporan ini memakai angka jurnal. Koreksinya lewat input Jurnal Umum, jenis Penyisihan.';
    }

    /** Saldo per kategori kolektibilitas (sen) pada akhir satu bulan menurut PKBL; null bila bulannya tidak ada. @return array<string, int>|null */
    public static function umurPiutang(string $tanggal): ?array
    {
        $t = Carbon::parse($tanggal);
        if ($t->toDateString() !== $t->copy()->endOfMonth()->toDateString() || ! self::sampai($t->year, $t->month)) {
            return null;
        }
        $baris = collect(self::aging($t->year))->firstWhere('nama', Fungsi::tanggal($t, 'F Y'));

        return $baris ? ['Lancar' => $baris['nilai'][0], 'Kurang Lancar' => $baris['nilai'][1], 'Diragukan' => $baris['nilai'][2], 'Macet' => $baris['nilai'][3]] : null;
    }

    /** Umur piutang (aging) per bulan. Bulan yang tercatat di lebih dari satu tabel hanya diambil sekali. */
    public static function aging(int $tahun): array
    {
        $hasil = [];
        foreach (['transposeagingrate21', 'transposeagingrate23', 'transposeagingrate24'] as $tabel) {
            if (! self::ada($tabel)) {
                continue;
            }
            foreach (DB::table($tabel)->whereYear('bulan', $tahun)->orderBy('bulan')->get() as $b) {
                $t = Carbon::parse($b->bulan);
                if (! self::sampai($t->year, $t->month) || Fungsi::sen((string) $b->jumlah) === 0 || isset($hasil[$t->month])) {
                    continue;
                }
                $hasil[$t->month] = ['gaya' => null, 'nama' => Fungsi::tanggal($t, 'F Y'), 'no' => null,
                    'nilai' => array_map(fn ($k) => Fungsi::sen((string) $b->{$k}), ['lancar', 'kuranglancar', 'diragukan', 'macet', 'jumlah'])];
            }
        }
        ksort($hasil);

        return array_values($hasil);
    }

    /** Rekap proposal per lokasi (data lama tidak mencatat tahunnya). */
    public static function rekapProposal(): array
    {
        if (! self::ada('proposal') || ! Schema::hasColumn('proposal', 'lokasi')) {
            return [];
        }
        $jumlah = fn ($b, $awalan) => array_sum(array_map(fn ($k) => (int) $b->{$awalan.$k}, self::BULAN));

        return DB::table('proposal')->orderBy('id')->get()
            ->map(fn ($b) => ['gaya' => null, 'no' => null, 'nama' => ucwords(str_replace(['kodya', 'kab '], ['kota', 'kab. '], trim($b->lokasi))),
                'nilai' => array_map(fn ($a) => $jumlah($b, $a) * 100, ['baru', 'lanjutan', 'survey', 'monitor', 'penagihan'])])
            ->filter(fn ($b) => array_sum($b['nilai']) > 0)->values()->all();
    }

    /**
     * Rekap proposal per lokasi: jumlah lama (tabel proposal PKBL) disambung dengan data aplikasi
     * (proposal_mitra, survei, penagihan) lewat nama lokasi. Tabel proposal hanya dibaca.
     *
     * @return array<int, array{lokasi: string, baru: int, lanjutan: int, survei: int, monitoring: int, penagihan: int, lama: int}>
     */
    public static function rekapProposalGabungan(): array
    {
        $rekap = [];
        $tambah = function (string $lokasi, string $kolom, int $jumlah) use (&$rekap) {
            // PKBL menulis "kodya sumedang", padahal Sumedang adalah kabupaten.
            $lokasi = $lokasi === 'Kota Sumedang' ? 'Kab. Sumedang' : $lokasi;
            $rekap[$lokasi] ??= ['lokasi' => $lokasi, 'baru' => 0, 'lanjutan' => 0, 'survei' => 0, 'monitoring' => 0, 'penagihan' => 0, 'lama' => 0];
            $rekap[$lokasi][$kolom] += $jumlah;
        };

        foreach (self::rekapProposal() as $b) {
            [$baru, $lanjutan, $survei, $monitoring, $penagihan] = array_map(fn ($n) => intdiv($n, 100), $b['nilai']);
            foreach (compact('baru', 'lanjutan', 'survei', 'monitoring', 'penagihan') as $kolom => $n) {
                $tambah($b['nama'], $kolom, $n);
            }
            $tambah($b['nama'], 'lama', $baru + $lanjutan);
        }
        foreach (DB::table('proposal_mitra')->selectRaw('kabupaten, jenis, count(*) as n')->groupBy('kabupaten', 'jenis')->get() as $b) {
            $tambah($b->kabupaten, $b->jenis === 'Lanjutan' ? 'lanjutan' : 'baru', (int) $b->n);
        }
        foreach (DB::table('survei')->join('proposal_mitra', 'proposal_mitra.id', '=', 'survei.id_proposal')
            ->selectRaw('proposal_mitra.kabupaten, count(*) as n')->groupBy('proposal_mitra.kabupaten')->get() as $b) {
            $tambah($b->kabupaten, 'survei', (int) $b->n);
        }
        foreach (DB::table('penagihan')->join('mitra', 'mitra.id', '=', 'penagihan.id_mitra')
            ->selectRaw('mitra.lokasiUsaha as lokasi, count(*) as n')->groupBy('mitra.lokasiUsaha')->get() as $b) {
            $tambah(Wilayah::kabupaten($b->lokasi) ?: 'Tidak diisi', 'penagihan', (int) $b->n);
        }
        ksort($rekap);

        return array_values($rekap);
    }

    /**
     * Dana yang disalurkan menurut jurnal PKBL dalam satu tahun: satu baris per akun piutang (per sektor).
     * PKBL mencatatnya per bulan dan sektor, bukan per mitra, jadi tidak dipasangkan ke kontrak mana pun.
     * "bri" = disalurkan lewat kerja sama BRI (akun 103080000), yang tidak punya kontrak di tabel mitra.
     *
     * @return \Illuminate\Support\Collection<int, array{tanggal: string, bukti: string, keterangan: string, sektor: string, rekening: string, jumlah: int, bri: bool}>
     */
    public static function penyaluranJurnal(int $tahun): \Illuminate\Support\Collection
    {
        $akun = \App\Models\Akun::query()->get()->keyBy('korek');

        return DB::table('jurnal')->where('dikecualikan', 0)->whereNull('nokontrak')->whereYear('tanggal', $tahun)
            ->where(fn ($q) => $q->where('jenis', 'Penyaluran')->orWhereIn('id_transaksi', fn ($s) => $s->select('id_transaksi')->from('jurnal')
                ->where('id_akun', '103080000')->where('pemasukan', '>', 0)->where('dikecualikan', 0)))
            ->orderBy('id_opex')->get()->groupBy('id_transaksi')->flatMap(function ($baris) use ($akun) {
                $kas = $baris->filter(fn ($b) => str_starts_with(trim($b->id_akun), '10101'));
                $rekening = $kas->map(fn ($b) => $akun->get(trim($b->id_akun))?->nama ?? trim($b->id_akun))->unique()->join(', ');

                // 1010601xx = piutang pinjaman per sektor; pengembalian kelebihan cicilan (1010602xx) bukan penyaluran
                return $baris->filter(fn ($b) => str_starts_with(trim($b->id_akun), '1010601') || trim($b->id_akun) === '103080000')->map(fn ($b) => [
                    'tanggal' => $b->tanggal, 'bukti' => trim($b->nobukti), 'keterangan' => trim($b->keterangan),
                    'bri' => trim($b->id_akun) === '103080000',
                    'sektor' => trim($b->id_akun) === '103080000' ? 'Kerja sama BRI' : trim(str_replace('Sektor', '', (string) \Illuminate\Support\Str::afterLast($akun->get(trim($b->id_akun))?->nama_asli ?? trim($b->id_akun), '/'))),
                    'rekening' => $rekening, 'jumlah' => Fungsi::sen((string) $b->pemasukan) - Fungsi::sen((string) $b->pengeluaran),
                ]);
            })->sortBy([['tanggal', 'desc'], ['bukti', 'desc']])->values();
    }

    /** Rekap dana yang disalurkan per bulan (tabel danayangdisalurkan22 s.d. 24), angka s.d. bulan itu. @return array<int, int> bulan => sen */
    public static function danaDisalurkan(int $tahun): array
    {
        $baris = self::baris('danayangdisalurkan', $tahun)->get(3);
        $hasil = [];
        foreach (self::BULAN as $i => $b) {
            if (self::sampai($tahun, $i + 1)) {
                $hasil[$i + 1] = self::sen($baris, $b.substr((string) $tahun, -2));
            }
        }

        return array_filter($hasil) ? $hasil : [];
    }
}
