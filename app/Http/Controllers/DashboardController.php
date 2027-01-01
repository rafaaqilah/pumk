<?php

namespace App\Http\Controllers;

use App\Models\Jurnal;
use App\Models\Konfirmasi;
use App\Models\KritikSaran;
use App\Models\Mitra;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Fungsi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Dashboard Tim TJSL: uang masuk bulan ini (langsung dari jurnal),
 * kolektibilitas per bulan dan per wilayah, pekerjaan yang menunggu, dan pintasan entry.
 */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $pilihan = $request->validate(['bulan' => ['nullable', 'integer', 'between:1,12'], 'tahun' => ['nullable', 'integer', 'between:1990,2100']]);
        $hariIni = now()->toDateString();
        $awalBulan = now()->startOfMonth()->toDateString();

        $uangMasuk = Jurnal::query()
            ->where('jenis', 'Angsuran')
            ->whereBetween('tanggal', [$awalBulan, $hariIni])
            ->with('detail')
            ->orderByDesc('tanggal')->orderByDesc('id_opex')
            ->get();

<<<<<<< HEAD
        $jumlahMasuk = fn ($daftar) => $daftar->sum(fn (Jurnal $j) => Fungsi::bagianJurnal($j)['jumlah']);
        $bagian = fn ($daftar, $nama) => $daftar->sum(fn (Jurnal $j) => Fungsi::bagianJurnal($j)[$nama]);
=======
        // Nilai bersih per jurnal cicilan (pembalik koreksi bernilai minus)
        $jumlahMasuk = fn ($daftar) => $daftar->sum(fn (Jurnal $j) => Fungsi::rincianCicilan($j)['jumlah']);
        $bagian = fn ($daftar, $kode) => $daftar->sum(fn (Jurnal $j) => $j->detail->where('kode_akun', $kode)->sum(fn ($d) => Fungsi::sen($d->kredit) - Fungsi::sen($d->debet)));
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

        $semua = $this->berjalan($hariIni);

        // Kolektibilitas dua bulan berdampingan: bulan yang dipilih (awalnya bulan ini) dan bulan sebelumnya
        $dipilih = Carbon::create((int) ($pilihan['tahun'] ?? now()->year), (int) ($pilihan['bulan'] ?? now()->month), 1)->min(now()->startOfMonth());
        $kolektibilitas = [
            $this->kolektibilitasBulan($dipilih->copy()->subMonth(), $semua),
            $this->kolektibilitasBulan($dipilih, $semua),
        ];

        $perProvinsi = $semua->groupBy(fn ($b) => $b['kontrak']->provinsi)->map(fn ($g) => [
            'jumlah' => $g->count(),
            'saldo' => $g->sum('posisi.saldo_pokok'),
            'tunggakan' => $g->sum('posisi.tunggakan'),
            'lancar' => $g->where('posisi.kolektibilitas', 'Lancar')->sum('posisi.saldo_pokok'),
        ])->sortKeys();

        return view('dashboard', [
            'masukBulanIni' => $jumlahMasuk($uangMasuk),
            'pokokBulanIni' => $bagian($uangMasuk, 'pokok'),
            'jasaBulanIni' => $bagian($uangMasuk, 'jasa'),
            'transaksiTerakhir' => $uangMasuk->take(8),
            'kolektibilitas' => $kolektibilitas,
            'dipilih' => $dipilih,
            'jumlahKontrak' => $semua->count(),
            'perProvinsi' => $perProvinsi,
            'totalSaldo' => $semua->sum('posisi.saldo_pokok'),
            'totalTunggakan' => $semua->sum('posisi.tunggakan'),
            'jumlahMenunggak' => ($menunggak = $this->menunggak($semua))->count(),
            'menunggak' => $menunggak->take(6),
            'tugas' => $this->hitungTugas($request->user()),
            'manager' => $this->ringkasanManager($request->user()),
        ]);
    }

    /** Pinjaman yang berjalan (sudah disalurkan dan belum lunas) per tanggal. */
    private function berjalan(string $tanggal, array $filter = []): Collection
    {
        return Fungsi::daftarPosisi($tanggal, $filter)->filter(fn ($b) => $b['posisi']['disalurkan'] && ! $b['posisi']['lunas'])->values();
    }

    private function menunggak(Collection $daftar): Collection
    {
        return $daftar->filter(fn ($b) => $b['posisi']['tunggakan'] > 0)->sortByDesc(fn ($b) => $b['posisi']['telat'])->values();
    }

    /**
     * Jumlah mitra dan saldo pokok per kategori untuk satu bulan: bulan yang sudah lewat per akhir bulan, bulan berjalan per hari ini.
     *
     * @return array{judul:string, tanggal:string, kategori:array<string, array{jumlah:int, saldo:int}>, pkbl:int, lama:bool}
     */
    private function kolektibilitasBulan(Carbon $bulan, Collection $hariIni): array
    {
        $berjalan = $bulan->isSameMonth(now());
        $tanggal = $berjalan ? now()->toDateString() : $bulan->copy()->endOfMonth()->toDateString();
        $daftar = match (true) {
            $berjalan => $hariIni,
            // Posisi kontrak lama tidak berubah sejak 30 Juni 2024, jadi cukup kontrak lain yang dihitung ulang
            $tanggal >= Mitra::AKHIR_PKBL => $hariIni->where('posisi.dari_pkbl', true)->concat($this->berjalan($tanggal, ['selain_pkbl' => true])),
            default => $this->berjalan($tanggal),
        };

        return [
            'judul' => 'Per '.Fungsi::tanggal($bulan, 'F Y'),
            'tanggal' => $tanggal,
            'kategori' => collect(array_keys(config('tjsl.kolektibilitas')))->mapWithKeys(fn ($k) => [$k => [
                'jumlah' => ($isi = $daftar->where('posisi.kolektibilitas', $k))->count(),
                'saldo' => $isi->sum('posisi.saldo_pokok'),
            ]])->all(),
            // Kontrak lama PKBL yang belum ada transaksi baru: posisinya tetap per 30 Juni 2024
            'pkbl' => $tanggal > Mitra::AKHIR_PKBL ? $daftar->where('posisi.dari_pkbl', true)->count() : 0,
            'lama' => $tanggal < Mitra::AKHIR_PKBL,
        ];
    }

    /** Semua Mitra Binaan yang menunggak, dibuka dari kartu "Perlu ditagih". Manager dan VP hanya melihat. */
    public function perluDitagih(Request $request): View
    {
        $filter = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', Rule::in(array_keys(config('tjsl.wilayah')))],
            'kabupaten' => ['nullable', 'string', 'max:60'],
            'sektor' => ['nullable', Rule::in(config('tjsl.sektor'))],
            'kolektibilitas' => ['nullable', Rule::in(array_keys(config('tjsl.kolektibilitas')))],
        ]);
        $semua = $this->menunggak(Fungsi::daftarPosisi(now()->toDateString(), $filter)
            ->filter(fn ($b) => $b['posisi']['disalurkan'] && ! $b['posisi']['lunas']));
        $hal = LengthAwarePaginator::resolveCurrentPage();

        return view('perlu-ditagih', [
            'daftar' => new LengthAwarePaginator($semua->forPage($hal, 25)->values(), $semua->count(), 25, $hal, ['path' => $request->url(), 'query' => $request->except('page')]),
            'total' => $semua->sum('posisi.tunggakan'),
            'pkbl' => $semua->where('posisi.dari_pkbl', true)->count(),
            'filter' => $filter,
        ]);
    }

    /** Angka tambahan untuk dashboard Manager dan VP: kinerja program dan penerimaan per bulan tahun berjalan. */
    private function ringkasanManager(User $pengguna): ?array
    {
        if (! $pengguna->punyaPeran(...User::PIMPINAN)) {
            return null;
        }

        $tahun = Fungsi::tanggalData()->year;
        $kinerja = Fungsi::laporanKinerja(Fungsi::tanggalData()->endOfMonth()->toDateString());
        $angsuran = Jurnal::query()->where('jenis', 'Angsuran')->whereYear('tanggal', $tahun)->with('detail')->get();
        $perBulan = collect(range(1, 12))->mapWithKeys(fn ($b) => [$b => $angsuran
            ->filter(fn ($j) => (int) $j->tanggal->month === $b)
<<<<<<< HEAD
            ->sum(fn ($j) => Fungsi::bagianJurnal($j)['jumlah'])]);
=======
            ->sum(fn ($j) => Fungsi::rincianCicilan($j)['jumlah'])]);
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

        return [
            'tahun' => $tahun,
            'penerimaan_tahun' => $perBulan->sum(),
            'per_bulan' => $perBulan,
            'disalurkan' => $kinerja['jumlah_disalurkan'],
            'persen_kolektibilitas' => $kinerja['persen_kolektibilitas'],
            'skor_kolektibilitas' => $kinerja['skor_kolektibilitas'],
            'persen_efektivitas' => $kinerja['persen_efektivitas'],
            'skor_efektivitas' => $kinerja['skor_efektivitas'],
        ];
    }

    /** Angka badge untuk menu dan lonceng (diperiksa berkala lewat Alpine). */
    public function badge(Request $request): JsonResponse
    {
        return response()->json($this->hitungTugas($request->user()));
    }

    /** @return array<string, int> */
    private function hitungTugas(User $pengguna): array
    {
        $tugas = ['verifikasi' => 0, 'kritik-saran' => 0, 'proposal' => 0, 'tagihan' => 0];

        // Manager dan VP hanya melihat dashboard dan laporan, tidak ada pekerjaan yang ditindaklanjuti
        if ($pengguna->punyaPeran(...User::PIMPINAN)) {
            return $tugas + ['total' => 0];
        }

        if ($pengguna->punyaPeran(User::UNIT)) {
            $tugas['verifikasi'] = Konfirmasi::query()->where('status', 'Menunggu')->count();
        }
        $tugas['kritik-saran'] = KritikSaran::query()->where('status', 'Baru')->count();
        $tugas['total'] = array_sum($tugas);

        return $tugas;
    }
}
