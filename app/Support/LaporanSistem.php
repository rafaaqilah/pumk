<?php

namespace App\Support;

use App\Models\Akun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan yang dihitung dari jurnal untuk bulan yang laporannya tidak ada di PKBL (mulai 2024).
 * Susunan barisnya mengikuti contoh laporan perusahaan dan dipakai juga oleh DataPkbl: ['gaya', 'nama', 'nilai' => [sen, ...], 'no'].
 * Akun yang tidak punya baris di template tetapi bersaldo ditampilkan sebagai baris tambahan, supaya jumlahnya tidak hilang.
 */
class LaporanSistem
{
    private const SEKTOR = ['Industri', 'Perdagangan', 'Pertanian', 'Perkebunan', 'Perikanan', 'Peternakan', 'Jasa', 'Lain-lain'];

    /** Saldo debet dikurangi kredit per kode akun asli (sen) untuk satu rentang. @return array<string, int> */
    private static function mutasi(?string $dari, string $sampai): array
    {
        return Fungsi::buku($dari, $sampai)->groupBy('id_akun')->selectRaw('id_akun, SUM(pemasukan) - SUM(pengeluaran) as n')->get()
            ->mapWithKeys(fn ($b) => [trim((string) $b->id_akun) => Fungsi::sen((string) $b->n)])->all();
    }

    /** Penjumlah akun menurut awalan kode untuk beberapa kolom; mencatat akun yang sudah punya baris. */
    private static function penjumlah(array $kolom, array &$dipakai): \Closure
    {
        return function (array|string $awalan, int $tanda = 1) use ($kolom, &$dipakai): array {
            $hasil = array_fill(0, count($kolom), 0);
            foreach ($kolom as $i => $saldo) {
                foreach ($saldo as $kode => $n) {
                    foreach ((array) $awalan as $a) {
                        if (str_starts_with((string) $kode, $a)) {
                            $hasil[$i] += $tanda * $n;
                            $dipakai[$kode] = true;
                            break;
                        }
                    }
                }
            }

            return $hasil;
        };
    }

    /** Baris tambahan untuk akun bersaldo yang belum punya baris. @return array<int, array{0:string, 1:array<int, int>}> */
    private static function sisa(array $kolom, array &$dipakai, array $golongan, int $tanda): array
    {
        $hasil = [];
        foreach (Akun::query()->whereIn('golongan', $golongan)->orderBy('korek')->get() as $a) {
            $kode = trim($a->korek);
            if (isset($dipakai[$kode])) {
                continue;
            }
            // Akun pinjaman dan angsuran per sektor digabung ke induknya, supaya yang saling menutup tidak tampil
            $induk = Akun::induk($kode);
            $hasil[$induk] ??= [Akun::untukLaporan()[$induk]?->nama ?? $a->nama, array_fill(0, count($kolom), 0)];
            foreach ($kolom as $i => $s) {
                $hasil[$induk][1][$i] += $tanda * ($s[$kode] ?? 0);
            }
            $dipakai[$kode] = true;
        }
        $hasil = array_values(array_filter($hasil, fn ($b) => array_filter($b[1])));

        return $hasil;
    }

    private static function jumlah(array ...$daftar): array
    {
        $hasil = [];
        foreach ($daftar as $n) {
            foreach ($n as $i => $v) {
                $hasil[$i] = ($hasil[$i] ?? 0) + $v;
            }
        }

        return $hasil;
    }

    private static function baris(?string $gaya, string $nama, array $nilai = [], ?int $no = null): array
    {
        return ['gaya' => $gaya, 'nama' => $nama, 'nilai' => $nilai, 'no' => $no];
    }

    /** Satu kelompok: subjudul, baris bernomor, lalu jumlahnya. @return array{0:array, 1:array<int, int>} */
    private static function kelompok(string $judul, array $isi, string $jumlah, array $nol, ?array $tercatat = null): array
    {
        $total = $tercatat ?? self::jumlah($nol, ...array_column($isi, 1));
        $hasil = [self::baris('subjudul', $judul)];
        foreach ($isi as $i => [$nama, $nilai]) {
            $hasil[] = self::baris(null, $nama, $nilai, $i + 1);
        }
        $hasil[] = self::baris('jumlah', $jumlah, $total);

        return [$hasil, $total];
    }

    /* =========================================================
     |  SUSUNAN LAPORAN (contoh laporan perusahaan)
     |  Dipakai bersama oleh hitungan sistem dan data lama PKBL. $n(kunci) = nilai satu baris.
     |  $jumlah = subtotal yang sudah tercatat di PKBL (kunci => nilai); bila tidak ada, dijumlahkan dari barisnya.
     |  $tambahan[kelompok] = akun bersaldo yang tidak punya baris di contoh, supaya jumlahnya tidak hilang.
     * ========================================================= */

    public static function susunPosisi(\Closure $n, array $tambahan = [], array $jumlah = []): array
    {
        $nol = [0, 0];
        $bagian = fn (string $kunci, string $judul, array $isi, string $teks) => self::kelompok($judul, [...array_map(fn ($b) => [$b[0], $n($b[1])], $isi), ...($tambahan[$kunci] ?? [])], $teks, $nol, $jumlah[$kunci] ?? null);

        [$lancar, $j1] = $bagian('lancar', 'Aset Lancar', [['Kas', 'kas'], ['Bank', 'bank'], ['Piutang Pinjaman Mitra Binaan', 'piutang'], ['Alokasi Penyisihan Piutang Pinjaman Mitra Binaan', 'alokasi']], 'Jumlah Aset Lancar');
        [$tetap, $j2] = $bagian('tetap', 'Aset Tetap Bersih', [['Inventaris dan Peralatan', 'inventaris'], ['Akumulasi Penyusutan Inventaris dan Peralatan', 'penyusutan']], 'Jumlah Aset Tetap Bersih');
        [$lain, $j3] = $bagian('lain', 'Aset Lain-lain', [['Piutang Bermasalah', 'bermasalah'], ['Alokasi Penyisihan Piutang Bermasalah', 'alokasi_bermasalah'],
            ['Penyaluran Kerjasama BRI', 'bri'], ['Piutang Jasa Adm Pinjaman Kolaborasi BRI', 'piutang_jasa']], 'Jumlah Aset Lain-lain');
        [$pendek, $j4] = $bagian('pendek', 'Liabilitas Jangka Pendek', [['Kelebihan Pembayaran Angsuran', 'kelebihan'], ['Angsuran Belum Teridentifikasi', 'belum']], '');
        array_pop($pendek); // di contoh, liabilitas jangka pendek tidak diberi subtotal
        [$panjang, $j5] = $bagian('panjang', 'Liabilitas Jangka Panjang', [['Kewajiban Jangka Panjang', 'panjang']], '');
        array_pop($panjang);
        [$neto, $j6] = $bagian('neto', 'ASET NETO', [['Aset Neto Terikat', 'terikat'], ['Aset Neto Tidak Terikat', 'tidak_terikat']], 'JUMLAH ASET NETO');
        $liabilitas = $jumlah['liabilitas'] ?? self::jumlah($j4, $j5);

        return [
            self::baris('judul', 'ASET'), ...$lancar, ...$tetap, ...$lain, self::baris('total', 'JUMLAH ASET', $jumlah['aset'] ?? self::jumlah($j1, $j2, $j3)),
            self::baris('judul', 'LIABILITAS DAN ASET NETO'), self::baris('subjudul', 'LIABILITAS'), ...$pendek, ...$panjang, self::baris('jumlah', 'JUMLAH LIABILITAS', $liabilitas), ...$neto,
            self::baris('total', 'JUMLAH LIABILITAS DAN ASET NETO', $jumlah['pasiva'] ?? self::jumlah($liabilitas, $j6)),
        ];
    }

    public static function susunAktivitas(\Closure $n, array $tambahan = [], array $jumlah = []): array
    {
        $nol = [0, 0, 0];
        $bagian = fn (string $kunci, string $judul, array $isi, string $teks) => self::kelompok($judul, [...array_map(fn ($b) => [$b[0], $n($b[1])], $isi), ...($tambahan[$kunci] ?? [])], $teks, $nol, $jumlah[$kunci] ?? null);

        [$a, $j1] = $bagian('pendapatan', 'PENDAPATAN', [['Jasa Administrasi Kolaborasi BRI', 'kolaborasi'], ['Jasa Administrasi Pinjaman', 'jasa'], ['Pendapatan Bunga', 'bunga'], ['Pendapatan Lain-lain', 'lain']], 'JUMLAH 1');
        [$b, $j2] = $bagian('alokasi', 'ALOKASI BUMN PEDULI DAN ASET NETO YANG BERAKHIR', [['Alokasi Dana BUMN Peduli', 'peduli'], ['ANTT Berakhir Pemenuhan Program', 'pemenuhan'], ['ANTT Berakhir Waktu', 'waktu']], 'JUMLAH 2');
        [$c, $j3] = $bagian('beban', 'BEBAN', [['Dana Pembinaan Kemitraan', 'kemitraan'], ['Dana Bina Lingkungan', 'lingkungan'], ['Beban Administrasi Dan Umum', 'umum'],
            ['Beban Penyusutan Aktiva Tetap', 'penyusutan'], ['Beban Pemeliharaan', 'pemeliharaan'], ['Beban Penyisihan Piutang', 'penyisihan']], 'JUMLAH BEBAN');
        [$d, $j4] = $bagian('temporer', 'PERUBAHAN ASET NETO TERIKAT TEMPORER', [['ANTT Terbebaskan', 'terbebaskan'], ['ANTT Penyisihan BUMN Peduli', 'penyisihan_peduli']], 'KENAIKAN/(PENURUNAN) ASET NETO TERIKAT TEMPORER');
        [$e, $j5] = $bagian('permanen', 'PERUBAHAN ASET NETO TERIKAT PERMANEN', [['Sumbangan Terikat', 'sumbangan']], 'KENAIKAN/(PENURUNAN) ASET NETO TERIKAT PERMANEN');
        $d[0]['gaya'] = $e[0]['gaya'] = 'judul';
        $langsung = $tambahan['langsung'] ?? [];
        $tidakTerikat = $jumlah['tidak_terikat'] ?? self::jumlah($j1, $j2, $j3, $nol, ...array_column($langsung, 1));

        return [
            self::baris('judul', 'PERUBAHAN ASET NETO TIDAK TERIKAT'), ...$a, ...$b, self::baris('jumlah', 'JUMLAH PENDAPATAN', $jumlah['jumlah_pendapatan'] ?? self::jumlah($j1, $j2)), ...$c,
            ...array_map(fn ($x) => self::baris(null, $x[0], $x[1]), $langsung),
            self::baris('jumlah', 'KENAIKAN(PENURUNAN) ASET NETO TIDAK TERIKAT', $tidakTerikat), ...$d, ...$e,
            self::baris('total', 'KENAIKAN/(PENURUNAN) ASET NETO', $jumlah['kenaikan'] ?? self::jumlah($tidakTerikat, $j4, $j5)),
            self::baris('jumlah', 'ASET NETO AWAL TAHUN', $n('awal')), self::baris('jumlah', 'ASET NETO AKHIR TAHUN', $n('akhir')),
        ];
    }

    public static function susunArusKas(\Closure $n, array $tambahan = [], array $jumlah = []): array
    {
        $nol = [0, 0, 0];
        $bagian = fn (string $kunci, string $judul, array $isi, string $teks = '') => self::kelompok($judul, [...array_map(fn ($b) => [$b[0], $n($b[1])], $isi), ...($tambahan[$kunci] ?? [])], $teks, $nol);

        [$a, $j1] = $bagian('terima', 'KAS DITERIMA DARI', [['Pengembalian Pinjaman Mitra Binaan', 'pengembalian'], ['Angsuran Belum Teridentifikasi', 'belum'], ['Pendapatan Jasa Administrasi Pinjaman', 'jasa'],
            ['Pendapatan Jasa Administrasi Kolaborasi BRI', 'kolaborasi'], ['Pendapatan Jasa Giro/Bunga Deposito', 'giro'], ['Pendapatan lain-lain', 'lain']]);
        [$b, $j2] = $bagian('keluar', 'KAS DIKELUARKAN UNTUK', [['Penyaluran Pinjaman Kemitraan', 'penyaluran'], ['Dana Pembinaan Kemitraan', 'kemitraan'], ['Dana Bina Lingkungan', 'lingkungan'], ['Beban Pembinaan', 'pembinaan'],
            ['Beban Upah Tenaga Harian', 'upah'], ['Beban Administrasi dan Umum', 'umum'], ['Pembayaran Beban Pemeliharaan', 'pemeliharaan'], ['Penyaluran Kerjasama BRI', 'bri']]);
        [$c, $j3] = $bagian('investasi', 'KAS DIKELUARKAN UNTUK', [['Pembelian Aktiva Tetap', 'aktiva']]);
        [$d, $j4] = $bagian('pendanaan', 'III. AKTIVITAS PENDANAAN', []);
        foreach ([&$a, &$b, &$c, &$d] as &$bagianIni) {
            array_pop($bagianIni); // subtotal per bagian tidak ada di contoh
        }
        unset($bagianIni);
        $operasi = $jumlah['operasi'] ?? self::jumlah($j1, $j2);
        $investasi = $jumlah['investasi'] ?? $j3;

        return [
            self::baris('judul', 'I. AKTIVITAS OPERASI'), ...$a, ...$b, self::baris('jumlah', 'KAS NETO DITERIMA(DIGUNAKAN) UNTUK AKTIVITAS OPERASI', $operasi),
            self::baris('judul', 'II. AKTIVITAS INVESTASI'), ...$c, self::baris('jumlah', 'KAS NETO DITERIMA(DIGUNAKAN) UNTUK AKTIVITAS INVESTASI', $investasi),
            ...(($tambahan['pendanaan'] ?? []) ? [['gaya' => 'judul'] + $d[0], ...array_slice($d, 1)] : []),
            self::baris('total', 'KENAIKAN (PENURUNAN) NETO DALAM KAS/SETARA KAS', $jumlah['kenaikan'] ?? self::jumlah($operasi, $investasi, $j4)),
            self::baris('jumlah', 'KAS DAN SETARA KAS PADA AWAL TAHUN', $n('awal')), self::baris('jumlah', 'KAS DAN SETARA KAS PADA AKHIR TAHUN', $n('akhir')),
        ];
    }

    /* =========================================================
     |  HITUNGAN DARI JURNAL
     * ========================================================= */

    /** Laporan Posisi Keuangan per tanggal dan 31 Desember tahun lalu. */
    public static function posisi(string $tanggal): array
    {
        $tgl = [$tanggal, Fungsi::akhirTahunLalu($tanggal)];
        $saldo = array_map(fn ($t) => self::mutasi(null, $t), $tgl);
        $dipakai = [];
        $n = self::penjumlah($saldo, $dipakai);
        $kasBank = Akun::query()->where('kas', true)->pluck('korek')->map(fn ($k) => trim($k))->reject(fn ($k) => $k === '101010101')->values()->all();

        $nilai = [
            'kas' => $n('101010101'), 'bank' => $n($kasBank), 'piutang' => $n('10106'), 'alokasi' => $n('10107'),
            'inventaris' => $n('102010201'), 'penyusutan' => $n('102020201'),
            'bermasalah' => $n('10304'), 'alokasi_bermasalah' => $n('10305'), 'bri' => $n('103080000'), 'piutang_jasa' => $n('101080000'),
            'kelebihan' => $n('201040000', -1), 'belum' => $n('201050000', -1), 'panjang' => $n('202', -1),
            // Seperti PKBL: semua akun aset neto dan surplus/defisit berjalan masuk ke Aset Neto Tidak Terikat
            'terikat' => [0, 0], 'tidak_terikat' => array_map(fn ($t) => Fungsi::asetNeto($t), $tgl),
        ];

        return self::susunPosisi(fn ($k) => $nilai[$k], [
            'lancar' => self::sisa($saldo, $dipakai, ['Aset Lancar'], 1), 'tetap' => self::sisa($saldo, $dipakai, ['Aset Tetap'], 1), 'lain' => self::sisa($saldo, $dipakai, ['Aset Lain-lain'], 1),
            'pendek' => self::sisa($saldo, $dipakai, ['Liabilitas Jangka Pendek'], -1), 'panjang' => self::sisa($saldo, $dipakai, ['Liabilitas Jangka Panjang'], -1),
        ]);
    }

    /** Laporan Aktivitas: periode berjalan, s.d. periode, dan tahun lalu. */
    public static function aktivitas(string $dari, string $sampai): array
    {
        $kolom = Fungsi::kolomPeriode($dari, $sampai);
        $mutasi = array_map(fn ($k) => self::mutasi($k[0], $k[1]), $kolom);
        $dipakai = [];
        $n = self::penjumlah($mutasi, $dipakai);

        $nilai = [
            // 403010200 (mitra bermasalah) dan 403010300 (WO) ikut Jasa Administrasi Pinjaman: cocok dengan kolom 2023 di contoh
            'kolaborasi' => $n('403020103', -1), 'jasa' => $n('40301', -1), 'bunga' => $n(['403020100', '403020101', '403020102'], -1), 'lain' => $n('40303', -1),
            'peduli' => $n('401030000', -1), 'pemenuhan' => $n('401010000', -1), 'waktu' => $n('401020000', -1),
            'kemitraan' => $n('40401', -1), 'lingkungan' => $n('40402', -1), 'umum' => $n('407', -1), 'penyusutan' => $n('410', -1), 'pemeliharaan' => $n('408', -1), 'penyisihan' => $n('411', -1),
            'terbebaskan' => $n('415020000', -1), 'penyisihan_peduli' => $n('415010000', -1), 'sumbangan' => [0, 0, 0],
            'awal' => array_map(fn ($k) => Fungsi::asetNeto(Carbon::parse($k[0])->subDay()->toDateString()), $kolom),
            'akhir' => array_map(fn ($k) => Fungsi::asetNeto($k[1]), $kolom),
        ];
        $lainnya = $n(['405', '406', '409', '412'], -1);

        return self::susunAktivitas(fn ($k) => $nilai[$k], [
            'pendapatan' => self::sisa($mutasi, $dipakai, ['Pendapatan'], -1),
            'beban' => [...(array_filter($lainnya) ? [['Beban dan Pengeluaran lainnya', $lainnya]] : []), ...self::sisa($mutasi, $dipakai, ['Beban'], -1)],
            'langsung' => self::sisa($mutasi, $dipakai, ['Aset Neto'], -1),
        ]);
    }

    /** Laporan Arus Kas; angkanya dari Fungsi::laporanArusKas(). */
    public static function arusKas(string $dari, string $sampai): array
    {
        $h = Fungsi::laporanArusKas($dari, $sampai)['hasil'];
        $label = [
            'pengembalian' => ['terima', 'Pengembalian Pinjaman Mitra Binaan'], 'belum' => ['terima', 'Angsuran Belum Teridentifikasi'], 'jasa' => ['terima', 'Pendapatan Jasa Administrasi Pinjaman'],
            'kolaborasi' => ['terima', 'Pendapatan Jasa Administrasi Kolaborasi BRI'], 'giro' => ['terima', 'Pendapatan Jasa Giro/Bunga Deposito'], 'lain' => ['terima', 'Pendapatan lain-lain'],
            'penyaluran' => ['keluar', 'Penyaluran Pinjaman Kemitraan'], 'kemitraan' => ['keluar', 'Dana Pembinaan Kemitraan'], 'lingkungan' => ['keluar', 'Dana Bina Lingkungan'], 'pembinaan' => ['keluar', 'Beban Pembinaan'],
            'upah' => ['keluar', 'Beban Upah Tenaga Harian'], 'umum' => ['keluar', 'Beban Administrasi dan Umum'], 'pemeliharaan' => ['keluar', 'Pembayaran Beban Pemeliharaan'], 'bri' => ['keluar', 'Penyaluran Kerjasama BRI'],
            'aktiva' => ['investasi', 'Pembelian Aktiva Tetap'],
        ];
        $ambil = fn (array $b) => array_map(fn ($x) => $x['nilai'][$b[0]][$b[1]], $h);
        $bilaAda = fn (string $bagian, string $nama) => array_filter($v = $ambil([$bagian, $nama])) ? [[$nama, $v]] : [];

        return self::susunArusKas(fn ($k) => match ($k) {
            'awal' => array_map(fn ($x) => $x['kas_awal'], $h), 'akhir' => array_map(fn ($x) => $x['kas_akhir'], $h), default => $ambil($label[$k]),
        }, [
            'keluar' => [...$bilaAda('keluar', 'Pembayaran Kelebihan Angsuran'), ...$bilaAda('keluar', 'Pengeluaran lain-lain')],
            'pendanaan' => $bilaAda('pendanaan', 'Penerimaan (pengembalian) dana program'),
        ]);
    }

    /**
     * Neraca Saldo seperti contoh: saldo akhir tahun lalu, mutasi debet dan kredit sejak 1 Januari, dan saldo per tanggal.
     * Aset ditulis menurut debet, liabilitas dan aset neto menurut kredit (beban tampil negatif).
     *
     * @return array{baris:array<int, array{induk:bool, korek:string, nama:string, nilai:array<int, int>}>, tahun:int, selisih:int}
     */
    public static function neracaSaldo(string $sampai): array
    {
        $awalTahun = Carbon::parse($sampai)->startOfYear();
        $lalu = $awalTahun->copy()->subDay()->toDateString();
        $duaLalu = Fungsi::akhirTahunLalu($lalu);
        $dk = Fungsi::buku($awalTahun->toDateString(), $sampai)->groupBy('id_akun')->selectRaw('id_akun, SUM(pemasukan) as d, SUM(pengeluaran) as k')->get()->keyBy(fn ($b) => trim((string) $b->id_akun));
        // Kolom: [saldo tahun lalu, debet, kredit]; akun pendapatan dan beban: kolom pertama = jumlah selama tahun lalu
        $riil = self::mutasi(null, $lalu);
        $nominal = self::mutasi($awalTahun->copy()->subYear()->toDateString(), $lalu);
        $akun = Akun::query()->orderBy('korek')->get()->keyBy(fn ($a) => trim($a->korek));
        $dipakai = [];

        $hitung = function (array $kode, bool $aset) use ($akun, $dk, $riil, $nominal, &$dipakai): array {
            $v = [0, 0, 0, 0];
            foreach ($kode as $k) {
                $dipakai[$k] = true;
                $laba = in_array($akun[$k]->golongan ?? null, ['Pendapatan', 'Beban'], true);
                $tanda = $aset ? 1 : -1;
                $lama = $tanda * (($laba ? $nominal : $riil)[$k] ?? 0);
                [$d, $kr] = [Fungsi::sen((string) ($dk[$k]->d ?? 0)), Fungsi::sen((string) ($dk[$k]->k ?? 0))];
                $v = [$v[0] + $lama, $v[1] + $d, $v[2] + $kr, $v[3] + ($laba ? 0 : $lama) + $tanda * ($d - $kr)];
            }

            return $v;
        };
        $satu = fn (string $kode, string $nama, bool $aset = true, ?array $anggota = null) => [$kode, $nama, $hitung($anggota ?? [$kode], $aset)];
        $sektor = function (string $awalan, bool $pecah = false, bool $beban = false) use ($satu): array {
            $hasil = [];
            foreach (self::SEKTOR as $i => $nama) {
                $x = $i + 1;
                $kode = $beban ? "{$awalan}0{$x}0{$x}00" : "{$awalan}0{$x}00";
                $hasil[] = $satu($kode, 'Sektor '.$nama, ! $beban, $pecah ? ["{$awalan}010{$x}", "{$awalan}020{$x}"] : [$kode]);
            }

            return array_values(array_filter($hasil, fn ($b) => array_filter($b[2])));
        };
        $bilaAda = fn (array $daftar) => array_values(array_filter($daftar, fn ($b) => array_filter($b[2])));
        $sisa = function (array $golongan, bool $aset) use ($akun, &$dipakai, $satu, $bilaAda): array {
            return $bilaAda($akun->filter(fn ($a, $k) => in_array($a->golongan, $golongan, true) && ! isset($dipakai[$k]))->map(fn ($a, $k) => $satu((string) $k, $a->nama, $aset))->values()->all());
        };
        $total = fn (array ...$daftar) => array_reduce(array_merge(...$daftar), fn ($c, $b) => self::jumlah($c, $b[2]), [0, 0, 0, 0]);

        $kas = [$satu('101010101', 'Kas PK'), $satu('101010201', 'Mandiri'), $satu('101010202', 'Bank BL'), $satu('101010204', 'BRI'),
            ...$bilaAda($akun->filter(fn ($a, $k) => $a->kas && ! in_array($k, [101010101, 101010201, 101010202, 101010204]))->map(fn ($a, $k) => $satu((string) $k, $a->nama))->values()->all())];
        $dibatasi = [$satu('103070000', 'Kas Bank Yang Dibatasi Penggunaannya')];
        $piutang = $sektor('10106', true);
        $alokasi = $sektor('10107');
        $masalah = $sektor('10304', true);
        $alokasiMasalah = $sektor('10305');
        $bri = [$satu('103080000', 'Penyaluran Kerjasama BRI')];
        $jasa = [$satu('101080000', 'Piutang Jasa Adm Pinjaman')];
        $inventaris = [$satu('102010201', 'Inventaris Kantor')];
        $susut = [$satu('102020201', 'Inventaris Kantor')];
        $asetLain = $sisa(['Aset Lancar', 'Aset Tetap', 'Aset Lain-lain'], true);
        $liabilitas = [$satu('201040000', 'Kelebihan Pembayaran Angsuran', false), $satu('201050000', 'Angsuran Belum Teridentifikasi', false), ...$sisa(['Liabilitas Jangka Pendek', 'Liabilitas Jangka Panjang'], false)];
        $pendapatan = [$satu('403010100', 'Jasa Administrasi Pinjaman', false), ...$bilaAda([$satu('403010200', 'Jasa Administrasi Pinjaman Mitra Bermasalah', false), $satu('403010300', 'Jasa Administrasi Pinjaman Mitra WO', false)]),
            $satu('403020100', 'Jasa Giro PK', false), $satu('403030100', 'Pendapatan Lain-lain, Piutang Hapus Buku', false), ...$sisa(['Pendapatan'], false)];
        $umum = [$satu('407010000', 'Beban Adm dan Umum', false)];
        $sisih = $sektor('411', false, true);
        $lain = [$satu('412010000', 'Lain-lain', false), ...$sisa(['Beban'], false)];
        // Aset neto awal periode: semua aset neto sampai akhir tahun lalu; mutasi langsung ke akun aset neto ikut di sini
        $netoLangsung = $sisa(['Aset Neto'], false);
        $langsung = $total($netoLangsung);
        $awal = [['400000000', 'Aktiva Bersih Awal Periode', [Fungsi::asetNeto($duaLalu) + (Fungsi::asetNeto($lalu) - Fungsi::asetNeto($duaLalu) - $total($pendapatan, $umum, $sisih, $lain)[0]),
            $langsung[1], $langsung[2], Fungsi::asetNeto($lalu) + $langsung[2] - $langsung[1]]]];

        $aset = $total($kas, $dibatasi, $piutang, $alokasi, $masalah, $alokasiMasalah, $bri, $jasa, $inventaris, $susut, $asetLain);
        $jumlahLiabilitas = $total($liabilitas);
        $laba = $total($pendapatan, $umum, $sisih, $lain);
        $neto = self::jumlah($awal[0][2], $laba);

        $hasil = [];
        $tulis = function (string $judul, array $nilai, array $isi = []) use (&$hasil): void {
            $hasil[] = ['induk' => true, 'korek' => '', 'nama' => $judul, 'nilai' => $nilai];
            foreach ($isi as [$kode, $nama, $v]) {
                $hasil[] = ['induk' => false, 'korek' => $kode, 'nama' => $nama, 'nilai' => $v];
            }
        };
        $tulis('Aset', $aset);
        $tulis('Aset Lancar', $aset); // di contoh, semua aset berada di bawah Aset Lancar
        foreach ([['Kas & Setara Kas', $kas], ['Kas Bank Yang Dibatasi Penggunaannya', $dibatasi]] as [$j, $isi]) {
            $tulis($j, $total($isi), $isi);
        }
        $tulis('Piutang Mitra Binaan Bersih', $total($piutang, $alokasi));
        foreach ([['Piutang Mitra Binaan', $piutang], ['Alokasi Penyisihan Piutang Mitra Binaan', $alokasi], ['Piutang Bermasalah', $masalah], ['Alokasi Penyisihan Piutang Bermasalah', $alokasiMasalah],
            ['Penyaluran Kerjasama BRI', $bri], ['Piutang Jasa Adm Pinjaman', $jasa], ['Harga Perolehan Aset Tetap', $inventaris], ['Akumulasi Penyusutan Aset Tetap', $susut]] as [$j, $isi]) {
            $tulis($j, $total($isi), $isi);
        }
        if ($asetLain) {
            $tulis('Aset Lainnya', $total($asetLain), $asetLain);
        }
        $tulis('Liabilitas dan Aset Neto', self::jumlah($jumlahLiabilitas, $neto));
        $tulis('Liabilitas', $jumlahLiabilitas);
        $tulis('Liabilitas Jangka Pendek', $jumlahLiabilitas, $liabilitas);
        $tulis('Aset Netto', $neto, $awal);
        foreach ([['Pendapatan', $pendapatan], ['Beban Umum', $umum], ['Beban Penyisihan Piutang', $sisih], ['Beban Lain-lain', $lain]] as [$j, $isi]) {
            $tulis($j, $total($isi), $isi);
        }

        return ['baris' => $hasil, 'tahun' => (int) $awalTahun->year - 1, 'selisih' => $aset[3] - $jumlahLiabilitas[3] - $neto[3],
            'debet' => $aset[1] + $jumlahLiabilitas[1] + $neto[1], 'kredit' => $aset[2] + $jumlahLiabilitas[2] + $neto[2]];
    }

    /** Catatan atas Laporan Keuangan per tanggal dan 31 Desember tahun lalu. */
    public static function calk(string $tanggal): array
    {
        $tgl = [$tanggal, Fungsi::akhirTahunLalu($tanggal)];
        $saldo = array_map(fn ($t) => self::mutasi(null, $t), $tgl);
        $usaha = array_map(fn ($t) => self::mutasi(Carbon::parse($t)->startOfYear()->toDateString(), $t), $tgl);
        $dipakai = $dipakaiUsaha = [];
        $n = self::penjumlah($saldo, $dipakai);
        $u = self::penjumlah($usaha, $dipakaiUsaha);
        $nol = [0, 0];
        // Kode sektor: 10106/10304 di angka terakhir, 10107/10305 di angka ketujuh, 411 di angka kelima
        $sektor = fn (\Closure $kode, \Closure $hitung, int $tanda = 1) => array_map(fn ($s, $i) => ['Sektor '.$s, $hitung($kode($i + 1), $tanda)], self::SEKTOR, array_keys(self::SEKTOR));
        $kasLain = Akun::query()->where('kas', true)->pluck('korek')->map(fn ($k) => trim($k))->reject(fn ($k) => in_array($k, ['101010101', '101010201', '101010204'], true))->values()->all();
        $bank = [['Mandiri', $n('101010201')], ['BRI', $n('101010204')]];
        if ($kasLain && array_filter($lain = $n($kasLain))) {
            $bank[] = ['Kas dan bank lainnya', $lain];
        }

        $pos = [
            ['KAS', [['Kas PK', $n('101010101')]]],
            ['BANK', $bank],
            ['KAS BANK YG DIBATASI PENGGUNAANNYA', [['Kas Bank Yang Dibatasi Penggunaannya', $n('103070000')], ['Penyaluran Kerjasama BRI', $n('103080000')]]],
            ['PIUTANG MITRA BINAAN', $sektor(fn ($i) => ["10106010{$i}", "10106020{$i}"], $n)],
            ['ALOKASI PENYISIHAN PIUTANG MB', $sektor(fn ($i) => "101070{$i}", $n)],
            ['PIUTANG JASA ADMINISTRASI PINJAMAN', [['Piutang Jasa Administrasi Pinjaman', $n('10108')]]],
            ['HARGA PEROLEHAN ASET TETAP', [['Inventaris Kantor', $n('102010201')]]],
            ['AKUMULASI PENYUSUTAN ASET TETAP', [['Inventaris Kantor', $n('102020201')]]],
            ['PIUTANG BERMASALAH', $sektor(fn ($i) => ["10304010{$i}", "10304020{$i}"], $n)],
            ['ALOKASI PIUTANG BERMASALAH', $sektor(fn ($i) => "103050{$i}", $n)],
            ['PROGRAM KEMITRAAN', [['Kelebihan Pembayaran Angsuran', $n('201040000', -1)], ['Angsuran Belum Teridentifikasi', $n('201050000', -1)]]],
        ];
        if ($lain = [...self::sisa($saldo, $dipakai, ['Aset Lancar', 'Aset Tetap', 'Aset Lain-lain'], 1), ...self::sisa($saldo, $dipakai, ['Liabilitas Jangka Pendek', 'Liabilitas Jangka Panjang'], -1)]) {
            $pos[] = ['POS LAINNYA', $lain];
        }
        $pos[] = ['AKTIVA BERSIH AWAL PERIODA', [['Aktiva Bersih Awal Perioda', array_map(fn ($t) => Fungsi::asetNeto(Fungsi::akhirTahunLalu($t)), $tgl)]]];
        $pos[] = ['PENDAPATAN', [
            ['Jasa Administrasi Pinjaman Tdk Bermasalah', $u('403010100', -1)], ['Jasa Administrasi Pinjaman Bermasalah', $u('403010200', -1)], ['Jasa Administrasi Pinjaman WO', $u('403010300', -1)],
            ['Jasa Giro PK', $u('40302', -1)], ['Pendapatan Lain-lain, Piutang Hapus Buku', $u('403030100', -1)],
            ['Pendapatan Lain-lain, Penyesuaian Alokasi Penyisihan', $u('403030200', -1)], ['Pendapatan Lain-lain, Lain-lain', $u(['403030300', '403030400'], -1)],
        ]];
        $pos[] = ['BEBAN UMUM', [['Beban Adm dan Umum', $u('407010000', -1)], ['Beban Adm dan Umum BL', $u(['407020000', '407030000'], -1)]]];
        $pos[] = ['BEBAN PENYISIHAN PIUTANG', $sektor(fn ($i) => "4110{$i}", $u, -1)];
        $pos[] = ['BEBAN LAIN-LAIN', [['Lain-Lain', $u(['404', '405', '406', '408', '409', '410', '412'], -1)]]];

        $hasil = [];
        foreach ($pos as [$judul, $isi]) {
            $hasil[] = self::baris('jumlah', $judul, self::jumlah($nol, ...array_column($isi, 1)));
            foreach ($isi as [$nama, $nilai]) {
                $hasil[] = self::baris(null, $nama, $nilai);
            }
        }

        return $hasil;
    }
}
