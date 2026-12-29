<?php

namespace App\Http\Controllers;

use App\Models\Jurnal;
use App\Models\Penagihan;
use App\Models\Proposal;
use App\Models\Survei;
use App\Support\DataPkbl;
use App\Support\Fungsi;
use App\Support\LaporanSistem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Laporan: Laporan Bulanan/Triwulan (gabungan seperti Laporan Manajemen Program TJSL)
 * dan laporan tunggal Posisi Keuangan, Aktivitas, Arus Kas, Kinerja, CALK, Kolektibilitas.
 * Semua angka dihitung dari jurnal pada saat laporan dibuka.
 */
class LaporanController extends Controller
{
    public const JENIS = [
        'posisi' => 'Laporan Posisi Keuangan',
        'aktivitas' => 'Laporan Aktivitas',
        'arus-kas' => 'Laporan Arus Kas',
        'kinerja' => 'Kinerja',
        'calk' => 'Catatan atas Laporan Keuangan',
        'kolektibilitas' => 'Laporan Kolektibilitas (Tingkat Pengembalian Pinjaman Mitra Binaan)',
    ];

    /** Laporan Manajemen sudah dihapus: halaman /laporan langsung membuka Laporan Posisi Keuangan. */
    public function index(Request $request): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('laporan.posisi', $request->query());
    }

    public function posisi(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'posisi');
    }

    public function aktivitas(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'aktivitas');
    }

    public function arusKas(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'arus-kas');
    }

    public function kinerja(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'kinerja');
    }

    public function calk(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'calk');
    }

    public function kolektibilitas(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampilkan($request, 'kolektibilitas');
    }

    private function tampilkan(Request $request, string $jenis): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        // Satu pilihan periode untuk laporan PKBL dan hitungan sistem
        if ($bulan = $request->validate(['bulan_laporan' => ['nullable', 'date_format:Y-m']])['bulan_laporan'] ?? null) {
            [$tahun, $nomor] = array_map('intval', explode('-', $bulan));

            return redirect()->route(ArsipLaporanController::RUTE[$jenis] ?? 'laporan.kolektibilitas', ['periode' => 'bulan', 'tahun' => $tahun, 'nomor' => $nomor]);
        }
        if ($request->query('sumber') === 'pkbl') {
            return app(ArsipLaporanController::class)->tampil($request, $jenis === 'kolektibilitas' ? 'aging' : $jenis);
        }

        $data = $request->validate([
            'periode' => ['nullable', Rule::in(['bulan', 'triwulan'])],
            'tahun' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'nomor' => ['nullable', 'integer', 'min:1', 'max:12'],
            'provinsi' => ['nullable', Rule::in(array_keys(config('tjsl.wilayah')))],
            'sektor' => ['nullable', Rule::in(config('tjsl.sektor'))],
        ]);

        $periode = $data['periode'] ?? 'bulan';
        if ($jenis !== 'kolektibilitas' && $periode === 'bulan') {
            $dipilih = isset($data['tahun']) || isset($data['nomor'])
                ? [(int) ($data['tahun'] ?? Fungsi::tanggalData()->year), (int) ($data['nomor'] ?? Fungsi::tanggalData()->month)] : null;
            if ($pkbl = ArsipLaporanController::periodePkbl($request, $jenis, $dipilih)) {
                $request->query->remove('periode');

                return app(ArsipLaporanController::class)->tampil($request->merge(['tahun' => $pkbl[0], 'bulan' => $pkbl[1]]), $jenis);
            }
        }
        $tahun = (int) ($data['tahun'] ?? Fungsi::tanggalData()->year);
        $nomor = (int) ($data['nomor'] ?? ($periode === 'triwulan' ? Fungsi::tanggalData()->quarter : Fungsi::tanggalData()->month));
        $nomor = $periode === 'triwulan' ? min(4, $nomor) : $nomor;
        [$dari, $sampai, $judulPeriode] = Fungsi::periodeLaporan($periode, $tahun, $nomor);

        $isi = ['jenis' => $jenis, 'judul' => self::JENIS[$jenis], 'periode' => $periode, 'tahun' => $tahun, 'nomor' => $nomor,
            'dari' => $dari, 'sampai' => $sampai, 'judulPeriode' => $judulPeriode, 'filter' => $data];

        // Judul kolom sama dengan laporan PKBL
        $kini = Fungsi::tanggal($sampai, 'd M Y');
        $lalu = '31 Des '.(Carbon::parse($sampai)->year - 1);
        $tigaKolom = ['Uraian', ($periode === 'triwulan' ? 'Triwulan ' : 'Bln ').Fungsi::tanggal($sampai, 'M Y'), 'SD '.Fungsi::tanggal($sampai, 'M Y'), $lalu];
        $isi['catatan'] = in_array($jenis, ['posisi', 'calk'], true) ? DataPkbl::catatanPenyisihan($sampai) : null;

        $perlu = fn (string ...$bagian) => in_array($jenis, $bagian, true);

        if ($perlu('posisi')) {
            $isi['tabel'] = ['baris' => LaporanSistem::posisi($sampai), 'kolom' => ['Uraian', $kini, $lalu]];
        }
        if ($perlu('aktivitas')) {
            $isi['tabel'] = ['baris' => LaporanSistem::aktivitas($dari, $sampai), 'kolom' => $tigaKolom];
        }
        if ($perlu('arus-kas')) {
            $isi['tabel'] = ['baris' => LaporanSistem::arusKas($dari, $sampai), 'kolom' => $tigaKolom];
        }
        if ($perlu('kinerja')) {
            $isi['kinerja'] = Fungsi::laporanKinerja($sampai);
        }
        if ($perlu('calk')) {
            $isi['tabel'] = ['baris' => LaporanSistem::calk($sampai), 'kolom' => ['Uraian', $kini, $lalu]];
        }
        if ($perlu('kolektibilitas')) {
            $isi['kolektibilitas'] = $this->tabelKolektibilitas($sampai, $data);
        }

        if ($request->query('unduh') === 'excel') {
            return $this->excel($isi);
        }

        return view('laporan', $isi);
    }

    /** Tiga baris judul laporan, urutan seperti contoh perusahaan. @return array<int, string> */
    public static function kepala(string $judul, string $sampai): array
    {
        return ['TANGGUNG JAWAB SOSIAL LINGKUNGAN (TJSL)', mb_strtoupper($judul), 'PER '.mb_strtoupper(Fungsi::tanggal($sampai, 'd F Y'))];
    }

    /** Ekspor laporan ke Excel: satu lembar per laporan, susunan sama dengan tampilan. */
    private function excel(array $isi): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rp = fn (int $sen) => Fungsi::rp($sen);
        $kepala = fn (string $judul) => self::kepala($judul, $isi['sampai']);
        $lembar = [];

        if (isset($isi['tabel'])) {
            $gaya = ['judul' => 'kelompok', 'subjudul' => 'kelompok', 'jumlah' => 'jumlah', 'total' => 'total'];
            $lembar[] = ['nama' => mb_substr(['posisi' => 'Posisi Keuangan', 'aktivitas' => 'Aktivitas', 'arus-kas' => 'Arus Kas', 'calk' => 'CALK'][$isi['jenis']], 0, 31), 'judul' => $kepala($isi['judul']),
                'kolom' => array_map('strtoupper', $isi['tabel']['kolom']), 'lebar' => [58, 20, 20, 20],
                'baris' => array_map(fn ($b) => ['sel' => [($b['no'] ? $b['no'].'  ' : '').$b['nama'], ...array_map($rp, $b['nilai'])], 'gaya' => $gaya[$b['gaya']] ?? null], $isi['tabel']['baris'])];
        }

        if (isset($isi['kinerja'])) {
            $d = $isi['kinerja'];
            $baris = [['sel' => ['1. Tingkat Pengembalian Pinjaman Mitra Binaan'], 'gaya' => 'kelompok'], ['sel' => ['Kolektibilitas', 'Saldo', 'Bobot (%)', 'Timbang'], 'gaya' => 'jumlah']];
            foreach ($d['kolektibilitas'] as $b) {
                $baris[] = [$b['nama'], $rp($b['saldo']), $b['bobot'], $rp($b['timbang'])];
            }
            $baris[] = ['sel' => ['Total', $rp($d['total_saldo']), null, $rp($d['total_timbang'])], 'gaya' => 'total'];
            $baris[] = ['Kolektibilitas (%)', $d['persen_kolektibilitas'], 'Skor', $d['skor_kolektibilitas']];
            $baris[] = [''];
            $baris[] = ['sel' => ['2. Efektivitas Penyaluran Dana'], 'gaya' => 'kelompok'];
            $baris[] = ['sel' => ['Dana Tersedia'], 'gaya' => 'jumlah'];
            foreach ($d['tersedia'] as $i => [$label, $nilai]) {
                $baris[] = [($i + 1).'  '.$label, $rp($nilai)];
            }
            $baris[] = ['sel' => ['Jumlah Dana Tersedia', $rp($d['jumlah_tersedia'])], 'gaya' => 'jumlah'];
            $baris[] = ['sel' => ['Dana Yang Disalurkan'], 'gaya' => 'jumlah'];
            foreach ($d['disalurkan'] as $i => [$label, $nilai]) {
                $baris[] = [($i + 1).'  '.$label, $rp($nilai)];
            }
            $baris[] = ['sel' => ['Jumlah Dana Yang Disalurkan', $rp($d['jumlah_disalurkan'])], 'gaya' => 'jumlah'];
            $baris[] = ['Efektivitas (%)', $d['persen_efektivitas'], 'Skor', $d['skor_efektivitas']];
            $lembar[] = ['nama' => 'Kinerja', 'judul' => $kepala('Kinerja'), 'baris' => $baris, 'lebar' => [48, 20, 12, 20],
                'format' => ['B1:B200' => '#,##0.##']];
        }

        if (isset($isi['kolektibilitas'])) {
            $kolom = ['pinjaman_pokok', 'pinjaman_jasa', 'pinjaman_jumlah', 'angsuran_pokok', 'angsuran_jasa', 'angsuran_jumlah', 'saldo_pokok', 'saldo_jasa', 'saldo_jumlah'];
            $baris = [];
            $no = 0;
            foreach ($isi['kolektibilitas']['kelompok'] as $kategori => $perSektor) {
                $baris[] = ['sel' => [$kategori], 'gaya' => 'kelompok'];
                foreach ($perSektor as $sektor => $daftar) {
                    $baris[] = ['sel' => ['', 'Sektor '.$sektor], 'gaya' => 'jumlah'];
                    foreach ($daftar as $b) {
                        [$k, $p] = [$b['kontrak'], $b['posisi']];
                        $baris[] = array_merge([++$no, $k->no_kontrak, $k->nama_peminjam, $k->kabupaten, $k->tglkontrak->year, $k->startcicil->format('d/m/Y')],
                            array_map(fn ($kol) => $rp($p[$kol]), $kolom), [$p['telat']]);
                    }
                }
                $sub = collect($perSektor)->flatten(1);
                $baris[] = ['sel' => array_merge([$sub->count(), 'JUMLAH '.$kategori, '', '', '', ''], array_map(fn ($kol) => $rp($sub->sum("posisi.{$kol}")), $kolom), ['']), 'gaya' => 'jumlah'];
            }
            $baris[] = ['sel' => array_merge([$isi['kolektibilitas']['jumlah'], 'TOTAL', '', '', '', ''], array_map(fn ($kol) => $rp($isi['kolektibilitas']['total'][$kol]), $kolom), ['']), 'gaya' => 'total'];
            $lembar[] = ['nama' => 'Kolektibilitas', 'judul' => $kepala('Tingkat Pengembalian Pinjaman Mitra Binaan'),
                'kolom' => ['No', 'NK', 'Nama', 'Lokasi', 'Thn', 'M_Cicil', 'Pinjaman Pokok', 'Pinjaman Jasa', 'Pinjaman Jumlah', 'Angsuran Pokok', 'Angsuran Jasa', 'Angsuran Jumlah', 'Saldo Pokok', 'Saldo Jasa', 'Saldo Jumlah', 'Telat'],
                'baris' => $baris];
        }

        return Fungsi::excel($isi['judul'].' '.$isi['judulPeriode'], $lembar);
    }

    /** Tabel Tingkat Pengembalian Pinjaman: kolektibilitas -> sektor -> kontrak. */
    private function tabelKolektibilitas(string $sampai, array $filter): array
    {
        // Tahun laporan bukan saringan tahun kontrak: hanya provinsi dan sektor yang menyaring mitra
        $daftar = Fungsi::daftarPosisi($sampai, array_intersect_key($filter, ['provinsi' => 1, 'sektor' => 1]))->filter(fn ($b) => $b['posisi']['disalurkan'] && ! $b['posisi']['lunas']);

        return [
            'kelompok' => collect(array_keys(config('tjsl.kolektibilitas')))
                ->mapWithKeys(fn ($k) => [$k => $daftar->filter(fn ($b) => $b['posisi']['kolektibilitas'] === $k)->groupBy(fn ($b) => $b['kontrak']->sektor)->sortKeys()])
                ->filter(fn ($g) => $g->isNotEmpty()),
            'jumlah' => $daftar->count(),
            'total' => collect(['pinjaman_pokok', 'pinjaman_jasa', 'pinjaman_jumlah', 'angsuran_pokok', 'angsuran_jasa', 'angsuran_jumlah', 'saldo_pokok', 'saldo_jasa', 'saldo_jumlah'])
                ->mapWithKeys(fn ($k) => [$k => $daftar->sum("posisi.{$k}")])->all(),
        ];
    }

    /**
     * Aktivitas program per lokasi: proposal (baru/lanjutan), survei, penyaluran, dan penagihan,
     * untuk periode berjalan dan sejak awal tahun.
     */
    private function kegiatan(string $dari, string $sampai): array
    {
        $awalTahun = Carbon::parse($sampai)->startOfYear()->toDateString();
        $lokasi = fn ($p) => $p->provinsi.'|'.$p->kabupaten;

        $proposal = Proposal::query()->whereBetween('tanggal', [$awalTahun, $sampai])->get();
        $tabelProposal = $proposal->groupBy($lokasi)->sortKeys()->map(fn ($g) => [
            'periode_baru' => $g->filter(fn ($p) => $p->jenis === 'Baru' && $p->tanggal->toDateString() >= $dari)->count(),
            'periode_lanjutan' => $g->filter(fn ($p) => $p->jenis === 'Lanjutan' && $p->tanggal->toDateString() >= $dari)->count(),
            'sd_baru' => $g->where('jenis', 'Baru')->count(),
            'sd_lanjutan' => $g->where('jenis', 'Lanjutan')->count(),
        ]);

        $survei = Survei::query()->with('proposal')->whereBetween('tanggal', [$awalTahun, $sampai])->get();
        $tabelSurvei = $survei->groupBy(fn ($s) => $lokasi($s->proposal))->sortKeys()->map(fn ($g) => [
            'periode' => $g->filter(fn ($s) => $s->tanggal->toDateString() >= $dari)->count(),
            'sd' => $g->count(),
        ]);

        $penyaluran = Jurnal::query()->where('jenis', 'Penyaluran')->whereBetween('tanggal', [$awalTahun, $sampai])->with(['kontrak', 'detail'])->get();
        $tabelPenyaluran = $penyaluran->groupBy(fn ($j) => $lokasi($j->kontrak))->sortKeys()->map(fn ($g) => [
            'periode' => $g->filter(fn ($j) => $j->tanggal->toDateString() >= $dari)->count(),
            'sd' => $g->count(),
            'nilai_sd' => $g->sum(fn ($j) => $j->detail->sum(fn ($d) => Fungsi::sen($d->pemasukan))),
        ]);

        $penagihan = Penagihan::query()->whereBetween('tanggal', [$awalTahun, $sampai])->get();
        $tabelPenagihan = collect(\App\Models\Penagihan::CARA)->mapWithKeys(fn ($c) => [$c => [
            'periode' => $penagihan->where('cara', $c)->filter(fn ($p) => $p->tanggal->toDateString() >= $dari)->unique('id_mitra')->count(),
            'sd' => $penagihan->where('cara', $c)->unique('id_mitra')->count(),
        ]]);

        return [
            'proposal' => $tabelProposal, 'jumlah_proposal' => $proposal->count(),
            'survei' => $tabelSurvei, 'jumlah_survei' => $survei->count(),
            'penyaluran' => $tabelPenyaluran, 'jumlah_penyaluran' => $penyaluran->count(),
            'nilai_penyaluran' => $tabelPenyaluran->sum('nilai_sd'),
            'penagihan' => $tabelPenagihan,
        ];
    }
}
