<?php

namespace App\Support;

use App\Models\Akun;
<<<<<<< HEAD
use App\Models\Angsuran;
=======
use App\Models\JejakAudit;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
use App\Models\Jurnal;
use App\Models\Konfirmasi;
use App\Models\Mitra;
use App\Models\Penyaluran;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Semua fungsi bersama SI TJSL: uang, jadwal angsuran, kartu piutang, kolektibilitas,
 * pembagian cicilan, jurnal, buku besar, neraca saldo, dan menu.
 *
 * Uang dihitung dalam satuan sen (bilangan bulat) supaya tidak ada selisih pembulatan.
 */
class Fungsi
{
    /* =========================================================
     |  UANG
     * ========================================================= */

    /** Ubah angka (mis. "1.500.000", "1500000.00", "1.500.000,50") menjadi sen. */
    public static function sen(mixed $nilai): int
    {
        if ($nilai === null || $nilai === '') {
            return 0;
        }
        if (is_int($nilai)) {
            return $nilai * 100;
        }
        if (is_float($nilai)) {
            return (int) round($nilai * 100);
        }

        $teks = str_replace(['Rp', 'rp', ' '], '', trim((string) $nilai));
        $negatif = str_starts_with($teks, '-');
        $teks = ltrim($teks, '-');

        if (str_contains($teks, ',')) {
            $teks = str_replace('.', '', $teks);
            $teks = str_replace(',', '.', $teks);
        } elseif (! preg_match('/^\d+(\.\d{1,2})?$/', $teks)) {
            $teks = str_replace('.', '', $teks);
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $teks)) {
            throw ValidationException::withMessages(['jumlah' => "Angka \"{$nilai}\" tidak valid."]);
        }

        [$bulat, $pecahan] = array_pad(explode('.', $teks, 2), 2, '');
        $pecahan = str_pad(substr($pecahan, 0, 2), 2, '0');
        $hasil = ((int) $bulat) * 100 + (int) $pecahan;

        return $negatif ? -$hasil : $hasil;
    }

    /** Sen ke teks desimal untuk disimpan di database, mis. 150000000 -> "1500000.00". */
    public static function desimal(int $sen): string
    {
        $mutlak = abs($sen);
        $teks = intdiv($mutlak, 100).'.'.str_pad((string) ($mutlak % 100), 2, '0', STR_PAD_LEFT);

        return $sen < 0 ? '-'.$teks : $teks;
    }

    /** Nomor telepon untuk ditampilkan; isian PKBL yang hanya berupa "/" atau "-" dianggap kosong. */
    public static function telepon(mixed $nilai): ?string
    {
        return trim((string) $nilai, ' /-0') !== '' ? trim((string) $nilai, ' /') : null;
    }

    /** Format tampilan tanpa "Rp", mis. 1.500.000 (sen ikut tampil bila ada). */
    public static function angka(mixed $nilai): string
    {
        $sen = is_int($nilai) ? $nilai : self::sen($nilai);
        $mutlak = abs($sen);
        $teks = number_format(intdiv($mutlak, 100), 0, ',', '.');
        if ($mutlak % 100 !== 0) {
            $teks .= ','.str_pad((string) ($mutlak % 100), 2, '0', STR_PAD_LEFT);
        }

        return $sen < 0 ? '-'.$teks : $teks;
    }

    /** Rupiah bulat tanpa sen, seperti contoh laporan perusahaan: 6.874.104.297 */
    public static function bulat(int $sen): string
    {
        return number_format(round($sen / 100), 0, ',', '.');
    }

    /** Angka dua desimal seperti contoh Kartu Perkiraan dan Transaksi Jurnal: 6,400,000.00 */
    public static function duaDesimal(int $sen): string
    {
        return number_format($sen / 100, 2, '.', ',');
    }

    /** Kode rekening 10 angka seperti contoh Neraca Saldo dan Kartu Perkiraan: 0101010204 */
    public static function korek(mixed $kode): string
    {
        return str_pad(trim((string) $kode), 10, '0', STR_PAD_LEFT);
    }

    public static function rupiah(mixed $nilai): string
    {
        $teks = self::angka($nilai);

        return str_starts_with($teks, '-') ? '-Rp'.substr($teks, 1) : 'Rp'.$teks;
    }

    public static function tanggal(mixed $tanggal, string $format = 'd/m/Y'): string
    {
        return $tanggal ? Carbon::parse($tanggal)->locale('id')->translatedFormat($format) : '–';
    }

    /* =========================================================
     |  KONTRAK DAN JADWAL ANGSURAN
     * ========================================================= */

    /**
     * Jasa administrasi total (sen) sesuai PER-1/MBU/03/2023 Pasal 22 ayat (2):
     * persen = tingkat jasa EFEKTIF per tahun (ketentuan: 3%). Jasa dihitung seperti pinjaman
     * efektif (anuitas, jasa dari sisa pokok tiap bulan), lalu totalnya dibagi rata per bulan
     * = "suku bunga flat (tetap) yang setara dengan 3% efektif per tahun". Dibulatkan ke rupiah.
     */
    public static function hitungJasa(int $pinjaman, float $persenTahun, int $lamaBulan): int
    {
        $n = max(1, $lamaBulan);
        $r = $persenTahun / 100 / 12;
        if ($r <= 0 || $pinjaman <= 0) {
            return 0;
        }
        $angsuran = $pinjaman * $r / (1 - (1 + $r) ** -$n);
        $jasa = $angsuran * $n - $pinjaman;

        return (int) (round($jasa / 100) * 100);
    }

    /**
     * Jadwal angsuran: pokok dan jasa dibagi rata per bulan (dibulatkan ke bawah per rupiah),
     * angsuran terakhir menampung sisa pembulatan.
     *
     * @return array<int, array{ke:int, jatuh_tempo:Carbon, pokok:int, jasa:int}>
     */
    public static function jadwal(Mitra $kontrak): array
    {
        $lama = max(1, (int) $kontrak->lama_pinjam);
        $pinjaman = self::sen($kontrak->pinjpokok);
        $jasa = self::sen($kontrak->jasa_ditagih);
        $pokokBulanan = intdiv(intdiv($pinjaman, $lama), 100) * 100;
        $jasaBulanan = intdiv(intdiv($jasa, $lama), 100) * 100;

        $jadwal = [];
        for ($ke = 1; $ke <= $lama; $ke++) {
            $terakhir = $ke === $lama;
            $jadwal[] = [
                'ke' => $ke,
                'jatuh_tempo' => Carbon::parse($kontrak->startcicil)->addMonthsNoOverflow($ke - 1),
                'pokok' => $terakhir ? $pinjaman - $pokokBulanan * ($lama - 1) : $pokokBulanan,
                'jasa' => $terakhir ? $jasa - $jasaBulanan * ($lama - 1) : $jasaBulanan,
            ];
        }

        return $jadwal;
    }

    /** Angsuran per bulan (sen) untuk disimpan di kontrak. */
    public static function angsuranBulanan(int $pinjaman, int $jasa, int $lamaBulan): int
    {
        $lama = max(1, $lamaBulan);

        return intdiv(intdiv($pinjaman, $lama), 100) * 100 + intdiv(intdiv($jasa, $lama), 100) * 100;
    }

    /* =========================================================
     |  KARTU PIUTANG DAN KOLEKTIBILITAS (tabel mitra, angsuranpinjaman, dan jurnal)
     * ========================================================= */

    /**
     * Cicilan sampai tanggal ini ada di tabel angsuranpinjaman (kartu cicilan PKBL). Setelah tanggal ini PKBL
     * hanya mencatat cicilan di tabel jurnal. Cicilan baru dari sistem ini ditulis ke keduanya.
     */
    public const BATAS_KARTU = '2022-04-30';

    /** 52 baris jurnal lama tanggalnya rusak. Isinya tidak diubah; untuk laporan dipakai tanggal dari keterangan atau waktu inputnya. */
    public const TGL = "(CASE WHEN jurnal.tanggal >= '1990-01-01' THEN jurnal.tanggal WHEN jurnal.tanggal >= '0200-01-01' THEN '2022-04-30'
        WHEN jurnal.keterangan LIKE '%feb 2022%' THEN '2022-02-28' ELSE DATE(jurnal.tglUpdate) END)";

    /** Baris jurnal yang dihitung (baris lama yang tercatat ulang tidak ikut), dengan rentang tanggal. */
    public static function buku(?string $dari = null, ?string $sampai = null): \Illuminate\Database\Query\Builder
    {
        return DB::table('jurnal')->where('jurnal.dikecualikan', 0)
            ->when($dari, fn ($q, $v) => $q->whereRaw(self::TGL.' >= ?', [$v]))
            ->when($sampai, fn ($q, $v) => $q->whereRaw(self::TGL.' <= ?', [$v]));
    }

    /**
     * Setoran per kontrak pada rentang tanggal (sen), dari kartu cicilan dan jurnal.
     *
     * @return array<string, array{pokok:int, jasa:int, lebih:int}> kunci = nomor kontrak
     */
    public static function setoran(?string $setelah, ?string $sampai): array
    {
        $hasil = [];
        $tambah = function (string $no, mixed $pokok, mixed $jasa, mixed $lebih) use (&$hasil) {
            $lama = $hasil[$no] ?? ['pokok' => 0, 'jasa' => 0, 'lebih' => 0];
            $hasil[$no] = ['pokok' => $lama['pokok'] + self::sen((string) $pokok), 'jasa' => $lama['jasa'] + self::sen((string) $jasa), 'lebih' => $lama['lebih'] + self::sen((string) $lebih)];
        };

        if ($setelah === null || $setelah < self::BATAS_KARTU) {
            $pk = "CASE WHEN id_peminjam IN (1, 2, 3) AND tgl >= '2003-01-01' THEN 1 ELSE 0 END";
            DB::table('angsuranpinjaman')->where('tgl', '>=', '1990-01-01')->where('tgl', '<=', min($sampai ?? self::BATAS_KARTU, self::BATAS_KARTU))
                ->when($setelah, fn ($q, $v) => $q->where('tgl', '>', $v))
                ->groupBy('id_peminjam', 'pk')->selectRaw("id_peminjam, {$pk} as pk, SUM(pokok) as pokok, SUM(jasa) as jasa")->get()
                ->each(fn ($b) => $tambah(Angsuran::nomorKontrak($b->id_peminjam, (bool) $b->pk), $b->pokok, $b->jasa, '0'));
        }

        DB::table('jurnal')->whereNotNull('nokontrak')->where('dikecualikan', 0)->where('jenis', '!=', 'Penyaluran')
            ->where('tanggal', '>', max($setelah ?? self::BATAS_KARTU, self::BATAS_KARTU))->when($sampai, fn ($q, $v) => $q->where('tanggal', '<=', $v))
            ->groupBy('nokontrak')
            ->selectRaw("nokontrak, SUM(CASE WHEN id_akun LIKE '10106%' OR id_akun LIKE '10304%' THEN pengeluaran - pemasukan ELSE 0 END) as pokok,
                SUM(CASE WHEN id_akun LIKE '40301%' THEN pengeluaran - pemasukan ELSE 0 END) as jasa,
                SUM(CASE WHEN id_akun = '201040000' THEN pengeluaran - pemasukan ELSE 0 END) as lebih")
            ->get()->each(fn ($b) => $tambah(str_replace('/', '-', $b->nokontrak), $b->pokok, $b->jasa, $b->lebih));

        return $hasil;
    }

    /**
     * Angsuran yang sudah masuk per kontrak s.d. tanggal (sen). Bila tidak ada setoran setelah tanggal itu dipakai
     * saldo di tabel mitra; bila ada, dihitung dari riwayat setoran sampai tanggal itu.
     *
     * @param  iterable<int, Mitra>  $daftar
     * "baru" = sudah ada transaksi yang diinput di aplikasi ini, jadi posisinya dihitung sistem (bukan angka PKBL).
     *
     * @return array<int, array{pokok:int, jasa:int, lebih:int, disalurkan:bool, baru:bool}> kunci = id mitra
     */
    public static function mutasiKontrak(string $tanggal, iterable $daftar): array
    {
        $daftar = collect($daftar);
        $setelah = array_filter(self::setoran($tanggal, null), fn ($s) => $s['pokok'] || $s['jasa'] || $s['lebih']);
        $kosongDiMitra = fn (Mitra $k) => $k->status === 'Lunas' && $k->angpokok < $k->pinjpokok; // LUNAS, tetapi angsurannya hanya ada di kartu
        $sampai = $daftar->contains(fn ($k) => isset($setelah[$k->no_kontrak]) || $kosongDiMitra($k)) ? self::setoran(null, $tanggal) : [];
        $salur = DB::table('penyaluran_dana')->join('mitra', 'mitra.id', '=', 'penyaluran_dana.id_mitra')
            ->whereRaw('COALESCE(penyaluran_dana.tanggal, mitra.tglkontrak) <= ?', [$tanggal]) // tanggal penyaluran data lama tidak tercatat
            ->where(fn ($q) => $q->whereNotNull('penyaluran_dana.id_transaksi')->orWhere('penyaluran_dana.keterangan', 'Data lama')) // penyaluran baru dihitung setelah dijurnal
            ->when($daftar->count() < 500, fn ($q) => $q->whereIn('penyaluran_dana.id_mitra', $daftar->pluck('id')))->pluck('penyaluran_dana.id', 'penyaluran_dana.id_mitra');
        $nol = ['pokok' => 0, 'jasa' => 0, 'lebih' => 0];
        $baru = self::transaksiBaru()->distinct()->pluck('nokontrak', 'nokontrak');

        return $daftar->mapWithKeys(function (Mitra $k) use ($setelah, $sampai, $salur, $kosongDiMitra, $nol, $baru) {
            $riwayat = isset($setelah[$k->no_kontrak]) || $kosongDiMitra($k);

            return [$k->id => ($riwayat ? ($sampai[$k->no_kontrak] ?? $nol) : [
                'pokok' => self::sen($k->angpokok), 'jasa' => self::sen($k->angjasa), 'lebih' => self::sen($k->kelebihanAngsuran),
            ]) + ['disalurkan' => isset($salur[$k->id]), 'baru' => isset($baru[$k->nokontrak])]];
        })->all();
    }

    /** Transaksi kontrak yang diinput di aplikasi ini (input terakhir data PKBL: 3 Juli 2024). */
    private static function transaksiBaru(): \Illuminate\Database\Query\Builder
    {
        return DB::table('jurnal')->whereNotNull('nokontrak')->where('jenis', '!=', 'Penyaluran')->where('tglUpdate', '>', '2024-07-31');
    }

    /**
     * Posisi satu kontrak pada tanggal tertentu (semua nilai dalam sen).
     *
     * Data lama PKBL (kontrak lama tanpa transaksi baru) mulai 30 Juni 2024 memakai kolektibilitas dan saldo dari tabel mitra
     * apa adanya; tunggakan dan telat, yang tidak ada di PKBL, berhenti dihitung di tanggal itu. Yang dihitung sampai hari ini
     * hanya kontrak yang dibuat atau dicicil di aplikasi ini.
     *
     * @param  array{pokok:int, jasa:int, lebih:int, disalurkan:bool}|null  $mutasi
     * @return array<string, mixed>
     */
    public static function posisi(Mitra $kontrak, string $tanggal, ?array $mutasi = null): array
    {
        if ($mutasi === null) {
            $kontrak = $kontrak->exists ? $kontrak->fresh() : $kontrak; // saldo di tabel mitra bisa sudah berubah
            $mutasi = self::mutasiKontrak($tanggal, [$kontrak])[$kontrak->id];
        }

        $pinjaman = self::sen($kontrak->pinjpokok);
        $jasa = self::sen($kontrak->jasa_ditagih);
        $disalurkan = $mutasi['disalurkan'];

        $angsuranPokok = $disalurkan ? $mutasi['pokok'] : 0;
        $saldoPokok = $disalurkan ? $pinjaman - $angsuranPokok : 0;
        $angsuranJasa = $disalurkan ? $mutasi['jasa'] : 0;
        $saldoJasa = $disalurkan ? max(0, $jasa - $angsuranJasa) : 0;
        $dibayar = $angsuranPokok + $angsuranJasa;

        $kewajiban = 0;
        $bulanTunggak = 0;
        $telat = 0;
        $kumulatif = 0;
        $dariPkbl = $disalurkan && ! ($mutasi['baru'] ?? false) && $tanggal >= Mitra::AKHIR_PKBL && $kontrak->dataLama();
        $hariIni = Carbon::parse($dariPkbl ? Mitra::AKHIR_PKBL : $tanggal);
        $lunas = $disalurkan && $saldoPokok <= 0 && $saldoJasa <= 0;

        if ($disalurkan && ! $lunas) {
            foreach (self::jadwal($kontrak) as $angsuran) {
                $kumulatif += $angsuran['pokok'] + $angsuran['jasa'];
                $jatuhTempo = $angsuran['jatuh_tempo'];
                if ($jatuhTempo->lte($hariIni)) {
                    $kewajiban = $kumulatif;
                    if ($kumulatif > $dibayar) {
                        $bulanTunggak++;
                    }
                }
                if ($telat === 0 && $kumulatif > $dibayar && $jatuhTempo->lt($hariIni)) {
                    $telat = (int) $jatuhTempo->diffInDays($hariIni);
                }
            }
        }

        $kolektibilitas = match (true) {
            ! $disalurkan => 'Belum Disalurkan',
            $lunas => 'Lunas',
            default => self::kolektibilitas($telat),
        };
        $hitungan = ['angsuran_pokok' => $angsuranPokok, 'angsuran_jasa' => $angsuranJasa, 'angsuran_jumlah' => $dibayar];
        $tunggakan = max(0, $kewajiban - $dibayar);

        if ($dariPkbl) {
            $jasa = self::sen($kontrak->pinjjasa);
            [$angsuranPokok, $angsuranJasa] = [self::sen($kontrak->angpokok), self::sen($kontrak->angjasa)];
            [$saldoPokok, $saldoJasa] = [self::sen($kontrak->saldopokok), self::sen($kontrak->saldojasa)];
            $dibayar = $angsuranPokok + $angsuranJasa;
            $kolektibilitas = ucwords(strtolower(trim((string) $kontrak->kolektibilitas)));
            if ($kolektibilitas === 'Lunas') {
                $lunas = true;
                $kewajiban = $tunggakan = $bulanTunggak = $telat = 0;
            }
        }

        return [
            'pinjaman_pokok' => $pinjaman,
            'pinjaman_jasa' => $jasa,
            'pinjaman_jumlah' => $pinjaman + $jasa,
            'angsuran_pokok' => $angsuranPokok,
            'angsuran_jasa' => $angsuranJasa,
            'angsuran_jumlah' => $dibayar,
            'saldo_pokok' => $saldoPokok,
            'saldo_jasa' => $saldoJasa,
            'saldo_jumlah' => $dariPkbl ? self::sen($kontrak->saldojumlah) : $saldoPokok + $saldoJasa,
            'kewajiban' => $kewajiban,
            'tunggakan' => $tunggakan,
            'bulan_tunggak' => $bulanTunggak,
            'telat' => $telat,
            'kolektibilitas' => $kolektibilitas,
            'lebih_bayar' => $mutasi['lebih'],
            'disalurkan' => $disalurkan,
            'lunas' => $lunas,
            'dari_pkbl' => $dariPkbl,
            'per_tanggal' => $hariIni->toDateString(),
            'hitungan' => $hitungan, // angsuran menurut riwayat kartu dan jurnal
        ];
    }

    /**
     * Isi kartu piutang satu kontrak: posisi, jadwal dengan status per angsuran,
     * riwayat transaksi dari jurnal, angsuran berikutnya, dan progres pelunasan.
     *
     * @return array<string, mixed>
     */
    public static function kartuPiutang(Mitra $kontrak, string $tanggal): array
    {
        $kontrak = $kontrak->fresh($kontrak->getRelations() ? array_keys($kontrak->getRelations()) : []) ?? $kontrak;
        $posisi = self::posisi($kontrak, $tanggal);
        $hariIni = Carbon::parse($posisi['per_tanggal']);

        $sisaBayar = $posisi['hitungan']['angsuran_jumlah'];
        $berikutnya = null;
        $lunasKe = 0;
        $jadwal = [];
        foreach (self::jadwal($kontrak) as $a) {
            $tagihan = $a['pokok'] + $a['jasa'];
            $terbayar = min($sisaBayar, $tagihan);
            $sisaBayar -= $terbayar;
            $status = match (true) {
                $terbayar >= $tagihan => 'Lunas',
                $posisi['dari_pkbl'] && $a['jatuh_tempo']->gte($hariIni) && $a['jatuh_tempo']->lt(Carbon::parse($tanggal)) => 'Tidak tercatat',
                $a['jatuh_tempo']->lt($hariIni) => $terbayar > 0 ? 'Sebagian' : 'Tertunggak',
                $berikutnya === null => 'Jatuh tempo berikutnya',
                default => 'Belum jatuh tempo',
            };
            if ($status === 'Lunas') {
                $lunasKe = $a['ke'];
            }
            if ($berikutnya === null && $status !== 'Lunas' && $posisi['disalurkan']) {
                $berikutnya = $a + ['sisa' => $tagihan - $terbayar];
            }
            $jadwal[] = $a + ['terbayar' => $terbayar, 'status' => $posisi['disalurkan'] ? $status : 'Belum disalurkan'];
        }

<<<<<<< HEAD
        $riwayat = self::riwayatKontrak($kontrak, $tanggal, array_merge($posisi, $posisi['hitungan']));
=======
        $saldoPokok = 0;
        $saldoJasa = self::sen($kontrak->jasa) - self::sen($kontrak->jasa_dibayar_awal);
        $riwayat = Jurnal::query()->where('no_kontrak', $kontrak->no_kontrak)->where('tanggal', '<=', $tanggal)
            ->with('detail')->orderBy('tanggal')->orderBy('id')->get()
            ->map(function (Jurnal $j) use ($akunPiutang, $akun, &$saldoPokok, &$saldoJasa) {
                $piutang = $j->detail->whereIn('kode_akun', $akunPiutang);
                // Jurnal cicilan (termasuk pembalik koreksi) hanya mengurangi/menambah pembayaran, bukan pinjaman baru
                $cicilan = $j->jenis === 'Angsuran';
                $tambahPokok = $cicilan ? 0 : $piutang->sum(fn ($d) => self::sen($d->debet));
                $bayarPokok = $cicilan ? $piutang->sum(fn ($d) => self::sen($d->kredit) - self::sen($d->debet)) : $piutang->sum(fn ($d) => self::sen($d->kredit));
                $bayarJasa = $j->detail->where('kode_akun', $akun['pendapatan_jasa'])->sum(fn ($d) => self::sen($d->kredit) - self::sen($d->debet));
                $lebih = $j->detail->where('kode_akun', $akun['lebih_bayar'])->sum(fn ($d) => self::sen($d->kredit) - self::sen($d->debet));
                $saldoPokok += $tambahPokok - $bayarPokok;
                $saldoJasa -= $bayarJasa;
                $rekening = $cicilan
                    ? $j->detail->first(fn ($d) => in_array($d->kode_akun, [$akun['kas'], $akun['bank_mandiri'], $akun['bank_bri']], true))?->kode_akun
                    : $j->detail->first(fn ($d) => self::sen($d->debet) > 0 && ! in_array($d->kode_akun, $akunPiutang, true))?->kode_akun;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

        $pinjaman = self::sen($kontrak->pinjpokok);

        return [
            'kontrak' => $kontrak,
            'posisi' => $posisi,
            'jadwal' => $jadwal,
            'riwayat' => $riwayat,
            'berikutnya' => $berikutnya,
            'lunas_ke' => $lunasKe,
            'persen_lunas' => $pinjaman > 0 ? (int) floor($posisi['angsuran_pokok'] / $pinjaman * 100) : 0,
            'jatuh_tempo_akhir' => self::jatuhTempoAkhir($kontrak),
        ];
    }

    /**
     * Riwayat satu kontrak: pencairan pinjaman, cicilan di kartu PKBL, lalu cicilan di jurnal.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function riwayatKontrak(Mitra $kontrak, string $tanggal, array $posisi): Collection
    {
        $no = $kontrak->no_kontrak;
        $baris = collect();
        $buat = fn (?\Carbon\CarbonInterface $tgl, ?string $bukti, string $jenis, ?string $ket, int $salur, int $pokok, int $jasa, int $lebih, ?string $rekening) => [
            'jurnal' => (object) ['tanggal' => $tgl, 'nobukti' => $bukti, 'jenis' => $jenis, 'keterangan' => $ket],
            'tambah_pokok' => $salur, 'bayar_pokok' => $pokok, 'bayar_jasa' => $jasa, 'lebih' => $lebih, 'rekening' => $rekening,
        ];

        $penyaluran = $kontrak->penyaluran()->with('jurnal')->first();
        if ($penyaluran && ($penyaluran->tanggal ?? $kontrak->tglkontrak)->toDateString() <= $tanggal) {
            $baris->push($buat($penyaluran->tanggal?->copy(), $penyaluran->jurnal?->nobukti, 'Penyaluran', null, self::sen($kontrak->pinjpokok), 0, 0, 0, $penyaluran->rekening_sumber));
        }

        $pk = str_ends_with($no, '-PK');
        $id = (int) str_replace('-PK', '', $no);
        Angsuran::query()->where('id_peminjam', $id)->where('tgl', '>=', $pk ? '2003-01-01' : '1990-01-01')
            ->when(! $pk && in_array($id, [1, 2, 3], true), fn ($q) => $q->where('tgl', '<', '2003-01-01'))
            ->where('tgl', '<=', min($tanggal, self::BATAS_KARTU))->where(fn ($q) => $q->where('pokok', '!=', 0)->orWhere('jasa', '!=', 0))
            ->orderBy('tgl')->orderBy('id')->get()
            ->each(fn (Angsuran $a) => $baris->push($buat($a->tgl, trim($a->nobukti, ' -') ?: null, $a->pokok < 0 || $a->jasa < 0 ? 'Koreksi' : 'Angsuran', trim($a->ket),
                0, $a->pokok * 100, $a->jasa * 100, 0, (string) $a->korek)));

        Jurnal::query()->where('nokontrak', $kontrak->nokontrak)->where('jenis', '!=', 'Penyaluran')
            ->where('tanggal', '>', self::BATAS_KARTU)->where('tanggal', '<=', $tanggal)
            ->with('detail')->orderBy('tanggal')->orderBy('id_opex')->get()
            ->each(function (Jurnal $j) use ($baris, $buat) {
                $b = self::bagianJurnal($j);
                $kas = $j->detail->first(fn ($d) => str_starts_with($d->id_akun, '10101'))?->id_akun;
                $baris->push($buat($j->tanggal, $j->nobukti, $j->jenis, $j->keterangan, 0, $b['pokok'], $b['jasa'], $b['lebih'], $kas));
            });

        // Sebagian kecil data mitra lama tidak sama dengan jumlah kartunya: selisihnya ditampilkan, tidak disembunyikan
        $sisaPokok = $posisi['angsuran_pokok'] - $baris->sum('bayar_pokok');
        $sisaJasa = $posisi['angsuran_jasa'] - $baris->sum('bayar_jasa');
        if ($posisi['disalurkan'] && ($sisaPokok || $sisaJasa) && $baris->isNotEmpty()) {
            $baris->push($buat(null, null, 'Selisih data lama', 'angsuran di data mitra tidak sama dengan jumlah kartu', 0, $sisaPokok, $sisaJasa, 0, null));
        }

        $saldoPokok = 0;
        $saldoJasa = self::sen($kontrak->jasa_ditagih);

        return $baris->map(function ($r) use (&$saldoPokok, &$saldoJasa) {
            $saldoPokok += $r['tambah_pokok'] - $r['bayar_pokok'];
            $saldoJasa -= $r['bayar_jasa'];

            return $r + ['saldo_pokok' => $saldoPokok, 'saldo_jasa' => max(0, $saldoJasa)];
        })->values();
    }

    /** Pembagian satu jurnal: pokok, jasa, kelebihan bayar, dan uang yang masuk kas/bank (sen). */
    public static function bagianJurnal(Jurnal $j): array
    {
        $jumlah = fn (array $induk) => $j->detail->filter(fn ($d) => in_array($d->induk, $induk, true))->sum(fn ($d) => self::sen($d->pengeluaran) - self::sen($d->pemasukan));
        $akun = config('tjsl.akun');

        return [
            'jumlah' => $j->detail->filter(fn ($d) => str_starts_with($d->id_akun, '10101'))->sum(fn ($d) => self::sen($d->pemasukan) - self::sen($d->pengeluaran)),
            'pokok' => $jumlah([$akun['piutang'], $akun['piutang_bermasalah']]),
            'jasa' => $jumlah([$akun['pendapatan_jasa']]),
            'lebih' => $jumlah([$akun['lebih_bayar']]),
        ];
    }

    /**
     * Daftar cicilan yang diterima pada rentang tanggal: kartu cicilan PKBL s.d. April 2022, jurnal angsuran setelahnya.
     * Koreksi (angka minus) dan cicilan yang kontraknya tidak ada di tabel mitra ikut tampil, supaya jumlahnya sama dengan PKBL.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function daftarCicilan(string $dari, string $sampai, ?string $cari = null): Collection
    {
        $hasil = collect();
        $isi = fn (Carbon $tgl, ?string $bukti, ?string $no, ?Mitra $m, array $b, ?string $oleh, ?Jurnal $j, mixed $korek, ?string $ket, mixed $waktu) => [
            'tanggal' => $tgl, 'no_bukti' => $bukti, 'no_kontrak' => $no, 'nama' => $m?->nama_peminjam, 'wilayah' => $m?->kabupaten,
            'pokok' => $b['pokok'], 'jasa' => $b['jasa'], 'lebih' => $b['lebih'], 'jumlah' => $b['pokok'] + $b['jasa'] + $b['lebih'], 'dicatat' => $oleh, 'jurnal' => $j,
            'korek' => Akun::rekening($korek), 'ket' => trim((string) $ket, ' -'), 'waktu' => $waktu,
        ];
        $dicari = $cari ? Mitra::query()->cari($cari)->get(['id', 'nokontrak'])->map(fn ($m) => $m->no_kontrak)->all() : null;

        if ($dari <= self::BATAS_KARTU) {
            $kartu = Angsuran::query()->whereBetween('tgl', [$dari, min($sampai, self::BATAS_KARTU)])
                ->where(fn ($q) => $q->where('pokok', '!=', 0)->orWhere('jasa', '!=', 0))->when($dicari !== null, fn ($q) => $q->whereIn('id_peminjam', array_map(fn ($n) => (int) $n, $dicari)))
                ->orderBy('tgl')->orderBy('id')->get();
            $nomor = fn (Angsuran $a) => Angsuran::nomorKontrak($a->id_peminjam, in_array($a->id_peminjam, [1, 2, 3]) && $a->tgl->year >= 2003);
            $mitra = $kartu->map($nomor)->unique()->chunk(1000)->flatMap(fn ($c) => Mitra::query()->bernomor($c)->get())->keyBy('no_kontrak');
            $jurnal = Jurnal::query()->whereIn('nobukti', $kartu->pluck('nobukti')->filter(fn ($n) => str_starts_with($n, 'BKM-'))->unique())->get()->keyBy('nobukti');
            foreach ($kartu as $a) {
                $no = $nomor($a);
                if ($dicari === null || in_array($no, $dicari, true)) {
                    $hasil->push($isi($a->tgl, trim($a->nobukti, ' -') ?: null, $no, $mitra[$no] ?? null, ['pokok' => $a->pokok * 100, 'jasa' => $a->jasa * 100, 'lebih' => 0], trim($a->updated) ?: null, $jurnal[$a->nobukti] ?? null, $a->korek, $a->ket, ($jurnal[$a->nobukti] ?? null)?->tglUpdate ?? $a->tglUpdate?->toDateString()));
                }
            }
        }
        if ($sampai > self::BATAS_KARTU) {
            Jurnal::query()->where('jenis', 'Angsuran')->where('tanggal', '>', self::BATAS_KARTU)->whereBetween('tanggal', [$dari, $sampai])
                ->when($cari, fn ($q, $v) => $q->whereHas('kontrak', fn ($k) => $k->cari($v)))
                ->with(['detail', 'kontrak'])->orderBy('tanggal')->orderBy('id_opex')->get()
                ->each(fn (Jurnal $j) => $hasil->push($isi($j->tanggal, $j->nobukti, $j->no_kontrak, $j->kontrak, self::bagianJurnal($j), trim($j->updated) ?: null, $j, self::rekeningJurnal($j), $j->keterangan, $j->tglUpdate)));
        }

        return $hasil;
    }

    /** Tanggal terakhir yang ada jurnalnya: periode awal menu saat dibuka, supaya tidak tampil kosong. */
    public static function tanggalData(): Carbon
    {
        $akhir = DB::table('jurnal')->where('dikecualikan', 0)->where('tanggal', '<=', now()->toDateString())->max('tanggal');

        return Carbon::parse($akhir ?? now()->toDateString());
    }

    /** Kategori kolektibilitas menurut hari keterlambatan (lihat config/tjsl.php). */
    public static function kolektibilitas(int $hariTelat): string
    {
        foreach (config('tjsl.kolektibilitas') as $nama => $aturan) {
            if ($aturan['sampai_hari'] === null || $hariTelat <= $aturan['sampai_hari']) {
                return $nama;
            }
        }

        return 'Macet';
    }

    /**
     * Daftar kontrak beserta posisinya. Filter: cari, provinsi, kabupaten, sektor, tahun, kolektibilitas, status.
     *
     * @param  array<string, mixed>  $filter
     * @return Collection<int, array{kontrak:Mitra, posisi:array<string, mixed>}>
     */
    public static function daftarPosisi(string $tanggal, array $filter = []): Collection
    {
        $daftarKontrak = Mitra::query()
            ->cari($filter['cari'] ?? null)
            ->wilayah($filter['provinsi'] ?? null, $filter['kabupaten'] ?? null)
            ->sektor($filter['sektor'] ?? null)
            ->when($filter['tahun'] ?? null, fn ($q, $v) => $q->whereYear('tglkontrak', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->status($v))
            // Hanya kontrak yang posisinya masih berjalan: kontrak baru, atau kontrak lama yang sudah ada transaksi baru
            ->when($filter['selain_pkbl'] ?? false, fn ($q) => $q->where(fn ($w) => $w->whereNotNull('mitra.id_proposal')->orWhere('mitra.tglkontrak', '>', Mitra::AKHIR_PKBL)
                ->orWhereIn('mitra.nokontrak', self::transaksiBaru()->distinct()->select('nokontrak'))))
            // Kontrak yang sudah dihapusbukukan tidak ikut kolektibilitas, tunggakan, dan kinerja
            ->unless($filter['termasuk_hapus_buku'] ?? false, fn ($q) => $q->whereRaw(Mitra::SQL_STATUS." != 'Hapus Buku'"))
            ->orderBy('nokontrak')
            ->get();

        $mutasi = self::mutasiKontrak($tanggal, $daftarKontrak);

        return $daftarKontrak
            ->map(fn (Mitra $k) => ['kontrak' => $k, 'posisi' => self::posisi($k, $tanggal, $mutasi[$k->id])])
            ->when($filter['kolektibilitas'] ?? null, fn ($c, $v) => $c->filter(fn ($b) => $b['posisi']['kolektibilitas'] === $v))
            ->values();
    }

    /**
     * Pembagian uang cicilan: jasa yang sudah jatuh tempo -> pokok yang sudah jatuh tempo
     * -> angsuran berikutnya (jasa lalu pokok) -> sisanya kelebihan bayar.
     *
     * @return array{pokok:int, jasa:int, lebih:int}
     */
    public static function bagiCicilan(Mitra $kontrak, int $jumlah, string $tanggal): array
    {
        $posisi = self::posisi($kontrak, $tanggal);
        if (! $posisi['disalurkan']) {
            throw ValidationException::withMessages(['no_kontrak' => "Kontrak {$kontrak->no_kontrak} belum disalurkan, cicilan belum bisa dicatat."]);
        }

        // Sisa tagihan per angsuran setelah dikurangi pembayaran sebelumnya
        $sudahPokok = $posisi['angsuran_pokok'];
        $sudahJasa = $posisi['angsuran_jasa'];
        $hariIni = Carbon::parse($tanggal);
        $sisa = [];
        foreach (self::jadwal($kontrak) as $angsuran) {
            $bayarPokok = min($sudahPokok, $angsuran['pokok']);
            $bayarJasa = min($sudahJasa, $angsuran['jasa']);
            $sudahPokok -= $bayarPokok;
            $sudahJasa -= $bayarJasa;
            $sisa[] = [
                'jatuh_tempo' => $angsuran['jatuh_tempo']->lte($hariIni),
                'pokok' => $angsuran['pokok'] - $bayarPokok,
                'jasa' => $angsuran['jasa'] - $bayarJasa,
            ];
        }

        $uang = $jumlah;
        $hasil = ['pokok' => 0, 'jasa' => 0, 'lebih' => 0];
        $ambil = function (int &$tagihan) use (&$uang): int {
            $bayar = min($uang, $tagihan);
            $uang -= $bayar;
            $tagihan -= $bayar;

            return $bayar;
        };

        foreach ($sisa as &$s) {
            if ($s['jatuh_tempo']) {
                $hasil['jasa'] += $ambil($s['jasa']);
            }
        }
        foreach ($sisa as &$s) {
            if ($s['jatuh_tempo']) {
                $hasil['pokok'] += $ambil($s['pokok']);
            }
        }
        foreach ($sisa as &$s) {
            $hasil['jasa'] += $ambil($s['jasa']);
            $hasil['pokok'] += $ambil($s['pokok']);
        }
        unset($s);

        $hasil['lebih'] = $uang;

        return $hasil;
    }

    /* =========================================================
     |  JURNAL
     * ========================================================= */

    /** Kode akun yang dipakai mencatat: akun induk diarahkan ke akun sektor PKBL (pinjaman = sisi debet, angsuran = sisi kredit). */
    public static function akunPosting(string $kode, ?string $sektor, bool $debet): string
    {
        $n = array_search($sektor, config('tjsl.sektor'), true);
        $n = $n === false ? 8 : $n + 1;

        return match ($kode) {
            '101060000' => ($debet ? '1010601' : '1010602').'0'.$n,
            '103040000' => ($debet ? '1030401' : '1030402').'0'.$n,
            '101070000' => "101070{$n}00",
            '103050000' => "103050{$n}00",
            '411000000' => "4110{$n}0{$n}00",
            '404010000' => "40401010{$n}",
            default => $kode,
        };
    }

    /** Tabel jurnal PKBL memakai huruf Latin; tanda baca lain diganti padanannya supaya bisa disimpan. */
    private static function teksLatin(string $teks): string
    {
        $teks = strtr($teks, ['–' => '-', '—' => '-', '·' => '-', '→' => '->', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '…' => '...']);

        return (string) preg_replace('/[^\x{0000}-\x{00FF}]/u', '?', $teks);
    }

    /**
     * Tulis baris-baris satu jurnal. Baris pertama menjadi kepala jurnal (id_transaksi = id_opex baris itu).
     *
     * @param  array<string, mixed>  $isi  kolom yang sama untuk semua baris
     * @param  array<int, array{0:string, 1:int, 2:int}>  $baris
     */
    private static function tulisBaris(array $isi, array $baris, ?int $idTransaksi = null): Jurnal
    {
        $nama = Akun::query()->whereIn('korek', array_column($baris, 0))->pluck('deskripsiAkun', 'korek');
        $referensi = $isi['referensi'] ?? null;
        foreach (array_values($baris) as $i => [$kode, $debet, $kredit]) {
            $kolom = ['referensi' => $i === 0 ? $referensi : null, 'id_akun' => $kode, 'pemasukan' => self::desimal($debet), 'pengeluaran' => self::desimal($kredit),
                'deskripsi' => trim((string) ($nama[$kode] ?? '')), 'tglUpdate' => now()->toDateTimeString()] + $isi;
            if ($i === 0 && $idTransaksi) {
                DB::table('jurnal')->where('id_opex', $idTransaksi)->update($kolom);

                continue;
            }
            $id = DB::table('jurnal')->insertGetId($kolom + ['id_transaksi' => $idTransaksi ?? 0, 'tot_pemasukan' => 0, 'tot_pengeluaran' => 0, 'tampil' => 0, 'dikecualikan' => 0], 'id_opex');
            if ($idTransaksi === null) {
                $idTransaksi = $id;
                DB::table('jurnal')->where('id_opex', $id)->update(['id_transaksi' => $id]);
            }
        }

        return Jurnal::query()->with('detail')->findOrFail($idTransaksi);
    }

    /**
     * Jurnal bernomor kontrak langsung memperbarui saldo di tabel mitra dan kartu cicilan (angsuranpinjaman).
     * $arah 1 = catat, -1 = batalkan (dipakai saat cicilan dikoreksi).
     */
    private static function terapkanKeMitra(Jurnal $jurnal, ?Mitra $kontrak, int $arah): void
    {
        if (! $kontrak || $jurnal->jenis === 'Penyaluran') {
            return;
        }
        $b = self::bagianJurnal($jurnal);
        if (! $b['pokok'] && ! $b['jasa'] && ! $b['lebih']) {
            return;
        }
        if ($b['pokok'] % 100 || $b['jasa'] % 100 || $b['lebih'] % 100) {
            throw ValidationException::withMessages(['jumlah' => 'Nilai untuk kontrak harus rupiah bulat, tanpa sen.']);
        }
        [$pokok, $jasa, $lebih] = [intdiv($b['pokok'], 100), intdiv($b['jasa'], 100), intdiv($b['lebih'], 100)];

        $m = Mitra::query()->lockForUpdate()->findOrFail($kontrak->id);
        $m->angpokok = (int) $m->angpokok + $arah * $pokok;
        $m->angjasa = (int) $m->angjasa + $arah * $jasa;
        $m->kelebihanAngsuran = (int) $m->kelebihanAngsuran + $arah * $lebih;
        $tanggal = $jurnal->tanggal;
        $id = (int) str_replace('-PK', '', $m->no_kontrak);
        if ($arah > 0) {
            if ($m->tglcicilanterakhir === null || $tanggal->gt($m->tglcicilanterakhir)) {
                $m->tglcicilanterakhir = $tanggal;
            }
            $m->save();
            $kas = $jurnal->detail->first(fn ($d) => str_starts_with($d->id_akun, '10101'))?->id_akun;
            Angsuran::create(['tgl' => $tanggal, 'ket' => $jurnal->keterangan, 'pokok' => $pokok, 'jasa' => $jasa, 'jumlah' => $pokok + $jasa, 'saldo' => (int) $m->saldojumlah,
                'id_peminjam' => $id, 'korek' => (int) $kas, 'kolektibilitaskartu' => $m->kolektibilitas, 'updated' => $jurnal->updated, 'tglUpdate' => now(), 'nobukti' => $jurnal->nobukti]);

            return;
        }
        $kartu = Angsuran::query()->where('nobukti', $jurnal->nobukti)->where('id_peminjam', $id);
        // Cicilan baru satu-satunya dibatalkan: kolektibilitas PKBL sebelum cicilan itu dikembalikan
        if ($m->dataLama() && ! self::transaksiBaru()->where('nokontrak', $m->nokontrak)->where('id_transaksi', '!=', $jurnal->id_opex)->exists()
            && ($asal = $kartu->clone()->value('kolektibilitaskartu'))) {
            $m->kolektibilitas = $asal;
        }
        $kartu->delete();
        if ($m->tglcicilanterakhir?->equalTo($tanggal)) {
            $m->tglcicilanterakhir = max(
                Angsuran::query()->where('id_peminjam', $id)->where('tgl', '<=', self::BATAS_KARTU)->max('tgl'),
                Jurnal::query()->where('nokontrak', $m->nokontrak)->where('jenis', '!=', 'Penyaluran')->where('id_opex', '!=', $jurnal->id_opex)->max('tanggal'),
            );
        }
        $m->save();
    }

    /**
     * Keluarkan cicilan dari saldo mitra dan kartu sebelum dihitung ulang. Hanya untuk cicilan yang dibuat di sistem ini.
     * Kepala jurnal dipertahankan (nomor bukti tetap), nilainya dinolkan.
     */
    public static function lepasCicilan(Jurnal $jurnal): void
    {
        if (! $jurnal->bolehDiubah()) {
            throw ValidationException::withMessages(['no_kontrak' => 'Cicilan dari data lama tidak bisa diubah. Koreksi lewat Entry Jurnal.']);
        }
        self::terapkanKeMitra($jurnal->load('detail'), $jurnal->kontrak, -1);
        DB::table('jurnal')->where('id_transaksi', $jurnal->id_opex)->where('id_opex', '!=', $jurnal->id_opex)->delete();
        DB::table('jurnal')->where('id_opex', $jurnal->id_opex)->update(['pemasukan' => 0, 'pengeluaran' => 0, 'nokontrak' => null]);
    }

    /** Akun kas/bank yang didebet pada satu jurnal cicilan. */
    public static function rekeningJurnal(Jurnal $jurnal): ?string
    {
        return $jurnal->detail->first(fn ($d) => str_starts_with($d->id_akun, '10101') && self::sen($d->pemasukan) > 0)?->id_akun;
    }

    /** Waktu entry dari server (jurnal.tglUpdate), mis. "28 Des 2026, 14:35 WIB". Data lama yang jamnya tidak tercatat hanya tanggal. */
    public static function waktuEntry(mixed $waktu, bool $jam = true): string
    {
        $teks = trim((string) $waktu);
        if ($teks === '' || $teks < '1990-01-01') {
            return '–';
        }
        $waktu = Carbon::parse($teks);

        return self::tanggal($waktu).($jam && $waktu->format('H:i:s') !== '00:00:00' ? ', '.$waktu->format('H:i').' WIB' : '');
    }

    /** Waktu entry dan nama penginput, mis. "28 Des 2026, 14:35 WIB oleh ops01". */
    public static function dientry(mixed $waktu, ?string $oleh): string
    {
        $waktu = self::waktuEntry($waktu);
        $oleh = trim((string) $oleh);

        return $waktu === '–' ? ($oleh ?: '–') : $waktu.($oleh ? ' oleh '.$oleh : '');
    }

    /** Nama bulan cicilan menurut jadwal kontrak, mis. "November 2026". Null bila angsuran_ke kosong. */
    public static function bulanCicilan(?Mitra $kontrak, mixed $ke, string $format = 'F Y'): ?string
    {
        $a = $kontrak && $ke ? collect(self::jadwal($kontrak))->firstWhere('ke', (int) $ke) : null;

        return $a ? self::tanggal($a['jatuh_tempo'], $format) : null;
    }

    /** Nomor bukti: BKM (angsuran), BKK (penyaluran), BM (lainnya) + YYYYMM + urut 4 digit. */
    public static function nomorBukti(string $jenis, string $tanggal): string
    {
        $awalan = match ($jenis) {
            'Angsuran' => 'BKM',
            'Penyaluran' => 'BKK',
            default => 'BM',
        }.'-'.Carbon::parse($tanggal)->format('Ym').'-';

        $terakhir = DB::table('jurnal')->where('nobukti', 'like', $awalan.'%')->lockForUpdate()->max('nobukti');
        $urut = $terakhir ? (int) substr($terakhir, -4) + 1 : 1;

        return $awalan.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Simpan jurnal seimbang. Bila referensi sudah pernah dipakai, jurnal lama dikembalikan
     * (tidak dobel walau tombol ditekan dua kali).
     *
     * @param  array{tanggal:string, jenis:string, keterangan:string, no_kontrak?:?string, referensi?:?string, otomatis?:bool}  $kepala
     * @param  array<int, array{0:string, 1:int, 2:int}>  $baris  [kode_akun, debet_sen, kredit_sen]
     */
    public static function simpanJurnal(array $kepala, array $baris, ?User $pengguna = null): Jurnal
    {
        $baris = array_values(array_filter($baris, fn ($b) => $b[1] !== 0 || $b[2] !== 0));
        // Akun yang dipecah per sektor (piutang, penyisihan, ...): dicatat ke akun sektor mitranya
        $kontrak = Mitra::nomor($kepala['no_kontrak'] ?? null);
        $sektor = $kontrak?->sektor ?? $kepala['sektor'] ?? null;
        $baris = array_map(fn ($b) => [self::akunPosting($b[0], $sektor, $b[1] !== 0), $b[1], $b[2]], $baris);
        $totalDebet = array_sum(array_column($baris, 1));
        $totalKredit = array_sum(array_column($baris, 2));

        if (count($baris) < 2) {
            throw ValidationException::withMessages(['baris' => 'Jurnal minimal dua baris.']);
        }
        foreach ($baris as [$kode, $debet, $kredit]) {
            if ($debet < 0 || $kredit < 0 || ($debet > 0 && $kredit > 0)) {
                throw ValidationException::withMessages(['baris' => "Baris akun {$kode} harus diisi debet atau kredit saja, tidak boleh negatif."]);
            }
        }
        if ($totalDebet !== $totalKredit || $totalDebet === 0) {
            throw ValidationException::withMessages(['baris' => 'Jurnal tidak seimbang: debet '.self::rupiah($totalDebet).', kredit '.self::rupiah($totalKredit).'.']);
        }
        $akunAda = Akun::query()->aktif()->whereIn('korek', array_column($baris, 0))->pluck('korek')->all();
        $akunSalah = array_diff(array_unique(array_column($baris, 0)), $akunAda);
        if ($akunSalah !== []) {
            throw ValidationException::withMessages(['baris' => 'Akun tidak dikenal atau nonaktif: '.implode(', ', $akunSalah).'.']);
        }

        return DB::transaction(function () use ($kepala, $baris, $pengguna, $kontrak) {
            $referensi = $kepala['referensi'] ?? null;
            if ($referensi !== null) {
                $lama = Jurnal::query()->where('referensi', $referensi)->lockForUpdate()->first();
                if ($lama) {
                    return $lama;
                }
            }

            $isi = [
                'nobukti' => self::nomorBukti($kepala['jenis'], $kepala['tanggal']),
                'tanggal' => $kepala['tanggal'],
                'jenis' => $kepala['jenis'],
                'nokontrak' => $kontrak?->nokontrak,
                'keterangan' => self::teksLatin($kepala['keterangan']),
                'otomatis' => $kepala['otomatis'] ?? false,
                'referensi' => $referensi,
<<<<<<< HEAD
                'updated' => (string) $pengguna?->username,
            ];
            $jurnal = self::tulisBaris($isi, $baris);
            self::terapkanKeMitra($jurnal, $kontrak, 1);
=======
                'dibuat_oleh' => $pengguna?->id,
                // Kolom khusus cicilan (Entry Cicilan): nomor angsuran, jenis bayar, cicilan yang dikoreksi, no. referensi bank
                ...array_intersect_key($kepala, array_flip(['no_angsuran', 'bayar', 'id_koreksi', 'no_referensi'])),
            ]);

            foreach ($baris as [$kode, $debet, $kredit]) {
                $jurnal->detail()->create([
                    'kode_akun' => $kode,
                    'debet' => self::desimal($debet),
                    'kredit' => self::desimal($kredit),
                ]);
            }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

            return $jurnal;
        });
    }

    /**
     * Catat cicilan: langsung membuat jurnal angsuran sehingga kartu piutang dan laporan
     * langsung berubah (tidak menunggu akhir bulan).
     *
     * @param  array{pokok:int, jasa:int, lebih:int}|null  $bagianManual
     */
    public static function catatCicilan(
        Mitra $kontrak,
        string $tanggal,
        int $jumlah,
        string $rekening,
        ?string $keterangan,
        ?string $referensi,
        ?User $pengguna,
        ?array $bagianManual = null,
        array $tambahan = [],
    ): Jurnal {
        if ($jumlah <= 0) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah cicilan harus lebih dari nol.']);
        }

<<<<<<< HEAD
        $jurnal = DB::transaction(function () use ($kontrak, $tanggal, $jumlah, $rekening, $keterangan, $referensi, $pengguna, $bagianManual) {
            Mitra::query()->whereKey($kontrak->id)->lockForUpdate()->first();
=======
        $jurnal = DB::transaction(function () use ($kontrak, $tanggal, $jumlah, $rekening, $keterangan, $referensi, $pengguna, $bagianManual, $tambahan) {
            Kontrak::query()->whereKey($kontrak->no_kontrak)->lockForUpdate()->first();
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

            if ($referensi !== null && ($lama = Jurnal::query()->where('referensi', $referensi)->first())) {
                return $lama;
            }

            $bagian = $bagianManual ?? self::bagiCicilan($kontrak, $jumlah, $tanggal);
            if ($bagian['pokok'] + $bagian['jasa'] + $bagian['lebih'] !== $jumlah) {
                throw ValidationException::withMessages(['jumlah' => 'Pokok + jasa + kelebihan harus sama dengan jumlah cicilan.']);
            }
            $posisi = self::posisi($kontrak, $tanggal);
            if (! $posisi['disalurkan']) {
                throw ValidationException::withMessages(['no_kontrak' => "Kontrak {$kontrak->no_kontrak} belum disalurkan."]);
            }
            if ($bagian['pokok'] > $posisi['saldo_pokok']) {
                throw ValidationException::withMessages(['pokok' => 'Pokok melebihi saldo pokok '.self::rupiah($posisi['saldo_pokok']).'.']);
            }

            $akun = config('tjsl.akun');

            return self::simpanJurnal([
                'tanggal' => $tanggal,
                'jenis' => 'Angsuran',
                'no_kontrak' => $kontrak->no_kontrak,
                'keterangan' => $keterangan ?: "Cicilan {$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam}",
                'referensi' => $referensi,
                'otomatis' => true,
                // no_angsuran, bayar, id_koreksi, no_referensi (opsional, dari Entry Cicilan)
                ...array_intersect_key($tambahan, array_flip(['no_angsuran', 'bayar', 'id_koreksi', 'no_referensi'])),
            ], [
                [$rekening, $jumlah, 0],
                [$akun['piutang'], 0, $bagian['pokok']],
                [$akun['pendapatan_jasa'], 0, $bagian['jasa']],
                [$akun['lebih_bayar'], 0, $bagian['lebih']],
            ], $pengguna);
        });

        // Pembayaran terakhir: status kontrak / Mitra Binaan otomatis menjadi Lunas
        self::perbaruiStatusLunas($kontrak);

        return $jurnal;
    }

    /**
     * Rincian satu jurnal cicilan dengan tanda (+/-): jurnal Pembalik bernilai minus,
     * sehingga jumlah per periode tetap benar setelah koreksi.
     *
     * @return array{jumlah:int, pokok:int, jasa:int, lebih:int}
     */
    public static function rincianCicilan(Jurnal $jurnal): array
    {
        $akun = config('tjsl.akun');
        $bersih = fn (string $kode) => $jurnal->detail->where('kode_akun', $kode)->sum(fn ($d) => self::sen($d->kredit) - self::sen($d->debet));
        $pokok = $bersih($akun['piutang']);
        $jasa = $bersih($akun['pendapatan_jasa']);
        $lebih = $bersih($akun['lebih_bayar']);

        return ['jumlah' => $pokok + $jasa + $lebih, 'pokok' => $pokok, 'jasa' => $jasa, 'lebih' => $lebih];
    }

    /**
     * Koreksi cicilan tanpa mengubah atau menghapus data lama:
     * 1) jurnal Pembalik membalik semua baris jurnal lama (debet <-> kredit),
     * 2) jurnal Koreksi mencatat cicilan yang benar (pembagian otomatis atau manual),
     * 3) jejak audit menyimpan siapa, kapan, alasan, data sebelum dan sesudah.
     * Semuanya dalam satu DB transaction.
     *
     * @param  array{pokok:int, jasa:int, lebih:int}|null  $bagianManual
     * @return array{pembalik:Jurnal, baru:Jurnal}
     */
    public static function koreksiCicilan(
        Jurnal $lama,
        Kontrak $kontrak,
        string $tanggal,
        int $jumlah,
        string $rekening,
        ?string $keterangan,
        string $referensi,
        array $tambahan,
        string $alasan,
        User $pengguna,
        ?string $alamatIp = null,
        ?array $bagianManual = null,
    ): array {
        $hasil = DB::transaction(function () use ($lama, $kontrak, $tanggal, $jumlah, $rekening, $keterangan, $referensi, $tambahan, $alasan, $pengguna, $alamatIp, $bagianManual) {
            Kontrak::query()->whereKey($kontrak->no_kontrak)->lockForUpdate()->first();
            $lama = Jurnal::query()->with('detail')->lockForUpdate()->findOrFail($lama->id);

            // Tombol ditekan dua kali: kembalikan hasil koreksi yang sudah tersimpan
            if ($baru = Jurnal::query()->where('referensi', $referensi)->first()) {
                return ['pembalik' => $lama->pembalik()->firstOrFail(), 'baru' => $baru, 'ulang' => true];
            }
            if ($lama->jenis !== 'Angsuran' || $lama->no_kontrak !== $kontrak->no_kontrak) {
                throw ValidationException::withMessages(['id_koreksi' => 'Cicilan yang dikoreksi bukan milik kontrak ini.']);
            }
            if ($lama->jenisBayar() === 'Pembalik') {
                throw ValidationException::withMessages(['id_koreksi' => 'Jurnal pembalik tidak bisa dikoreksi.']);
            }
            if ($lama->pembalik()->exists()) {
                throw ValidationException::withMessages(['id_koreksi' => "Cicilan {$lama->no_bukti} sudah pernah dikoreksi."]);
            }

            $sebelum = [
                'no_bukti' => $lama->no_bukti,
                'tanggal' => $lama->tanggal->toDateString(),
                'no_angsuran' => $lama->no_angsuran,
                'bayar' => $lama->jenisBayar(),
                'no_referensi' => $lama->no_referensi ?? (str_starts_with((string) $lama->referensi, 'mutasi:') ? substr($lama->referensi, 7) : null),
                'keterangan' => $lama->keterangan,
                ...self::rincianCicilan($lama),
                'baris' => $lama->detail->map(fn ($d) => ['akun' => $d->kode_akun, 'debet' => self::sen($d->debet), 'kredit' => self::sen($d->kredit)])->values()->all(),
            ];

            // 1) Pembalik: baris jurnal lama dibalik apa adanya, bertanggal sama dengan cicilan lama
            //    supaya saldo pada tanggal berapa pun tidak menghitung cicilan lama
            $pembalik = self::simpanJurnal([
                'tanggal' => $lama->tanggal->toDateString(),
                'jenis' => 'Angsuran',
                'no_kontrak' => $kontrak->no_kontrak,
                'keterangan' => "Pembalik {$lama->no_bukti} (koreksi): {$alasan}",
                'referensi' => 'balik:'.$lama->id,
                'otomatis' => true,
                'no_angsuran' => $lama->no_angsuran,
                'bayar' => 'Pembalik',
                'id_koreksi' => $lama->id,
            ], $lama->detail->map(fn ($d) => [$d->kode_akun, self::sen($d->kredit), self::sen($d->debet)])->all(), $pengguna);

            // 2) Cicilan yang benar, dihitung setelah cicilan lama dibalik
            $baru = self::catatCicilan($kontrak, $tanggal, $jumlah, $rekening,
                $keterangan ?: "Koreksi {$lama->no_bukti} · cicilan {$kontrak->no_kontrak} a.n. {$kontrak->nama_mitra}",
                $referensi, $pengguna, $bagianManual, ['bayar' => 'Koreksi', 'id_koreksi' => $lama->id] + $tambahan);
            $baru->load('detail');

            // 3) Jejak audit
            JejakAudit::create([
                'id_pengguna' => $pengguna->id,
                'aksi' => 'Koreksi cicilan',
                'no_kontrak' => $kontrak->no_kontrak,
                'tabel' => 'jurnal',
                'id_data' => $lama->id,
                'alasan' => $alasan,
                'data_sebelum' => $sebelum,
                'data_sesudah' => [
                    'no_bukti_pembalik' => $pembalik->no_bukti,
                    'no_bukti' => $baru->no_bukti,
                    'tanggal' => $baru->tanggal->toDateString(),
                    'no_angsuran' => $baru->no_angsuran,
                    'no_referensi' => $baru->no_referensi,
                    'keterangan' => $baru->keterangan,
                    ...self::rincianCicilan($baru),
                    'baris' => $baru->detail->map(fn ($d) => ['akun' => $d->kode_akun, 'debet' => self::sen($d->debet), 'kredit' => self::sen($d->kredit)])->values()->all(),
                ],
                'alamat_ip' => $alamatIp,
            ]);

            return ['pembalik' => $pembalik, 'baru' => $baru, 'ulang' => false];
        });

        self::perbaruiStatusLunas($kontrak);

        return $hasil;
    }

    /**
     * Ubah cicilan yang sudah tersimpan (koreksi salah catat). Jurnal angsuran yang sama diperbarui:
     * nomor bukti tetap, baris jurnalnya dihitung ulang sehingga kartu piutang, buku besar,
     * neraca saldo, dan laporan ikut berubah. Cicilan lama dikeluarkan dulu dari perhitungan saldo.
     */
    public static function ubahCicilan(
        Jurnal $jurnal,
        Mitra $kontrak,
        string $tanggal,
        int $jumlah,
        ?string $keterangan,
        ?string $referensi,
        ?array $bagianManual = null,
        ?string $rekening = null,
    ): Jurnal {
        if ($jurnal->jenis !== 'Angsuran') {
            throw ValidationException::withMessages(['no_kontrak' => 'Jurnal ini bukan jurnal cicilan.']);
        }
        if ($jumlah <= 0) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah cicilan harus lebih dari nol.']);
        }

        $kontrakLama = $jurnal->kontrak;
        $hasil = DB::transaction(function () use ($jurnal, $kontrak, $tanggal, $jumlah, $keterangan, $referensi, $bagianManual, $rekening) {
            Mitra::query()->whereIn('id', array_filter([$kontrak->id, $jurnal->kontrak?->id]))->lockForUpdate()->get();
            $jurnal = Jurnal::query()->with(['detail', 'kontrak'])->lockForUpdate()->findOrFail($jurnal->id_opex);
            // Kode Rekening yang dipilih; tanpa pilihan, rekening jurnal lama dipertahankan
            $rekening ??= self::rekeningJurnal($jurnal) ?? config('tjsl.bank_utama');

            // Keluarkan cicilan lama dari perhitungan; bila validasi gagal, transaksi dibatalkan dan data lama kembali
            self::lepasCicilan($jurnal);

            $posisi = self::posisi($kontrak, $tanggal);
            if (! $posisi['disalurkan']) {
                throw ValidationException::withMessages(['no_kontrak' => "Kontrak {$kontrak->no_kontrak} belum disalurkan."]);
            }
            $bagian = $bagianManual ?? self::bagiCicilan($kontrak, $jumlah, $tanggal);
            if ($bagian['pokok'] + $bagian['jasa'] + $bagian['lebih'] !== $jumlah) {
                throw ValidationException::withMessages(['jumlah' => 'Pokok + jasa + kelebihan harus sama dengan jumlah cicilan.']);
            }
            if ($bagian['pokok'] > $posisi['saldo_pokok']) {
                throw ValidationException::withMessages(['pokok' => 'Pokok melebihi saldo pokok '.self::rupiah($posisi['saldo_pokok']).'.']);
            }

            $akun = config('tjsl.akun');
            $baris = array_values(array_filter([[$rekening, $jumlah, 0], [self::akunPosting($akun['piutang'], $kontrak->sektor, false), 0, $bagian['pokok']],
                [$akun['pendapatan_jasa'], 0, $bagian['jasa']], [$akun['lebih_bayar'], 0, $bagian['lebih']]], fn ($b) => $b[1] !== 0 || $b[2] !== 0));
            $baru = self::tulisBaris([
                'nobukti' => $jurnal->nobukti, 'tanggal' => $tanggal, 'jenis' => 'Angsuran', 'nokontrak' => $kontrak->nokontrak,
                'keterangan' => self::teksLatin($keterangan ?: "Cicilan {$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam}"),
                'otomatis' => true, 'referensi' => $referensi, 'updated' => (string) (auth()->user()?->username ?? $jurnal->updated),
            ], $baris, $jurnal->id_opex);
            self::terapkanKeMitra($baru, $kontrak, 1);

            return $baru->load('kontrak');
        });

        // Koreksi cicilan bisa membuat kontrak lunas atau kembali aktif
        self::perbaruiStatusLunas($kontrak);
        if ($kontrakLama && $kontrakLama->id !== $kontrak->id) {
            self::perbaruiStatusLunas($kontrakLama);
        }

        return $hasil;
    }

    /** Tanggal jatuh tempo kontrak: data lama dari kolom PKBL, kontrak baru = jatuh tempo angsuran terakhir pada jadwal. */
    public static function jatuhTempoAkhir(Mitra $kontrak): ?\Illuminate\Support\Carbon
    {
        if ($kontrak->dataLama()) {
            return $kontrak->tgljatuhtempo ? \Illuminate\Support\Carbon::parse($kontrak->tgljatuhtempo->toDateString()) : null;
        }
        $jadwal = self::jadwal($kontrak);

        return $jadwal ? end($jadwal)['jatuh_tempo']->copy() : null;
    }

    /** Tanggal realisasi: isian manual bila ada, selain itu otomatis dari tanggal penyaluran dana. */
    public static function tanggalRealisasi(Mitra $kontrak): ?\Illuminate\Support\Carbon
    {
        if ($kontrak->tanggal_realisasi) {
            return $kontrak->tanggal_realisasi->copy();
        }
        $tanggal = $kontrak->relationLoaded('penyaluran') ? $kontrak->penyaluran?->tanggal : $kontrak->penyaluran()->value('tanggal');

        return $tanggal ? \Illuminate\Support\Carbon::parse($tanggal) : null;
    }

    /**
     * Tanggal mutasi bermasalah: tanggal kontrak mulai masuk kolektibilitas Kurang Lancar
     * (tunggakan tertua melewati batas Lancar), berlaku sampai Macet. Null bila masih Lancar/lunas.
     */
    public static function tanggalBermasalah(array $posisi, string $tanggal): ?\Illuminate\Support\Carbon
    {
        $batasLancar = (int) (config('tjsl.kolektibilitas.Lancar.sampai_hari') ?? 30);
        if (($posisi['telat'] ?? 0) <= $batasLancar || in_array($posisi['kolektibilitas'] ?? '', ['Lancar', 'Lunas', 'Belum Disalurkan'], true)) {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($posisi['per_tanggal'] ?? $tanggal)->startOfDay()->subDays($posisi['telat'])->addDays($batasLancar + 1);
    }

    /**
     * Status dan kolektibilitas kontrak mengikuti pembayaran: LUNAS bila pokok dan jasa sudah terbayar seluruhnya,
     * selain itu diisi kategori menurut keterlambatan. Status "Hapus Buku" diatur manual dan tidak diubah.
     */
    public static function perbaruiStatusLunas(Mitra $kontrak): string
    {
        $kontrak = $kontrak->fresh() ?? $kontrak;
        if ($kontrak->status === 'Hapus Buku') {
            return $kontrak->status;
        }
        $posisi = self::posisi($kontrak, now()->toDateString());
        if ($posisi['disalurkan'] && ! $posisi['dari_pkbl']) { // kolektibilitas PKBL tidak ditimpa
            $kontrak->kolektibilitas = $kontrak->subSektor = $posisi['lunas'] ? 'LUNAS' : $posisi['kolektibilitas'];
            $kontrak->save();
        }

        return $kontrak->status;
    }

    /** Kolom identitas yang sama antara proposal (kiri) dan kontrak/Mitra Binaan (kanan). */
    public const IDENTITAS = [
        'nama' => 'nama_mitra', 'nama_usaha' => 'nama_usaha', 'no_ktp' => 'no_ktp', 'no_telp' => 'no_telp',
        'alamat' => 'alamat', 'alamat_usaha' => 'alamat_usaha', 'provinsi' => 'provinsi', 'kabupaten' => 'kabupaten', 'sektor' => 'sektor',
    ];

    /**
     * Setelah data Mitra Binaan (kontrak) diubah: samakan proposal asal, survei terakhir (mulai usaha),
     * dan nama akun Portal Mitra supaya data di semua menu tetap sama.
     */
    public static function samakanDariKontrak(Mitra $kontrak): void
    {
        if ($kontrak->id_proposal && ($proposal = Proposal::query()->find($kontrak->id_proposal))) {
            $proposal->update(collect(self::IDENTITAS)->mapWithKeys(fn ($kanan, $kiri) => [$kiri => in_array($kanan, ['provinsi', 'kabupaten', 'sektor'], true) ? $kontrak->{$kanan} : ($kontrak->{Mitra::ISIAN[$kanan]} ?: null)])->all());
            if ($kontrak->mulai_usaha) {
                $proposal->update(['mulai_usaha' => $kontrak->mulai_usaha]);
                $proposal->survei()->orderByDesc('tanggal')->orderByDesc('id')->first()?->update(['mulai_usaha' => $kontrak->mulai_usaha]);
            }
        }
        User::query()->where('id_mitra', $kontrak->id)->update(['nama' => $kontrak->nama_peminjam]);
    }

    /** Setelah proposal yang sudah berkontrak diubah: samakan data Mitra Binaan (kontrak) dan nama akun Portal Mitra. */
    public static function samakanDariProposal(Proposal $proposal): void
    {
        // Mulai usaha hanya disamakan bila diisi, supaya isian yang sudah ada tidak menjadi kosong
        $mulaiUsaha = array_filter(['mulai_usaha' => $proposal->mulai_usaha?->toDateString()]);
        if ($mulaiUsaha) {
            $proposal->survei()->orderByDesc('tanggal')->orderByDesc('id')->first()?->update($mulaiUsaha);
        }
        $kontrak = Mitra::query()->where('id_proposal', $proposal->id)->first();
        if (! $kontrak) {
            return;
        }
        $kontrak->update(collect(self::IDENTITAS)->mapWithKeys(fn ($kanan, $kiri) => [$kanan => $proposal->{$kiri}])->all() + $mulaiUsaha);
        User::query()->where('id_mitra', $kontrak->id)->update(['nama' => $kontrak->nama_peminjam]);
    }

    /** Catat penyaluran pinjaman (sekali per kontrak). */
    public static function catatPenyaluran(Mitra $kontrak, string $tanggal, string $rekening, ?User $pengguna): Jurnal
    {
        $pinjaman = self::sen($kontrak->pinjpokok);

        return self::simpanJurnal([
            'tanggal' => $tanggal,
            'jenis' => 'Penyaluran',
            'no_kontrak' => $kontrak->no_kontrak,
            'keterangan' => "Penyaluran pinjaman {$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam}",
            'referensi' => 'penyaluran:'.$kontrak->no_kontrak,
            'otomatis' => true,
        ], [
            [config('tjsl.akun.piutang'), $pinjaman, 0],
            [$rekening, 0, $pinjaman],
        ], $pengguna);
    }

    /**
     * Catat data penyaluran dan langsung buat jurnalnya (Dr Piutang MB, Cr Bank).
     *
     * @param  array{tanggal:string, rekening_sumber:string, bank_tujuan?:?string, no_rekening_tujuan?:?string, atas_nama?:?string, no_referensi?:?string, keterangan?:?string}  $data
     */
    public static function salurkan(Mitra $kontrak, array $data, ?User $pengguna): Penyaluran
    {
        return DB::transaction(function () use ($kontrak, $data, $pengguna) {
            Mitra::query()->whereKey($kontrak->id)->lockForUpdate()->first();
            // Rekening tujuan disimpan di tabel mitra (kolom bawaan PKBL)
            if (! empty($data['no_rekening_tujuan'])) {
                $kontrak->update(['noRekBank' => $data['no_rekening_tujuan'], 'bankAccount' => config('tjsl.kode_bank_bri')]);
            }
            $penyaluran = Penyaluran::query()->where('id_mitra', $kontrak->id)->first()
                ?? Penyaluran::create(collect($data)->except(['no_kontrak', 'no_rekening_tujuan', 'bank_tujuan', 'jumlah'])->all() + [
                    'id_mitra' => $kontrak->id,
                    'dicatat_oleh' => $pengguna?->id,
                ]);

            if (! $penyaluran->id_transaksi) {
                $jurnal = self::catatPenyaluran($kontrak, $penyaluran->tanggal->toDateString(), $penyaluran->rekening_sumber, $pengguna);
                $penyaluran->update(['id_transaksi' => $jurnal->id_opex]);
            }

            return $penyaluran;
        });
    }

    /**
     * Generate jurnal otomatis untuk transaksi yang belum berjurnal: data penyaluran dan
     * konfirmasi pembayaran yang sudah disetujui (mis. data hasil impor/migrasi SQL).
     *
     * @return array{penyaluran:int, angsuran:int}
     */
    public static function generateJurnal(?User $pengguna): array
    {
        $hasil = ['penyaluran' => 0, 'angsuran' => 0];

        foreach (Penyaluran::query()->belumDijurnal()->with('kontrak')->get() as $penyaluran) {
            $jurnal = self::catatPenyaluran($penyaluran->kontrak, $penyaluran->tanggal->toDateString(), $penyaluran->rekening_sumber, $pengguna);
            $penyaluran->update(['id_transaksi' => $jurnal->id_opex]);
            $hasil['penyaluran']++;
        }

        foreach (Konfirmasi::query()->where('status', 'Diterima')->whereNull('id_transaksi')->with('pengguna.kontrak')->get() as $konfirmasi) {
            $kontrak = $konfirmasi->pengguna?->kontrak;
            if (! $kontrak) {
                continue;
            }
            $jurnal = self::catatCicilan($kontrak, $konfirmasi->tanggal_bayar->toDateString(), self::sen($konfirmasi->jumlah),
                config('tjsl.bank_utama'), "Cicilan {$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam} (konfirmasi #{$konfirmasi->id})",
                'konfirmasi:'.$konfirmasi->id, $pengguna);
            $konfirmasi->update(['id_transaksi' => $jurnal->id_opex]);
            $hasil['angsuran']++;
        }

        return $hasil;
    }

    /* =========================================================
     |  BUKU BESAR DAN NERACA SALDO
     * ========================================================= */

    /** Saldo akun (sen, menurut posisi normal) dari semua jurnal sebelum tanggal. */
    public static function saldoSebelum(Akun $akun, string $tanggal): int
    {
        $jumlah = self::buku()->whereIn('id_akun', Akun::anggota($akun->korek))->whereRaw(self::TGL.' < ?', [$tanggal])
            ->selectRaw('COALESCE(SUM(pemasukan),0) as debet, COALESCE(SUM(pengeluaran),0) as kredit')
            ->first();

        $selisih = self::sen($jumlah->debet) - self::sen($jumlah->kredit);

        return $akun->posisi === 'D' ? $selisih : -$selisih;
    }

    /** @return array<string, mixed> */
    public static function bukuBesar(Akun $akun, string $dari, string $sampai): array
    {
        $saldo = self::saldoSebelum($akun, $dari);
        $awal = $saldo;
        $baris = [];

        $mutasi = self::buku($dari, $sampai)->whereIn('id_akun', Akun::anggota($akun->korek))
            ->orderByRaw(self::TGL)->orderBy('id_opex')
            ->selectRaw('id_transaksi, '.self::TGL.' as tanggal, nobukti, jenis, nokontrak, keterangan, id_akun, pemasukan as debet, pengeluaran as kredit')
            ->get();

        $totalDebet = 0;
        $totalKredit = 0;
        foreach ($mutasi as $m) {
            $debet = self::sen($m->debet);
            $kredit = self::sen($m->kredit);
            $totalDebet += $debet;
            $totalKredit += $kredit;
            $saldo += $akun->posisi === 'D' ? $debet - $kredit : $kredit - $debet;
            $baris[] = (array) $m + ['debet_sen' => $debet, 'kredit_sen' => $kredit, 'saldo' => $saldo];
        }

        return ['saldo_awal' => $awal, 'baris' => $baris, 'total_debet' => $totalDebet, 'total_kredit' => $totalKredit, 'saldo_akhir' => $saldo];
    }

    /** @return array<string, mixed> */
    public static function neracaSaldo(string $dari, string $sampai): array
    {
        $mutasi = self::buku(null, $sampai)->groupBy('id_akun')
            ->selectRaw('id_akun,
                SUM(CASE WHEN '.self::TGL.' < ? THEN pemasukan - pengeluaran ELSE 0 END) as awal,
                SUM(CASE WHEN '.self::TGL.' >= ? THEN pemasukan ELSE 0 END) as debet,
                SUM(CASE WHEN '.self::TGL.' >= ? THEN pengeluaran ELSE 0 END) as kredit', [$dari, $dari, $dari])
            ->get()->groupBy(fn ($m) => Akun::induk($m->id_akun));

        $baris = [];
        $total = array_fill_keys(['awal_debet', 'awal_kredit', 'debet', 'kredit', 'akhir_debet', 'akhir_kredit'], 0);

        foreach (Akun::untukLaporan() as $akun) {
            $m = $mutasi[$akun->korek] ?? collect();
            $awal = $m->sum(fn ($x) => self::sen($x->awal));
            $debet = $m->sum(fn ($x) => self::sen($x->debet));
            $kredit = $m->sum(fn ($x) => self::sen($x->kredit));
            $akhir = $awal + $debet - $kredit;

            if ($awal === 0 && $debet === 0 && $kredit === 0) {
                continue;
            }

            $isi = [
                'akun' => $akun,
                'awal_debet' => max($awal, 0), 'awal_kredit' => max(-$awal, 0),
                'debet' => $debet, 'kredit' => $kredit,
                'akhir_debet' => max($akhir, 0), 'akhir_kredit' => max(-$akhir, 0),
            ];
            foreach ($total as $kunci => $nilai) {
                $total[$kunci] = $nilai + $isi[$kunci];
            }
            $baris[] = $isi;
        }

        return ['baris' => $baris, 'total' => $total, 'selisih' => $total['akhir_debet'] - $total['akhir_kredit'], 'seimbang' => $total['akhir_debet'] === $total['akhir_kredit']];
    }


    /* =========================================================
     |  LAPORAN KEUANGAN (format Laporan Manajemen Program TJSL)
     * ========================================================= */

    /** Saldo semua akun laporan (sen, menurut posisi normal) sampai dengan tanggal, termasuk tanggal itu. */
    public static function saldoSemuaAkun(string $sampai): array
    {
        $posisi = Akun::untukLaporan()->map(fn (Akun $a) => $a->posisi);
        $saldo = [];
        foreach (self::buku(null, $sampai)->groupBy('id_akun')->selectRaw('id_akun, SUM(pemasukan) - SUM(pengeluaran) as selisih')->get() as $h) {
            $kode = Akun::induk($h->id_akun);
            $selisih = self::sen($h->selisih);
            $saldo[$kode] = ($saldo[$kode] ?? 0) + (($posisi[$kode] ?? 'D') === 'D' ? $selisih : -$selisih);
        }

        return $saldo;
    }

    /** Mutasi semua akun laporan pada rentang tanggal: kode => [debet, kredit] (sen). */
    public static function mutasiSemuaAkun(string $dari, string $sampai): array
    {
        $hasil = [];
        foreach (self::buku($dari, $sampai)->groupBy('id_akun')->selectRaw('id_akun, SUM(pemasukan) as debet, SUM(pengeluaran) as kredit')->get() as $m) {
            $kode = Akun::induk($m->id_akun);
            $hasil[$kode]['debet'] = ($hasil[$kode]['debet'] ?? 0) + self::sen($m->debet);
            $hasil[$kode]['kredit'] = ($hasil[$kode]['kredit'] ?? 0) + self::sen($m->kredit);
        }

        return $hasil;
    }

    /** Total aset neto (akun aset neto + surplus/defisit kumulatif yang belum ditutup). */
    public static function asetNeto(string $sampai): int
    {
        $saldo = self::saldoSemuaAkun($sampai);
        $total = 0;
        foreach (Akun::untukLaporan() as $akun) {
            $nilai = $saldo[$akun->korek] ?? 0;
            $total += match ($akun->golongan) {
                'Aset Neto', 'Pendapatan' => $nilai,
                'Beban' => -$nilai,
                default => 0,
            };
        }

        return $total;
    }

    /** Akhir tahun sebelumnya dari suatu tanggal, mis. 2026-05-31 -> 2025-12-31. */
    public static function akhirTahunLalu(string $tanggal): string
    {
        return Carbon::parse($tanggal)->subYear()->endOfYear()->toDateString();
    }

    /**
     * Laporan Posisi Keuangan per tanggal dibanding 31 Desember tahun lalu.
     * Akun lawan (penyisihan, akumulasi penyusutan) tampil negatif seperti laporan manajemen.
     *
     * @return array<string, mixed>
     */
    public static function laporanPosisi(string $tanggal): array
    {
        $kolom = [$tanggal, self::akhirTahunLalu($tanggal)];
        $saldo = array_map(fn ($t) => self::saldoSemuaAkun($t), $kolom);
        $surplus = array_map(fn ($t) => self::asetNeto($t), $kolom);
        $akunKas = config('tjsl.akun.kas');
        $akunTidakTerikat = config('tjsl.akun.aset_neto_tidak_terikat');
        $semuaAkun = Akun::untukLaporan();

        $nilai = function (Akun $akun, int $i) use ($saldo): int {
            $isi = $saldo[$i][$akun->korek] ?? 0;
            $sisiAset = in_array($akun->golongan, ['Aset Lancar', 'Aset Tetap', 'Aset Lain-lain'], true);

            return ($sisiAset ? $akun->posisi === 'D' : $akun->posisi === 'K') ? $isi : -$isi;
        };

        $kelompok = function (string $golongan) use ($semuaAkun, $nilai, $akunKas): array {
            $baris = [];
            $bank = null;
            foreach ($semuaAkun->where('golongan', $golongan) as $akun) {
                $angka = [$nilai($akun, 0), $nilai($akun, 1)];
                if ($akun->kas && $akun->korek !== $akunKas) {
                    $bank ??= ['nama' => 'Bank', 'nilai' => [0, 0]];
                    $bank['nilai'] = [$bank['nilai'][0] + $angka[0], $bank['nilai'][1] + $angka[1]];
                    if (! isset($baris['bank'])) {
                        $baris['bank'] = null;
                    }
                    continue;
                }
                $baris[$akun->korek] = ['nama' => $akun->nama, 'nilai' => $angka];
            }
            if ($bank) {
                $baris['bank'] = $bank;
            }
            $baris = array_values(array_filter($baris));

            return ['baris' => $baris, 'jumlah' => [array_sum(array_map(fn ($b) => $b['nilai'][0], $baris)), array_sum(array_map(fn ($b) => $b['nilai'][1], $baris))]];
        };

        $asetLancar = $kelompok('Aset Lancar');
        $asetTetap = $kelompok('Aset Tetap');
        $asetLain = $kelompok('Aset Lain-lain');
        $pendek = $kelompok('Liabilitas Jangka Pendek');
        $panjang = $kelompok('Liabilitas Jangka Panjang');

        $asetNetoBaris = [];
        foreach ($semuaAkun->where('golongan', 'Aset Neto') as $akun) {
            $asetNetoBaris[] = ['nama' => $akun->nama, 'nilai' => [$nilai($akun, 0), $nilai($akun, 1)], 'kode' => $akun->korek];
        }
        // Surplus/defisit yang belum ditutup digabung ke Aset Neto Tidak Terikat
        $totalAkunNeto = [array_sum(array_map(fn ($b) => $b['nilai'][0], $asetNetoBaris)), array_sum(array_map(fn ($b) => $b['nilai'][1], $asetNetoBaris))];
        foreach ($asetNetoBaris as &$b) {
            if ($b['kode'] === $akunTidakTerikat) {
                $b['nilai'] = [$b['nilai'][0] + $surplus[0] - $totalAkunNeto[0], $b['nilai'][1] + $surplus[1] - $totalAkunNeto[1]];
            }
        }
        unset($b);

        $jumlah = fn (array ...$daftar) => [array_sum(array_map(fn ($d) => $d['jumlah'][0], $daftar)), array_sum(array_map(fn ($d) => $d['jumlah'][1], $daftar))];
        $totalAset = $jumlah($asetLancar, $asetTetap, $asetLain);
        $totalLiabilitas = $jumlah($pendek, $panjang);

        return [
            'kolom' => $kolom,
            'aset_lancar' => $asetLancar, 'aset_tetap' => $asetTetap, 'aset_lain' => $asetLain,
            'jumlah_aset' => $totalAset,
            'liabilitas_pendek' => $pendek, 'liabilitas_panjang' => $panjang,
            'jumlah_liabilitas' => $totalLiabilitas,
            'aset_neto' => ['baris' => $asetNetoBaris, 'jumlah' => $surplus],
            'jumlah_pasiva' => [$totalLiabilitas[0] + $surplus[0], $totalLiabilitas[1] + $surplus[1]],
            'selisih' => $totalAset[0] - $totalLiabilitas[0] - $surplus[0],
            'seimbang' => $totalAset[0] === $totalLiabilitas[0] + $surplus[0] && $totalAset[1] === $totalLiabilitas[1] + $surplus[1],
        ];
    }

    /**
     * Tiga kolom laporan: periode berjalan (bulan/triwulan), s.d. periode (sejak 1 Januari), tahun lalu.
     *
     * @return array<int, array{0:string, 1:string}>
     */
    public static function kolomPeriode(string $dari, string $sampai): array
    {
        $akhir = Carbon::parse($sampai);

        return [
            [$dari, $sampai],
            [$akhir->copy()->startOfYear()->toDateString(), $sampai],
            [$akhir->copy()->subYear()->startOfYear()->toDateString(), $akhir->copy()->subYear()->endOfYear()->toDateString()],
        ];
    }

    /** @return array<string, mixed> */
    public static function laporanAktivitas(string $dari, string $sampai): array
    {
        $kolom = self::kolomPeriode($dari, $sampai);
        $mutasi = array_map(fn ($k) => self::mutasiSemuaAkun($k[0], $k[1]), $kolom);
        $semuaAkun = Akun::untukLaporan();

        $baris = function (string $golongan) use ($semuaAkun, $mutasi): array {
            return $semuaAkun->where('golongan', $golongan)->map(fn (Akun $a) => [
                'nama' => $a->nama,
                'nilai' => array_map(function ($m) use ($a) {
                    $isi = $m[$a->korek] ?? ['debet' => 0, 'kredit' => 0];

                    return $a->golongan === 'Beban' ? -($isi['debet'] - $isi['kredit']) : $isi['kredit'] - $isi['debet'];
                }, $mutasi),
            ])->values()->all();
        };

        $jumlah = fn (array $daftar) => array_map(fn ($i) => array_sum(array_map(fn ($b) => $b['nilai'][$i], $daftar)), [0, 1, 2]);
        $pendapatan = $baris('Pendapatan');
        $beban = $baris('Beban');
        $langsung = array_map(function ($m) use ($semuaAkun) {
            $total = 0;
            foreach ($semuaAkun->where('golongan', 'Aset Neto') as $a) {
                $isi = $m[$a->korek] ?? ['debet' => 0, 'kredit' => 0];
                $total += $isi['kredit'] - $isi['debet'];
            }

            return $total;
        }, $mutasi);

        $awal = array_map(fn ($k) => self::asetNeto(Carbon::parse($k[0])->subDay()->toDateString()), $kolom);
        $akhir = array_map(fn ($k) => self::asetNeto($k[1]), $kolom);
        $jumlahPendapatan = $jumlah($pendapatan);
        $jumlahBeban = $jumlah($beban);

        return [
            'kolom' => $kolom,
            'aset_neto_awal' => $awal,
            'aset_neto_akhir' => $akhir,
            'kenaikan' => array_map(fn ($i) => $akhir[$i] - $awal[$i], [0, 1, 2]),
            'pendapatan' => $pendapatan,
            'jumlah_pendapatan' => $jumlahPendapatan,
            'beban' => $beban,
            'jumlah_beban' => $jumlahBeban,
            'dana_langsung' => $langsung,
            'kenaikan_tidak_terikat' => array_map(fn ($i) => $jumlahPendapatan[$i] + $jumlahBeban[$i] + $langsung[$i], [0, 1, 2]),
        ];
    }

    /** @return array<string, mixed> */
    public static function laporanArusKas(string $dari, string $sampai): array
    {
        $akun = config('tjsl.akun');
        $kolom = self::kolomPeriode($dari, $sampai);
        $kodeKas = Akun::query()->where('kas', true)->pluck('korek')->all();

        $susunan = [
            'terima' => [
                'Pengembalian Pinjaman Mitra Binaan', 'Angsuran Belum Teridentifikasi', 'Pendapatan Jasa Administrasi Pinjaman',
                'Pendapatan Jasa Administrasi Kolaborasi BRI', 'Pendapatan Jasa Giro/Bunga Deposito', 'Pendapatan lain-lain',
            ],
            'keluar' => [
                'Penyaluran Pinjaman Kemitraan', 'Dana Pembinaan Kemitraan', 'Dana Bina Lingkungan', 'Beban Pembinaan',
                'Beban Upah Tenaga Harian', 'Beban Administrasi dan Umum', 'Pembayaran Beban Pemeliharaan', 'Penyaluran Kerjasama BRI',
                'Pembayaran Kelebihan Angsuran', 'Pengeluaran lain-lain',
            ],
            'investasi' => ['Pembelian Aktiva Tetap'],
            'pendanaan' => ['Penerimaan (pengembalian) dana program'],
        ];

        // Pemetaan mengikuti Laporan Arus Kas PKBL; $asli = kode akun PKBL sebelum digabung ke induknya
        $tujuan = function (string $kode, string $asli, int $arus) use ($akun): array {
            return match (true) {
                $asli === '101120000' => ['terima', 'Pendapatan lain-lain'], // Jurnal Silang: pemindahan kas ke bank, jumlahnya saling menutup
                $asli === '403030100' => ['terima', 'Pendapatan lain-lain'], // piutang hapus buku
                $asli === '403020103' => ['terima', 'Pendapatan Jasa Administrasi Kolaborasi BRI'],
                $asli === '412020500' => ['keluar', 'Pembayaran Kelebihan Angsuran'],
                str_starts_with($asli, '1010602') => $arus >= 0 ? ['terima', 'Pengembalian Pinjaman Mitra Binaan'] : ['keluar', 'Pembayaran Kelebihan Angsuran'],
                in_array($kode, [$akun['piutang'], $akun['piutang_bermasalah']], true) => $arus >= 0 ? ['terima', 'Pengembalian Pinjaman Mitra Binaan'] : ['keluar', 'Penyaluran Pinjaman Kemitraan'],
                $kode === $akun['lebih_bayar'] => $arus >= 0 ? ['terima', 'Pengembalian Pinjaman Mitra Binaan'] : ['keluar', 'Pembayaran Kelebihan Angsuran'],
                $kode === $akun['belum_teridentifikasi'] => ['terima', 'Angsuran Belum Teridentifikasi'],
                $kode === $akun['pendapatan_jasa'] => ['terima', 'Pendapatan Jasa Administrasi Pinjaman'],
                $kode === $akun['jasa_giro'] => ['terima', 'Pendapatan Jasa Giro/Bunga Deposito'],
                $kode === $akun['pendapatan_lain'] => ['terima', 'Pendapatan lain-lain'],
                $kode === $akun['dana_pembinaan'] => ['keluar', 'Dana Pembinaan Kemitraan'],
                str_starts_with($kode, '40402') => ['keluar', 'Dana Bina Lingkungan'],
                str_starts_with($kode, '405') => ['keluar', 'Beban Pembinaan'],
                str_starts_with($kode, '406') => ['keluar', 'Beban Upah Tenaga Harian'],
                str_starts_with($kode, '407') => ['keluar', 'Beban Administrasi dan Umum'],
                $kode === '103080000' => ['keluar', 'Penyaluran Kerjasama BRI'],
                $kode === $akun['beban_pemeliharaan'] => ['keluar', 'Pembayaran Beban Pemeliharaan'],
                $kode === $akun['inventaris'] => ['investasi', 'Pembelian Aktiva Tetap'],
                preg_match('/^(400|401|402|415|5)/', $kode) === 1 => ['pendanaan', 'Penerimaan (pengembalian) dana program'],
                default => $arus >= 0 ? ['terima', 'Pendapatan lain-lain'] : ['keluar', 'Pengeluaran lain-lain'],
            };
        };

        $hasil = [];
        foreach ($kolom as $i => [$awalKolom, $akhirKolom]) {
            $nilai = [];
            foreach ($susunan as $bagian => $daftar) {
                foreach ($daftar as $label) {
                    $nilai[$bagian][$label] = 0;
                }
            }

            $berkas = self::buku($awalKolom, $akhirKolom)->whereIn('id_akun', $kodeKas)->where(fn ($q) => $q->where('pemasukan', '!=', 0)->orWhere('pengeluaran', '!=', 0))->distinct()->pluck('id_transaksi');
            // Satu biaya administrasi 25 Feb 2022 tersimpan di PKBL sebagai dua nomor transaksi (beban 29539, bank 29540)
            if ($berkas->contains(29540)) {
                $berkas->push(29539);
            }
            $baris = $berkas->chunk(5000)->flatMap(fn ($c) => DB::table('jurnal')->where('dikecualikan', 0)->whereIntegerInRaw('id_transaksi', $c)
                ->whereNotIn('id_akun', $kodeKas)->select('id_akun', 'pemasukan', 'pengeluaran')->get());

            foreach ($baris as $b) {
                $arus = self::sen($b->pengeluaran) - self::sen($b->pemasukan);
                [$bagian, $label] = $tujuan(Akun::induk($b->id_akun), trim($b->id_akun), $arus);
                $nilai[$bagian][$label] += $arus;
            }

            $kasAwal = array_sum(array_intersect_key(self::saldoSemuaAkun(Carbon::parse($awalKolom)->subDay()->toDateString()), array_flip($kodeKas)));
            $kasAkhir = array_sum(array_intersect_key(self::saldoSemuaAkun($akhirKolom), array_flip($kodeKas)));
            $operasi = array_sum($nilai['terima']) + array_sum($nilai['keluar']);
            $hasil[$i] = [
                'nilai' => $nilai,
                'operasi' => $operasi,
                'investasi' => array_sum($nilai['investasi']),
                'pendanaan' => array_sum($nilai['pendanaan']),
                'kenaikan' => $operasi + array_sum($nilai['investasi']) + array_sum($nilai['pendanaan']),
                'kas_awal' => $kasAwal,
                'kas_akhir' => $kasAkhir,
            ];
        }

        return [
            'kolom' => $kolom,
            'susunan' => $susunan,
            'hasil' => $hasil,
            'selisih' => collect($hasil)->map(fn ($h) => $h['kas_akhir'] - $h['kas_awal'] - $h['kenaikan'])->first(fn ($n) => $n !== 0) ?? 0,
            'cocok' => collect($hasil)->every(fn ($h) => $h['kas_awal'] + $h['kenaikan'] === $h['kas_akhir']),
        ];
    }

    /** Skor kinerja dari tabel persen minimal => skor di config. */
    public static function skor(float $persen, string $tabel): int
    {
        foreach (config("tjsl.{$tabel}") as $batas => $skor) {
            if ($persen >= $batas) {
                return $skor;
            }
        }

        return 0;
    }

    /**
     * Kinerja: tingkat pengembalian pinjaman (kolektibilitas tertimbang) dan efektivitas penyaluran dana.
     *
     * @return array<string, mixed>
     */
    public static function laporanKinerja(string $sampai): array
    {
        $akun = config('tjsl.akun');
        // Seperti PKBL: hanya Piutang Pinjaman Mitra Binaan, Piutang Bermasalah tidak ikut dinilai.
        // Sampai Juni 2024 saldo per kategori diambil dari tabel umur piutang PKBL bila bulannya ada.
        $pkbl = DataPkbl::umurPiutang($sampai);
        $posisi = $pkbl ? collect() : self::daftarPosisi($sampai)->filter(fn ($b) => $b['posisi']['disalurkan'] && ! $b['posisi']['lunas'] && ! $b['kontrak']->bermasalah());

        $kolektibilitas = [];
        $total = 0;
        $timbang = 0;
        foreach (config('tjsl.kolektibilitas') as $nama => $aturan) {
            $saldo = $pkbl[$nama] ?? $posisi->where('posisi.kolektibilitas', $nama)->sum('posisi.saldo_pokok');
            $nilaiTimbang = intdiv($saldo * $aturan['bobot'], 100);
            $kolektibilitas[] = ['nama' => $nama, 'saldo' => $saldo, 'bobot' => $aturan['bobot'], 'timbang' => $nilaiTimbang];
            $total += $saldo;
            $timbang += $nilaiTimbang;
        }
        $persenKolektibilitas = $total > 0 ? round($timbang / $total * 100, 2) : 0.0;

        $awalTahun = Carbon::parse($sampai)->startOfYear()->toDateString();
        $mutasi = self::mutasiSemuaAkun($awalTahun, $sampai);
        $kredit = fn ($kode) => ($mutasi[$kode]['kredit'] ?? 0) - ($mutasi[$kode]['debet'] ?? 0);
        $debet = fn ($kode) => ($mutasi[$kode]['debet'] ?? 0) - ($mutasi[$kode]['kredit'] ?? 0);

        $kodeKas = Akun::query()->where('kas', true)->pluck('korek')->all();
        $saldoAwal = array_sum(array_intersect_key(self::saldoSemuaAkun(Carbon::parse($awalTahun)->subDay()->toDateString()), array_flip($kodeKas)));
<<<<<<< HEAD
        $akunPiutang = [...Akun::anggota($akun['piutang']), ...Akun::anggota($akun['piutang_bermasalah'])];
        $jumlahJurnal = fn (string $jenis, string $rumus) => self::sen((string) (self::buku($awalTahun, $sampai)->where('jenis', $jenis)->whereIn('id_akun', $akunPiutang)->selectRaw("SUM({$rumus}) as n")->value('n') ?? '0'));
        $pengembalianPokok = $jumlahJurnal('Angsuran', 'pengeluaran - pemasukan');
        $penyaluran = $jumlahJurnal('Penyaluran', 'pemasukan - pengeluaran');
=======
        $pengembalianPokok = self::sen(DB::table('jurnal_detail')->join('jurnal', 'jurnal.id', '=', 'jurnal_detail.id_jurnal')
            ->where('jurnal.jenis', 'Angsuran')->whereBetween('jurnal.tanggal', [$awalTahun, $sampai])
            ->where('jurnal_detail.kode_akun', $akun['piutang'])->sum(DB::raw('jurnal_detail.kredit - jurnal_detail.debet'))); // bersih dari pembalik koreksi
        $penyaluran = self::sen(DB::table('jurnal_detail')->join('jurnal', 'jurnal.id', '=', 'jurnal_detail.id_jurnal')
            ->where('jurnal.jenis', 'Penyaluran')->whereBetween('jurnal.tanggal', [$awalTahun, $sampai])
            ->where('jurnal_detail.kode_akun', $akun['piutang'])->sum('jurnal_detail.debet'));
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

        $tersedia = [
            ['Saldo Awal', $saldoAwal],
            ['Jasa Administrasi Pinjaman', $kredit($akun['pendapatan_jasa'])],
            ['Jasa Giro', $kredit($akun['jasa_giro'])],
            ['Pendapatan Lain', $kredit($akun['pendapatan_lain']) - $debet($akun['beban_administrasi'])],
            ['Pengembalian Pinjaman Pokok', $pengembalianPokok],
        ];
        $disalurkan = [
            ['Penyaluran Pinjaman', $penyaluran + $debet('103080000')], // termasuk kerja sama BRI, seperti PKBL
            ['Dana Pembinaan Kemitraan', $debet($akun['dana_pembinaan'])],
        ];
        $jumlahTersedia = array_sum(array_column($tersedia, 1));
        $jumlahDisalurkan = array_sum(array_column($disalurkan, 1));
        $persenEfektivitas = $jumlahTersedia > 0 ? round($jumlahDisalurkan / $jumlahTersedia * 100, 2) : 0.0;

        return [
            'sampai' => $sampai,
            'kolektibilitas' => $kolektibilitas,
            'total_saldo' => $total,
            'total_timbang' => $timbang,
            'persen_kolektibilitas' => $persenKolektibilitas,
            'skor_kolektibilitas' => self::skor($persenKolektibilitas, 'skor_kolektibilitas'),
            'tersedia' => $tersedia,
            'jumlah_tersedia' => $jumlahTersedia,
            'disalurkan' => $disalurkan,
            'jumlah_disalurkan' => $jumlahDisalurkan,
            'persen_efektivitas' => $persenEfektivitas,
            'skor_efektivitas' => self::skor($persenEfektivitas, 'skor_efektivitas'),
        ];
    }

    /** Saldo akun per sektor usaha, dari akun sektor PKBL (sen, menurut posisi akun). */
    public static function saldoPerSektor(string $kodeAkun, string $sampai): array
    {
        $akun = Akun::untukLaporan()[$kodeAkun] ?? null;
        if (! $akun) {
            return [];
        }
        $sektor = config('tjsl.sektor');
        $hasil = [];
        foreach (self::buku(null, $sampai)->whereIn('id_akun', Akun::anggota($kodeAkun))->groupBy('id_akun')->selectRaw('id_akun, SUM(pemasukan) - SUM(pengeluaran) as selisih')->get() as $b) {
            // 10106xx0N dan 10304xx0N: sektor di angka terakhir; 101070N00 dan 103050N00: sektor di angka ketujuh
            $n = (int) (str_ends_with($b->id_akun, '00') ? substr($b->id_akun, 6, 1) : substr($b->id_akun, -1));
            $nama = $sektor[$n - 1] ?? 'Lain-lain';
            $selisih = self::sen($b->selisih);
            $hasil[$nama] = ($hasil[$nama] ?? 0) + ($akun->posisi === 'D' ? $selisih : -$selisih);
        }

        return array_filter($hasil);
    }

    /**
     * Catatan atas Laporan Keuangan: setiap pos dengan rincian (bank per rekening, piutang per sektor,
     * pendapatan dan beban per akun) per tanggal dan 31 Desember tahun lalu.
     *
     * @return array<string, mixed>
     */
    public static function laporanCalk(string $tanggal): array
    {
        $akun = config('tjsl.akun');
        $kolom = [$tanggal, self::akhirTahunLalu($tanggal)];
        $posisi = self::laporanPosisi($tanggal);
        $saldo = array_map(fn ($t) => self::saldoSemuaAkun($t), $kolom);
        $semuaAkun = Akun::untukLaporan();
        $tanda = fn (Akun $a) => (in_array($a->golongan, ['Aset Lancar', 'Aset Tetap', 'Aset Lain-lain'], true) ? $a->posisi === 'D' : $a->posisi === 'K') ? 1 : -1;
        $nilaiAkun = fn (Akun $a) => [($saldo[0][$a->korek] ?? 0) * $tanda($a), ($saldo[1][$a->korek] ?? 0) * $tanda($a)];

        $pos = [];
        $tambah = function (string $judul, array $rincian) use (&$pos) {
            $total = [array_sum(array_map(fn ($r) => $r[1][0], $rincian)), array_sum(array_map(fn ($r) => $r[1][1], $rincian))];
            if ($total[0] !== 0 || $total[1] !== 0 || $rincian !== []) {
                $pos[] = ['judul' => $judul, 'total' => $total, 'rincian' => $rincian];
            }
        };

        $kasAkun = $semuaAkun->filter(fn ($a) => $a->kas);
        $tambah('Kas', $kasAkun->where('korek', $akun['kas'])->map(fn ($a) => [$a->nama, $nilaiAkun($a)])->values()->all());
        $tambah('Bank', $kasAkun->where('korek', '!=', $akun['kas'])->map(fn ($a) => [$a->nama, $nilaiAkun($a)])->values()->all());

        $perSektor = function (string $kode) use ($kolom): array {
            $beri = fn (array $x) => collect($x)->mapWithKeys(fn ($v, $k) => ['Sektor '.$k => $v])->all();
            $kini = $beri(self::saldoPerSektor($kode, $kolom[0]));
            $lalu = $beri(self::saldoPerSektor($kode, $kolom[1]));
            $sektor = array_unique([...array_keys($kini), ...array_keys($lalu)]);
            sort($sektor);

            return array_map(fn ($s) => [$s, [$kini[$s] ?? 0, $lalu[$s] ?? 0]], $sektor);
        };

        foreach ($semuaAkun as $a) {
            if ($a->kas || in_array($a->golongan, ['Aset Neto', 'Pendapatan', 'Beban'], true)) {
                continue;
            }
            $rincian = in_array($a->korek, [$akun['piutang'], $akun['piutang_bermasalah']], true)
                ? $perSektor($a->korek)
                : [[$a->nama, $nilaiAkun($a)]];
            if ($a->korek === $akun['penyisihan_piutang']) {
                $kini = self::penyisihanPerSektor($kolom[0]);
                $lalu = self::penyisihanPerSektor($kolom[1]);
                $sektor = array_unique([...array_keys($kini), ...array_keys($lalu)]);
                sort($sektor);
                if ($sektor !== []) {
                    $rincian = array_map(fn ($x) => ['Sektor '.$x, [-($kini[$x] ?? 0), -($lalu[$x] ?? 0)]], $sektor);
                }
            }
            $tambah($a->nama, $rincian);
        }

        $aktivitas = self::laporanAktivitas(Carbon::parse($tanggal)->startOfMonth()->toDateString(), $tanggal);
        $hasilUsaha = [
            ['judul' => 'Aset Neto Awal Periode', 'total' => [$aktivitas['aset_neto_awal'][1], $aktivitas['aset_neto_awal'][2]], 'rincian' => []],
            ['judul' => 'Pendapatan', 'total' => [$aktivitas['jumlah_pendapatan'][1], $aktivitas['jumlah_pendapatan'][2]],
                'rincian' => array_map(fn ($b) => [$b['nama'], [$b['nilai'][1], $b['nilai'][2]]], $aktivitas['pendapatan'])],
            ['judul' => 'Beban', 'total' => [$aktivitas['jumlah_beban'][1], $aktivitas['jumlah_beban'][2]],
                'rincian' => array_map(fn ($b) => [$b['nama'], [$b['nilai'][1], $b['nilai'][2]]], array_filter($aktivitas['beban'], fn ($b) => $b['nilai'][1] !== 0 || $b['nilai'][2] !== 0))],
        ];

        return ['kolom' => $kolom, 'pos' => $pos, 'hasil_usaha' => $hasilUsaha, 'aset_neto' => $posisi['aset_neto']];
    }

    /** Periode laporan bulanan/triwulan: [dari, sampai, judul]. */
    public static function periodeLaporan(string $jenis, int $tahun, int $nomor): array
    {
        if ($jenis === 'triwulan') {
            $awal = Carbon::create($tahun, ($nomor - 1) * 3 + 1, 1);

            return [$awal->toDateString(), $awal->copy()->addMonths(2)->endOfMonth()->toDateString(), 'Triwulan '.['I', 'II', 'III', 'IV'][$nomor - 1].' '.$tahun];
        }
        $awal = Carbon::create($tahun, $nomor, 1);

        return [$awal->toDateString(), $awal->copy()->endOfMonth()->toDateString(), self::tanggal($awal, 'F Y')];
    }

    /* =========================================================
     |  PENYISIHAN PIUTANG (saldo per sektor untuk laporan)
     * ========================================================= */

    /** Saldo alokasi penyisihan per sektor (sen) s.d. tanggal, dari akun 101070N00. */
    public static function penyisihanPerSektor(string $tanggal): array
    {
        return self::saldoPerSektor(config('tjsl.akun.penyisihan_piutang'), $tanggal);
    }

    /* =========================================================
     |  EKSPOR EXCEL
     * ========================================================= */

    /** Sen ke rupiah (angka desimal) untuk sel Excel. */
    public static function rp(int $sen): float
    {
        return $sen / 100;
    }

    /**
     * Buat file Excel dari satu atau beberapa lembar.
     * Setiap lembar: ['nama' => ..., 'judul' => [baris judul], 'kolom' => [kepala kolom],
     * 'baris' => [[sel...] atau ['sel' => [...], 'gaya' => 'jumlah'|'total'|'kelompok']], 'lebar' => [..]].
     * Angka diberi format ribuan; teks yang diawali "=" menjadi rumus Excel.
     *
     * @param  array<int, array<string, mixed>>  $lembar
     */
    public static function excel(string $namaFile, array $lembar): StreamedResponse
    {
        $buku = new Spreadsheet();
        $buku->removeSheetByIndex(0);
        $buku->getProperties()->setCreator('SI TJSL PT INTI')->setTitle($namaFile);

        foreach ($lembar as $isi) {
            $sheet = $buku->createSheet();
            $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $isi['nama']), 0, 31));
            $baris = 1;
            // Logo PT INTI di baris paling atas, lalu judul laporan
            $logo = public_path('img/logo-inti.png');
            $geser = ! empty($isi['judul']) && is_file($logo) ? 1 : 0;
            if ($geser) {
                $gambar = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                $gambar->setName('Logo PT INTI')->setDescription('PT INTI (Persero)')->setPath($logo)->setHeight(44)
                    ->setCoordinates('A1')->setOffsetX(4)->setOffsetY(4)->setWorksheet($sheet);
                $sheet->getRowDimension(1)->setRowHeight(40);
                $baris++;
            }
            $jumlahKolom = max(1, count($isi['kolom'] ?? []), ...array_map(fn ($b) => count($b['sel'] ?? $b), $isi['baris'] ?: [[]]));
            $kolomAkhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($jumlahKolom);

            foreach ($isi['judul'] ?? [] as $i => $judul) {
                $sheet->setCellValueExplicit("A{$baris}", $judul, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->mergeCells("A{$baris}:{$kolomAkhir}{$baris}");
                $sheet->getStyle("A{$baris}")->getFont()->setBold(true)->setSize($i === 0 ? 13 : 11);
                $baris++;
            }
            if (! empty($isi['judul'])) {
                $baris++;
            }

            if (! empty($isi['kolom'])) {
                foreach (array_values($isi['kolom']) as $k => $nilai) {
                    $sheet->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($k + 1).$baris, (string) $nilai, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $gaya = $sheet->getStyle("A{$baris}:{$kolomAkhir}{$baris}");
                $gaya->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $gaya->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('172B66');
                $gaya->getAlignment()->setWrapText(true)->setVertical('center');
                $sheet->freezePane('A'.($baris + 1));
                $baris++;
            }

            foreach ($isi['baris'] as $b) {
                $sel = $b['sel'] ?? $b;
                foreach (array_values($sel) as $k => $nilai) {
                    $alamat = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($k + 1).$baris;
                    if (is_string($nilai) && ! str_starts_with($nilai, '=')) {
                        $sheet->setCellValueExplicit($alamat, $nilai, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    } elseif ($nilai !== null) {
                        $sheet->setCellValue($alamat, $nilai);
                    }
                }
                $gaya = $b['gaya'] ?? null;
                if ($gaya) {
                    $rentang = $sheet->getStyle("A{$baris}:{$kolomAkhir}{$baris}");
                    $rentang->getFont()->setBold(true);
                    $warna = ['kelompok' => 'E4E9F5', 'jumlah' => 'F1F5F9', 'total' => 'D9DFF0', 'isian' => 'FFF7D6'][$gaya] ?? null;
                    if ($warna) {
                        $rentang->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($warna);
                    }
                }
                $baris++;
            }

            $sheet->getStyle("A1:{$kolomAkhir}{$baris}")->getNumberFormat()->setFormatCode('#,##0;-#,##0;0');
            foreach (range(1, $jumlahKolom) as $k) {
                $huruf = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($k);
                $lebar = $isi['lebar'][$k - 1] ?? null;
                $lebar ? $sheet->getColumnDimension($huruf)->setWidth($lebar) : $sheet->getColumnDimension($huruf)->setAutoSize(true);
            }
            // Saat Excel dicetak: semua kolom muat selebar kertas A4
            $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
                ->setOrientation($jumlahKolom > 7 ? 'landscape' : 'portrait');
            foreach ($isi['format'] ?? [] as $rentang => $kode) {
                $rentang = preg_replace_callback('/\d+$/', fn ($m) => (string) ((int) $m[0] + $geser), $rentang);
                $sheet->getStyle($rentang)->getNumberFormat()->setFormatCode($kode);
            }
        }

        $buku->setActiveSheetIndex(0);
        $nama = preg_replace('/[^A-Za-z0-9 ._-]/', '', $namaFile).'.xlsx';

        return response()->streamDownload(function () use ($buku) {
            (new Xlsx($buku))->save('php://output');
        }, $nama, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /* =========================================================
     |  LAIN-LAIN
     * ========================================================= */

    public static function nomorProposal(string $tanggal): string
    {
        $awalan = 'PRP-'.Carbon::parse($tanggal)->format('Y').'-';
        $terakhir = Proposal::query()->where('nomor', 'like', $awalan.'%')->lockForUpdate()->max('nomor');

        return $awalan.str_pad((string) ($terakhir ? (int) substr($terakhir, -3) + 1 : 1), 3, '0', STR_PAD_LEFT);
    }

    /** Daftar kabupaten/kota untuk pilihan (provinsi => kabupaten). */
    public static function pilihanWilayah(): array
    {
        return config('tjsl.wilayah');
    }

    /** Pilihan akun untuk form jurnal: kode => "kode · nama". */
    public static function pilihanAkun(): array
    {
        return Akun::query()->aktif()->orderBy('korek')->get()
            ->mapWithKeys(fn (Akun $a) => [$a->korek => $a->korek.' · '.$a->nama])->all();
    }

    /** Pilihan akun form jurnal: akun kas/bank hanya Kas, BRI, dan Mandiri. Akun kas/bank lain disembunyikan, tidak dihapus (dipakai data lama). */
    public static function pilihanAkunJurnal(): array
    {
        return Akun::query()->aktif()->orderBy('korek')->get()->reject(fn (Akun $a) => $a->kas && ! isset(Akun::REKENING[trim($a->korek)]))
            ->mapWithKeys(fn (Akun $a) => [$a->korek => $a->korek.' · '.$a->nama])->all();
    }

    /**
     * Awalan akun yang bersangkutan untuk setiap jenis jurnal, menurut pemakaian di jurnal PKBL.
     * Saldo Awal dan Umum tidak dibatasi. Ini hanya menyaring pilihan di form, tidak menolak jurnal.
     */
    public const AKUN_JURNAL = [
        'Angsuran' => ['10101', '1010602', '1030402', '20104', '20105', '40301'],
        'Penyaluran' => ['10101', '1010601'],
        'Piutang' => ['10106', '10107', '10304', '10305', '20104', '20105'],
        'Penyisihan' => ['10105', '10107', '10305', '403030200', '411'],
        'Pendapatan' => ['10101', '10108', '20104', '20105', '402', '403'],
        'Beban' => ['10101', '10109', '10110', '10202', '20101', '20102', '20103', '20104', '20106', '404', '405', '406', '407', '408', '409', '410', '412'],
    ];

    /** Pilihan akun untuk Buku Besar: akun gabungan semua sektor, lalu akun per sektor. */
    public static function pilihanBukuBesar(): array
    {
        $gabungan = Akun::untukLaporan()->mapWithKeys(fn (Akun $a) => [$a->korek => $a->korek.' · '.$a->nama.(in_array($a->korek, Akun::INDUK, true) ? ' (semua)' : '')])->all();
        $hasil = $gabungan + self::pilihanAkun();
        ksort($hasil, SORT_STRING);

        return $hasil;
    }

    /**
     * Menu sidebar menurut peran. Kelompok: Utama, Master Data, Transaksi, Laporan, Akun Mitra Binaan, Kritik & Saran.
     *
     * @return array<string, array<int, array{0:string, 1:string, 2:string}>>  judul => [label, route, ikon]
     */
    public static function menu(User $pengguna): array
    {
        $mgr = $pengguna->punyaPeran(...User::PIMPINAN);
        $adm = $pengguna->punyaPeran(User::ADMIN);

        $laporan = [
            ['Jurnal Umum', 'jurnal', 'buku'],
            ['Buku Besar', 'buku-besar', 'rekap'],
            ['Neraca Saldo', 'neraca-saldo', 'timbangan'],
            ['Posisi Keuangan', 'laporan.posisi', 'gedung'],
            ['Aktivitas', 'laporan.aktivitas', 'tren'],
            ['Arus Kas', 'laporan.arus-kas', 'panah'],
            ['Kinerja', 'laporan.kinerja', 'target'],
            ['CALK', 'laporan.calk', 'dokumen'],
            ['Laporan Kolektibilitas', 'laporan.kolektibilitas', 'grafik'],
            ['Piutang Bermasalah', 'piutang-bermasalah', 'daftar'],
            ['Kartu Piutang', 'kartu-piutang', 'kartu'],
            ['Rekap Penerimaan', 'rekap-penerimaan', 'uang'],
        ];

        // Manager dan VP: dashboard ringkasan dan laporan saja (hanya lihat)
        if ($mgr) {
            return [
                'Utama' => [['Dashboard', 'dashboard', 'beranda']],
                'Laporan' => $laporan,
            ];
        }

        $menu = ['Utama' => [['Dashboard', 'dashboard', 'beranda']]];

        if ($adm) {
            $menu['Master Data'] = [['Pengguna Tim TJSL', 'pengguna', 'pengguna']];
            $menu['Akun Mitra Binaan'] = [['Akun Mitra Binaan', 'akun-mitra', 'kunci']];
            $menu['Kritik & Saran'] = [['Kritik & Saran', 'kritik-saran', 'pesan']];

            return $menu;
        }

        // Urutan mengikuti alur proses bisnis: Proposal → Survei → Kontrak → Jaminan → Mitra Binaan → COA
        $menu['Master Data'] = array_values(array_filter([
            ['Proposal', 'proposal', 'dokumen'],
            ['Survei', 'survei', 'survei'],
            ['Kontrak', 'kontrak', 'kontrak'],
            ['Jaminan', 'jaminan', 'kunci'],
            ['Mitra Binaan', 'mitra', 'pengguna'],
            ['Daftar Akun (COA)', 'akun', 'daftar'],
        ]));

        // Penyaluran Dana dicatat setelah dana benar-benar ditransfer ke Mitra Binaan
        $menu['Transaksi'] = [
            ['Penyaluran Dana', 'penyaluran', 'kirim'],
            ['Entry Cicilan', 'cicilan', 'uang'],
            ['Verifikasi Konfirmasi', 'verifikasi', 'centang'],
            ['Kolektibilitas', 'kolektibilitas', 'grafik'],
            ['Tunggakan & Surat Tagih', 'tagihan', 'surat'],
        ];

        $menu['Laporan'] = $laporan;

        // Paling bawah: Akun Mitra Binaan, lalu Kritik & Saran
        $menu['Akun Mitra Binaan'] = [['Akun Mitra Binaan', 'akun-mitra', 'kunci']];
        $menu['Kritik & Saran'] = [['Kritik & Saran', 'kritik-saran', 'pesan']];

        return $menu;
    }
}
