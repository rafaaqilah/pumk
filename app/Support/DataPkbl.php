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

    /**
     * Susun baris tabel dari daftar: ['judul'|'subjudul', teks] atau ['', 'jumlah' atau 'total', id...].
     *
     * @return array<int, array{gaya:?string, nama:string, nilai:array<int, int>, no:?int}>
     */
    private static function susun(\Illuminate\Support\Collection $data, string $kolomNama, array $susunan, array $kolom): array
    {
        $hasil = [];
        $no = 0;
        foreach ($susunan as [$gaya, $isi]) {
            if (in_array($gaya, ['judul', 'subjudul'], true)) {
                $hasil[] = ['gaya' => $gaya, 'nama' => $isi, 'nilai' => [], 'no' => null];
                $no = 0;
                continue;
            }
            foreach ((array) $isi as $id) {
                if (! $baris = $data->get($id)) {
                    continue;
                }
                $hasil[] = ['gaya' => $gaya ?: null, 'nama' => self::rapikan($baris->{$kolomNama}),
                    'nilai' => array_map(fn ($k) => self::sen($baris, $k), $kolom), 'no' => $gaya ? null : ++$no];
            }
        }

        return $hasil;
    }

    public static function posisi(int $tahun, int $bulan): array
    {
        $data = self::baris('neraca', $tahun);
        [$kini, , $lalu] = self::kolom($tahun, $bulan);
        $tidakLancar = $data->has(26) ? [['subjudul', 'Aset Tidak Lancar'], ['', 26], ['jumlah', 27]] : [];

        return self::susun($data, 'nama_akun', [
            ['judul', 'ASET'],
            ['subjudul', 'Aset Lancar'], ['', [1, 2, 3, 4]], ['jumlah', 5],
            ['subjudul', 'Aset Tetap Bersih'], ['', [7, 8]], ['jumlah', 9],
            ...$tidakLancar,
            ['subjudul', 'Aset Lain-lain'], ['', [11, 12]], ['jumlah', 13],
            ['total', 14],
            ['judul', 'LIABILITAS DAN ASET NETO'],
            ['subjudul', 'LIABILITAS'], ['', [17, 18, 19]], ['jumlah', 20],
            ['subjudul', 'ASET NETO'], ['', [22, 23]], ['jumlah', 24],
            ['total', 25],
        ], [$kini, $lalu]);
    }

    public static function aktivitas(int $tahun, int $bulan): array
    {
        [$kini, $sd, $lalu] = self::kolom($tahun, $bulan);

        return self::susun(self::baris('perubahanasetnetotidakterikat', $tahun), 'keterangan', [
            ['jumlah', [29, 30]], ['total', 28],
            ['judul', 'PERUBAHAN ASET NETO TIDAK TERIKAT'],
            ['subjudul', 'PENDAPATAN'], ['', [1, 2, 3, 4]], ['jumlah', 5],
            ['subjudul', 'ALOKASI BUMN PEDULI DAN ASET NETO YANG BERAKHIR'], ['', [6, 7, 8]], ['jumlah', [9, 10]],
            ['subjudul', 'BEBAN'], ['', [12, 13, 14, 15, 16, 17, 18]], ['jumlah', 19], ['total', 20],
            ['judul', 'PERUBAHAN ASET NETO TERIKAT TEMPORER'], ['', [22, 23]], ['jumlah', 24],
            ['judul', 'PERUBAHAN ASET NETO TERIKAT PERMANEN'], ['', 26], ['jumlah', 27],
        ], [$kini, $sd, 'sd'.$lalu]);
    }

    public static function arusKas(int $tahun, int $bulan): array
    {
        $data = self::baris('aktivitasoperasikasditerima', $tahun);
        [$kini, $sd, $lalu] = self::kolom($tahun, $bulan);
        $cari = fn (string $teks) => $data->filter(fn ($b) => str_contains($b->keterangan, $teks))->keys()->all();
        $operasi = $cari('AKTIVITAS OPERASI')[0] ?? 0;

        return self::susun($data, 'keterangan', [
            ['jumlah', [...$cari('PADA AWAL TAHUN'), ...$cari('PADA AKHIR TAHUN')]],
            ['judul', 'I. AKTIVITAS OPERASI'],
            ['subjudul', 'KAS DITERIMA DARI'], ['', [2, 3, 4, 5, 6]],
            ['subjudul', 'KAS DIKELUARKAN UNTUK'], ['', $data->keys()->filter(fn ($id) => $id >= 9 && $id < $operasi)->values()->all()],
            ['jumlah', $operasi],
            ['judul', 'II. AKTIVITAS INVESTASI'],
            ['subjudul', 'KAS DIKELUARKAN UNTUK'], ['', $cari('Pembelian Aktiva Tetap')], ['jumlah', $cari('AKTIVITAS INVESTASI')],
            ['total', $cari('KENAIKAN')],
        ], [$kini, $sd, 'sd'.$lalu]);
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

    public static function neracaSaldo(int $tahun, int $bulan): array
    {
        $yy = substr((string) $tahun, -2);
        $b = self::BULAN[$bulan - 1].$yy;
        $awal = $bulan === 1 ? 'des'.substr((string) ($tahun - 1), -2) : 'saldo'.self::BULAN[$bulan - 2].$yy;

        return self::baris('neracasaldo', $tahun)->map(function ($r) use ($b, $awal) {
            $induk = (int) $r->id_akun === 0;

            return ['gaya' => $induk ? 'jumlah' : null, 'nama' => ($induk ? '' : $r->id_akun.' · ').self::rapikan($r->nama_akun),
                'nilai' => [self::sen($r, $awal), self::sen($r, 'debet'.$b), self::sen($r, 'kredit'.$b), self::sen($r, 'saldo'.$b)], 'no' => null];
        })->values()->all();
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
                    'ada' => $m !== null]);
            }
        }

        // Satu mitra cukup muncul sekali
        return $hasil->unique('no')->values();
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
}
