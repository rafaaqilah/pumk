<?php

namespace App\Support;

use App\Models\Akun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan yang dihitung dari jurnal untuk bulan yang laporannya tidak ada di PKBL (mulai 2024).
 * Susunan barisnya sama dengan laporan PKBL (lihat DataPkbl): ['gaya', 'nama', 'nilai' => [sen, ...], 'no'].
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
    private static function kelompok(string $judul, array $isi, string $jumlah, array $nol): array
    {
        $total = self::jumlah($nol, ...array_column($isi, 1));
        $hasil = [self::baris('subjudul', $judul)];
        foreach ($isi as $i => [$nama, $nilai]) {
            $hasil[] = self::baris(null, $nama, $nilai, $i + 1);
        }
        $hasil[] = self::baris('jumlah', $jumlah, $total);

        return [$hasil, $total];
    }

    /** Laporan Posisi Keuangan per tanggal dan 31 Desember tahun lalu. */
    public static function posisi(string $tanggal): array
    {
        $tgl = [$tanggal, Fungsi::akhirTahunLalu($tanggal)];
        $saldo = array_map(fn ($t) => self::mutasi(null, $t), $tgl);
        $dipakai = [];
        $n = self::penjumlah($saldo, $dipakai);
        $nol = [0, 0];
        $kasBank = Akun::query()->where('kas', true)->pluck('korek')->map(fn ($k) => trim($k))->reject(fn ($k) => $k === '101010101')->values()->all();

        $lancar = [['Kas', $n('101010101')], ['Bank', $n($kasBank)], ['Piutang Pinjaman Mitra Binaan', $n('10106')], ['Alokasi Penyisihan Piutang Pinjaman Mitra Binaan', $n('10107')]];
        $tetap = [['Inventaris dan Peralatan', $n('102010201')], ['Akumulasi Penyusutan Inventaris dan Peralatan', $n('102020201')]];
        $tidakLancar = [['Penyaluran Kerjasama BRI', $n('103080000')]];
        $lain = [['Piutang Bermasalah', $n('10304')], ['Alokasi Penyisihan Piutang Bermasalah', $n('10305')]];
        $liabilitas = [['Kelebihan Pembayaran Angsuran', $n('201040000', -1)], ['Angsuran Belum Teridentifikasi', $n('201050000', -1)], ['Kewajiban Jangka Panjang', $n('202', -1)]];

        [$a, $ja] = self::kelompok('Aset Lancar', [...$lancar, ...self::sisa($saldo, $dipakai, ['Aset Lancar'], 1)], 'JUMLAH ASET LANCAR', $nol);
        [$b, $jb] = self::kelompok('Aset Tetap Bersih', [...$tetap, ...self::sisa($saldo, $dipakai, ['Aset Tetap'], 1)], 'JUMLAH ASET TETAP BERSIH', $nol);
        [$c, $jc] = self::kelompok('Aset Tidak Lancar', $tidakLancar, 'JUMLAH ASET TIDAK LANCAR', $nol);
        [$d, $jd] = self::kelompok('Aset Lain-lain', [...$lain, ...self::sisa($saldo, $dipakai, ['Aset Lain-lain'], 1)], 'JUMLAH ASET LAIN-LAIN', $nol);
        [$e, $je] = self::kelompok('LIABILITAS', [...$liabilitas, ...self::sisa($saldo, $dipakai, ['Liabilitas Jangka Pendek', 'Liabilitas Jangka Panjang'], -1)], 'JUMLAH LIABILITAS', $nol);
        // Seperti PKBL: semua akun aset neto dan surplus/defisit berjalan masuk ke Aset Neto Tidak Terikat
        $neto = array_map(fn ($t) => Fungsi::asetNeto($t), $tgl);
        [$f, $jf] = self::kelompok('ASET NETO', [['Aset Neto Terikat', $nol], ['Aset Neto Tidak Terikat', $neto]], 'JUMLAH ASET NETO', $nol);

        return [
            self::baris('judul', 'ASET'), ...$a, ...$b, ...$c, ...$d, self::baris('total', 'JUMLAH ASET', self::jumlah($ja, $jb, $jc, $jd)),
            self::baris('judul', 'LIABILITAS DAN ASET NETO'), ...$e, ...$f, self::baris('total', 'JUMLAH LIABILITAS DAN ASET NETO', self::jumlah($je, $jf)),
        ];
    }

    /** Laporan Aktivitas: periode berjalan, s.d. periode, dan tahun lalu. */
    public static function aktivitas(string $dari, string $sampai): array
    {
        $kolom = Fungsi::kolomPeriode($dari, $sampai);
        $mutasi = array_map(fn ($k) => self::mutasi($k[0], $k[1]), $kolom);
        $dipakai = [];
        $n = self::penjumlah($mutasi, $dipakai);
        $nol = [0, 0, 0];

        $pendapatan = [
            ['Jasa Administrasi Pinjaman', $n('403010100', -1)], ['Pendapatan Bunga', $n('40302', -1)],
            ['Pendapatan Lain-lain WO', $n(['403010300', '403030100'], -1)], ['Pendapatan Lain-lain Mitra Bermasalah', $n('403010200', -1)],
        ];
        $alokasi = [['Alokasi Dana BUMN Peduli', $n('401030000', -1)], ['ANTT Berakhir Pemenuhan Program', $n('401010000', -1)], ['ANTT Berakhir Waktu', $n('401020000', -1)]];
        $beban = [
            ['Dana Pembinaan Kemitraan', $n('40401', -1)], ['Dana Bina Lingkungan', $n('40402', -1)], ['Beban Administrasi dan Umum', $n('407', -1)],
            ['Beban Penyusutan Aktiva Tetap', $n('410', -1)], ['Beban Pemeliharaan', $n('408', -1)], ['Beban Penyisihan Piutang', $n('411', -1)],
            ['Beban dan Pengeluaran lainnya', $n(['405', '406', '409', '412'], -1)],
        ];
        $temporer = [['ANTT Terbebaskan', $n('415020000', -1)], ['ANTT Penyisihan BUMN Peduli', $n('415010000', -1)]];

        [$a, $ja] = self::kelompok('PENDAPATAN', [...$pendapatan, ...self::sisa($mutasi, $dipakai, ['Pendapatan'], -1)], 'JUMLAH 1', $nol);
        [$b, $jb] = self::kelompok('ALOKASI BUMN PEDULI DAN ASET NETO YANG BERAKHIR', $alokasi, 'JUMLAH 2', $nol);
        [$c, $jc] = self::kelompok('BEBAN', [...$beban, ...self::sisa($mutasi, $dipakai, ['Beban'], -1)], 'JUMLAH BEBAN', $nol);
        $langsung = self::sisa($mutasi, $dipakai, ['Aset Neto'], -1);
        $jl = self::jumlah($nol, ...array_column($langsung, 1));
        [$d, $jd] = self::kelompok('PERUBAHAN ASET NETO TERIKAT TEMPORER', $temporer, 'KENAIKAN(PENURUNAN) ASET NETO TERIKAT TEMPORER', $nol);
        [$e] = self::kelompok('PERUBAHAN ASET NETO TERIKAT PERMANEN', [['Sumbangan Terikat', $nol]], 'KENAIKAN(PENURUNAN) ASET NETO TERIKAT PERMANEN', $nol);
        $d[0]['gaya'] = $e[0]['gaya'] = 'judul';

        $awal = array_map(fn ($k) => Fungsi::asetNeto(Carbon::parse($k[0])->subDay()->toDateString()), $kolom);
        $akhir = array_map(fn ($k) => Fungsi::asetNeto($k[1]), $kolom);

        return [
            self::baris('jumlah', 'ASET NETO AWAL TAHUN', $awal), self::baris('jumlah', 'ASET NETO AKHIR TAHUN', $akhir),
            self::baris('total', 'KENAIKAN/(PENURUNAN) ASET NETO', array_map(fn ($x, $y) => $y - $x, $awal, $akhir)),
            self::baris('judul', 'PERUBAHAN ASET NETO TIDAK TERIKAT'), ...$a, ...$b, self::baris('jumlah', 'JUMLAH PENDAPATAN', self::jumlah($ja, $jb)), ...$c,
            ...array_map(fn ($x) => self::baris(null, $x[0], $x[1]), $langsung),
            self::baris('total', 'KENAIKAN(PENURUNAN) ASET NETO TIDAK TERIKAT', self::jumlah($ja, $jb, $jc, $jl)), ...$d, ...$e,
        ];
    }

    /** Laporan Arus Kas; angkanya dari Fungsi::laporanArusKas(). */
    public static function arusKas(string $dari, string $sampai): array
    {
        $d = Fungsi::laporanArusKas($dari, $sampai);
        $h = $d['hasil'];
        $ambil = fn (\Closure $f) => array_map($f, $h);
        $rinci = function (string $bagian) use ($d, $ambil): array {
            $hasil = [];
            foreach ($d['susunan'][$bagian] as $label) {
                $nilai = $ambil(fn ($x) => $x['nilai'][$bagian][$label]);
                if ($label !== 'Pengeluaran lain-lain' || array_filter($nilai)) {
                    $hasil[] = self::baris(null, $label, $nilai, count($hasil) + 1);
                }
            }

            return $hasil;
        };
        $pendanaan = $ambil(fn ($x) => $x['pendanaan']);

        return [
            self::baris('jumlah', 'KAS DAN SETARA KAS PADA AWAL TAHUN', $ambil(fn ($x) => $x['kas_awal'])), self::baris('jumlah', 'KAS DAN SETARA KAS PADA AKHIR TAHUN', $ambil(fn ($x) => $x['kas_akhir'])),
            self::baris('judul', 'I. AKTIVITAS OPERASI'), self::baris('subjudul', 'KAS DITERIMA DARI'), ...$rinci('terima'),
            self::baris('subjudul', 'KAS DIKELUARKAN UNTUK'), ...$rinci('keluar'), self::baris('jumlah', 'KAS NETTO DITERIMA(DIGUNAKAN) UNTUK AKTIVITAS OPERASI', $ambil(fn ($x) => $x['operasi'])),
            self::baris('judul', 'II. AKTIVITAS INVESTASI'), self::baris('subjudul', 'KAS DIKELUARKAN UNTUK'), ...$rinci('investasi'),
            self::baris('jumlah', 'KAS NETTO DITERIMA (DIGUNAKAN) UNTUK AKTIVITAS INVESTASI', $ambil(fn ($x) => $x['investasi'])),
            ...(array_filter($pendanaan) ? [self::baris('judul', 'III. AKTIVITAS PENDANAAN'), self::baris(null, 'Penerimaan (pengembalian) dana program', $pendanaan, 1)] : []),
            self::baris('total', 'KENAIKAN (PENURUNAN) NETTO DALAM KAS/SETARA KAS', $ambil(fn ($x) => $x['kenaikan'])),
        ];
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
