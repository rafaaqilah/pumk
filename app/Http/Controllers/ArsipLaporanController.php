<?php

namespace App\Http\Controllers;

use App\Support\DataPkbl;
use App\Support\Fungsi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Laporan lama dari tabel asli database pkbl (2022 s.d. Juni 2024). Dibuka lewat pilihan "Data lama PKBL"
 * di menu laporan masing-masing (?sumber=pkbl) dan menu Piutang Bermasalah. Hanya menampilkan, tidak mengubah data.
 */
class ArsipLaporanController extends Controller
{
    public const JENIS = [
        'posisi' => 'Laporan Posisi Keuangan',
        'aktivitas' => 'Laporan Aktivitas',
        'arus-kas' => 'Laporan Arus Kas',
        'kinerja' => 'Kinerja',
        'calk' => 'Catatan atas Laporan Keuangan',
        'neraca-saldo' => 'Neraca Saldo',
        'piutang' => 'Daftar Piutang Mitra Binaan',
        'aging' => 'Umur Piutang per Bulan',
        'proposal' => 'Rekap Proposal',
    ];

    /** Menu tempat tiap laporan lama ditampilkan. */
    public const RUTE = [
        'posisi' => 'laporan.posisi', 'aktivitas' => 'laporan.aktivitas', 'arus-kas' => 'laporan.arus-kas', 'kinerja' => 'laporan.kinerja',
        'calk' => 'laporan.calk', 'neraca-saldo' => 'neraca-saldo', 'aging' => 'laporan.kolektibilitas', 'piutang' => 'piutang-bermasalah',
    ];

    /**
     * Laporan yang sudah jadi di PKBL selalu didahulukan. Null bila bulan itu tidak ada di PKBL atau pengguna memilih
     * "Hitungan sistem" (?sumber=sistem); saat itu laporan dihitung dari jurnal.
     *
     * @param  array{0:int, 1:int}|null  $periode  [tahun, bulan], null = belum dipilih
     * @return array{0:int, 1:int}|null
     */
    public static function periodePkbl(Request $request, string $jenis, ?array $periode): ?array
    {
        if ($request->query('sumber') === 'sistem') {
            return null;
        }
        $tersedia = DataPkbl::periodeTersedia($jenis);
        // Neraca Saldo: bulan yang tidak seimbang di data PKBL dihitung sistem dari jurnal. Data lamanya tetap bisa dilihat di "Data lama PKBL".
        if ($jenis === 'neraca-saldo') {
            return $periode !== null && in_array($periode[1], $tersedia[$periode[0]] ?? [], true) && DataPkbl::neracaSaldo(...$periode)['seimbang'] ? $periode : null;
        }
        if ($periode === null) {
            // Menu baru dibuka: bulan terakhir di PKBL, kecuali sudah ada inputan baru di aplikasi
            if (! $tersedia || Fungsi::tanggalData()->toDateString() > \App\Models\Mitra::AKHIR_PKBL) {
                return null;
            }
            $tahun = max(array_keys($tersedia));

            return [$tahun, max($tersedia[$tahun])];
        }

        return in_array($periode[1], $tersedia[$periode[0]] ?? [], true) ? $periode : null;
    }

    public function piutang(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->tampil($request, 'piutang');
    }

    public function tampil(Request $request, string $jenis): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $data = $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2021,2024'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'periode' => ['nullable', 'date_format:Y-m'],
            'cari' => ['nullable', 'string', 'max:100'],
            'kelompok' => ['nullable', Rule::in(['Bermasalah', 'Tidak Bermasalah', 'Semua'])],
        ]);
        $data['kelompok'] ??= 'Bermasalah'; // menu Piutang Bermasalah
        $perBulan = ! in_array($jenis, ['aging', 'proposal'], true);
        $tersedia = $perBulan ? DataPkbl::periodeTersedia($jenis) : [];

        if ($data['periode'] ?? null) {
            [$data['tahun'], $data['bulan']] = array_map('intval', explode('-', $data['periode']));
        }
        // Tanpa pilihan periode, atau periodenya tidak ada di data lama: buka bulan terakhir yang datanya tersedia
        if ($perBulan && ! in_array((int) ($data['bulan'] ?? 0), $tersedia[(int) ($data['tahun'] ?? 0)] ?? [], true)) {
            unset($data['bulan']);
            if (! isset($tersedia[(int) ($data['tahun'] ?? 0)])) {
                unset($data['tahun']);
            }
        }
        $tahunAkhir = $tersedia ? max(array_keys($tersedia)) : 2023;
        $tahun = (int) ($data['tahun'] ?? $tahunAkhir);
        $bulan = (int) ($data['bulan'] ?? (isset($tersedia[$tahun]) ? max($tersedia[$tahun]) : 12));
        $adaData = ! $perBulan || in_array($bulan, $tersedia[$tahun] ?? [], true);
        $sampai = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();

        $isi = ['baris' => [], 'kolom' => [], 'kinerja' => null, 'piutang' => null, 'neraca' => null];
        if ($adaData) {
            $isi = array_merge($isi, $this->isi($jenis, $tahun, $bulan, $sampai, $data));
        }
        $judulPeriode = match ($jenis) {
            'aging' => (string) $tahun,
            'proposal' => 'data lama',
            default => Fungsi::tanggal($sampai, 'F Y'),
        };

        if ($request->query('unduh') === 'excel' && $adaData) {
            return $isi['neraca'] ? NeracaSaldoController::excel($isi['neraca'], $sampai) : $this->excel($jenis, $judulPeriode, $sampai, $isi);
        }

        $rekap = null;
        if ($isi['piutang'] !== null) {
            $rekap = $isi['piutang']->groupBy('kelompok')->map(fn ($g) => $g->groupBy('status')->map(fn ($s) => ['jumlah' => $s->count(), 'sisa' => $s->sum('sisa')])->sortKeys());
            $hal = LengthAwarePaginator::resolveCurrentPage();
            $isi['piutang'] = new LengthAwarePaginator($isi['piutang']->forPage($hal, 50)->values(), $isi['piutang']->count(), 50, $hal,
                ['path' => $request->url(), 'query' => $request->query()]);
        }

        return view('arsip-laporan', $isi + [
            'jenis' => $jenis, 'judul' => self::JENIS[$jenis], 'tahun' => $tahun, 'bulan' => $bulan, 'sampai' => $sampai,
            'judulPeriode' => $judulPeriode, 'perBulan' => $perBulan, 'tersedia' => $tersedia, 'adaData' => $adaData,
            'rekap' => $rekap, 'cari' => $data['cari'] ?? null, 'kelompok' => $data['kelompok'], 'rute' => self::RUTE[$jenis],
        ]);
    }

    /** @return array<string, mixed> */
    private function isi(string $jenis, int $tahun, int $bulan, string $sampai, array $data): array
    {
        $kini = Fungsi::tanggal($sampai, 'd M Y');
        $lalu = '31 Des '.($tahun - 1);
        $tigaKolom = ['Uraian', 'Bln '.Fungsi::tanggal($sampai, 'M Y'), 'SD '.Fungsi::tanggal($sampai, 'M Y'), $lalu];

        return match ($jenis) {
            'posisi' => ['baris' => DataPkbl::posisi($tahun, $bulan), 'kolom' => ['Uraian', $kini, $lalu]],
            'aktivitas' => ['baris' => DataPkbl::aktivitas($tahun, $bulan), 'kolom' => $tigaKolom],
            'arus-kas' => ['baris' => DataPkbl::arusKas($tahun, $bulan), 'kolom' => $tigaKolom],
            'calk' => ['baris' => DataPkbl::calk($tahun, $bulan), 'kolom' => ['Uraian', $kini, $lalu]],
            'neraca-saldo' => ['neraca' => DataPkbl::neracaSaldo($tahun, $bulan)],
            'aging' => ['baris' => DataPkbl::aging($tahun), 'kolom' => ['Bulan', 'Lancar', 'Kurang Lancar', 'Diragukan', 'Macet', 'Jumlah']],
            'proposal' => ['baris' => DataPkbl::rekapProposal(), 'kolom' => ['Lokasi', 'Proposal baru', 'Proposal lanjutan', 'Survei', 'Monitoring', 'Penagihan']],
            'kinerja' => ['kinerja' => DataPkbl::kinerja($tahun, $bulan)],
            'piutang' => ['piutang' => DataPkbl::piutang($tahun, $bulan)
                ->when($data['kelompok'] === 'Semua' ? null : $data['kelompok'], fn ($c, $v) => $c->where('kelompok', $v))
                ->when(trim($data['cari'] ?? '') ?: null, fn ($c, $v) => $c->filter(fn ($b) => str_contains(mb_strtolower($b['no'].' '.$b['nama']), mb_strtolower($v))))
                ->values()],
        };
    }

    private function excel(string $jenis, string $periode, string $sampai, array $isi): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $judul = self::JENIS[$jenis];
        $rp = fn ($v) => Fungsi::rp($v);
        if ($isi['piutang'] !== null) {
            $kolom = ['Kelompok', 'NK', 'Nama', 'Kabupaten/kota', 'Sektor', 'Status', 'Sisa pinjaman', 'Penyisihan'];
            $baris = $isi['piutang']->map(fn ($b) => [$b['kelompok'], $b['no'], $b['nama'], $b['kabupaten'], $b['sektor'], $b['status'], $rp($b['sisa']), $b['sisih'] === null ? '' : $rp($b['sisih'])])->all();
        } elseif ($k = $isi['kinerja']) {
            $kolom = ['Uraian', 'Saldo', 'Bobot (%)', 'Timbang'];
            $baris = [
                ...array_map(fn ($b) => [$b['nama'], $rp($b['saldo']), $b['bobot'], $rp($b['timbang'])], $k['kolektibilitas']),
                ['sel' => ['Total', $rp($k['total_saldo']), null, $rp($k['total_timbang'])], 'gaya' => 'total'],
                ['sel' => ['Kolektibilitas (%) / skor', (string) $k['persen_kolektibilitas'], null, (string) $k['skor_kolektibilitas']], 'gaya' => 'jumlah'],
                ...array_map(fn ($b) => [$b[0], $rp($b[1])], $k['tersedia']),
                ['sel' => ['Jumlah Dana Tersedia', $rp($k['jumlah_tersedia'])], 'gaya' => 'jumlah'],
                ...array_map(fn ($b) => [$b[0], $rp($b[1])], $k['disalurkan']),
                ['sel' => ['Jumlah Dana Yang Disalurkan', $rp($k['jumlah_disalurkan'])], 'gaya' => 'jumlah'],
                ['sel' => ['Efektivitas (%) / skor', (string) $k['persen_efektivitas'], null, (string) $k['skor_efektivitas']], 'gaya' => 'total'],
            ];
        } else {
            $kolom = $isi['kolom'];
            $gaya = ['judul' => 'kelompok', 'subjudul' => 'kelompok', 'jumlah' => 'jumlah', 'total' => 'total'];
            $baris = array_map(fn ($b) => ['sel' => [($b['no'] ? $b['no'].'  ' : '').$b['nama'], ...array_map($rp, $b['nilai'])], 'gaya' => $gaya[$b['gaya']] ?? null], $isi['baris']);
        }

        return Fungsi::excel('Data lama PKBL '.$judul.' '.$periode, [[
            'nama' => 'Data lama PKBL', 'kolom' => $kolom, 'baris' => $baris,
            'judul' => in_array($jenis, ['posisi', 'aktivitas', 'arus-kas', 'calk'], true)
                ? LaporanController::kepala($judul, $sampai) : [mb_strtoupper($judul), 'Periode '.$periode.' (data lama PKBL)'],
        ]]);
    }
}
