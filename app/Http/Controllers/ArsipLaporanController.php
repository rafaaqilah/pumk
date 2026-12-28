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
 * Menu Arsip Laporan: laporan versi lama dari tabel asli database pkbl (2022 s.d. Juni 2024),
 * memakai template laporan yang sama dengan menu Laporan. Hanya menampilkan, tidak mengubah data.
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

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $data = $request->validate([
            'jenis' => ['nullable', Rule::in(array_keys(self::JENIS))],
            'tahun' => ['nullable', 'integer', 'between:2022,2024'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'cari' => ['nullable', 'string', 'max:100'],
            'kelompok' => ['nullable', Rule::in(['Bermasalah', 'Tidak Bermasalah'])],
        ]);
        $jenis = $data['jenis'] ?? 'posisi';
        $perBulan = ! in_array($jenis, ['aging', 'proposal'], true);
        $tersedia = $perBulan ? DataPkbl::periodeTersedia($jenis) : [];

        // Tanpa pilihan periode: buka bulan terakhir yang datanya tersedia
        $tahunAkhir = $tersedia ? max(array_keys($tersedia)) : 2023;
        $tahun = (int) ($data['tahun'] ?? $tahunAkhir);
        $bulan = (int) ($data['bulan'] ?? (isset($tersedia[$tahun]) ? max($tersedia[$tahun]) : 12));
        $adaData = ! $perBulan || in_array($bulan, $tersedia[$tahun] ?? [], true);
        $sampai = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();

        $isi = ['baris' => [], 'kolom' => [], 'kinerja' => null, 'piutang' => null];
        if ($adaData) {
            $isi = array_merge($isi, $this->isi($jenis, $tahun, $bulan, $sampai, $data));
        }
        $judulPeriode = match ($jenis) {
            'aging' => (string) $tahun,
            'proposal' => 'data lama',
            default => Fungsi::tanggal($sampai, 'F Y'),
        };

        if ($request->query('unduh') === 'excel' && $adaData) {
            return $this->excel(self::JENIS[$jenis], $judulPeriode, $isi);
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
            'rekap' => $rekap, 'cari' => $data['cari'] ?? null, 'kelompok' => $data['kelompok'] ?? null,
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
            'neraca-saldo' => ['baris' => DataPkbl::neracaSaldo($tahun, $bulan), 'kolom' => ['Akun', 'Saldo awal', 'Debet', 'Kredit', 'Saldo akhir']],
            'aging' => ['baris' => DataPkbl::aging($tahun), 'kolom' => ['Bulan', 'Lancar', 'Kurang Lancar', 'Diragukan', 'Macet', 'Jumlah']],
            'proposal' => ['baris' => DataPkbl::rekapProposal(), 'kolom' => ['Lokasi', 'Proposal baru', 'Proposal lanjutan', 'Survei', 'Monitoring', 'Penagihan']],
            'kinerja' => ['kinerja' => DataPkbl::kinerja($tahun, $bulan)],
            'piutang' => ['piutang' => DataPkbl::piutang($tahun, $bulan)
                ->when($data['kelompok'] ?? null, fn ($c, $v) => $c->where('kelompok', $v))
                ->when(trim($data['cari'] ?? '') ?: null, fn ($c, $v) => $c->filter(fn ($b) => str_contains(mb_strtolower($b['no'].' '.$b['nama']), mb_strtolower($v))))
                ->values()],
        };
    }

    private function excel(string $judul, string $periode, array $isi): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rp = fn ($v) => Fungsi::rp($v);
        if ($isi['piutang'] !== null) {
            $kolom = ['Kelompok', 'NK', 'Nama', 'Kabupaten/kota', 'Sektor', 'Status', 'Sisa pinjaman'];
            $baris = $isi['piutang']->map(fn ($b) => [$b['kelompok'], $b['no'], $b['nama'], $b['kabupaten'], $b['sektor'], $b['status'], $rp($b['sisa'])])->all();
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
            $baris = array_map(fn ($b) => ['sel' => [$b['nama'], ...array_map($rp, $b['nilai'])], 'gaya' => $gaya[$b['gaya']] ?? null], $isi['baris']);
        }

        return Fungsi::excel('Arsip '.$judul.' '.$periode, [[
            'nama' => 'Arsip', 'judul' => [mb_strtoupper($judul), 'Periode '.$periode.' (arsip data lama)'], 'kolom' => $kolom, 'baris' => $baris,
        ]]);
    }
}
