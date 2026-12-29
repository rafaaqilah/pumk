<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Mitra;
use App\Support\Fungsi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Entry Jurnal: daftar jurnal (otomatis dan manual) per jenis:
 * angsuran, penyaluran, piutang, penyisihan, pendapatan, beban, saldo awal, umum.
 * Jurnal manual yang diberi nomor kontrak langsung masuk kartu piutang.
 */
class JurnalController extends Controller
{
    /** Tab jurnal umum: kunci => [judul, jenis jurnal]. */
    public const KELOMPOK = [
        'angsuran' => ['Jurnal Angsuran', ['Angsuran']],
        'penyaluran' => ['Jurnal Penyaluran', ['Penyaluran']],
        'piutang' => ['Jurnal Piutang', ['Piutang', 'Penyisihan']],
        'beban-pendapatan' => ['Jurnal Beban & Pendapatan', ['Beban', 'Pendapatan']],
        'lainnya' => ['Saldo Awal & Umum', ['Saldo Awal', 'Umum']],
    ];

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filter = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'jenis' => ['nullable', Rule::in(Jurnal::JENIS)],
            'kelompok' => ['nullable', Rule::in(array_keys(self::KELOMPOK))],
            'sumber' => ['nullable', Rule::in(['otomatis', 'manual'])],
            'cari' => ['nullable', 'string', 'max:100'],
            'lihat' => ['nullable', 'integer'],
        ]);
        $dari = $filter['dari'] ?? (isset($filter['sampai']) ? \Illuminate\Support\Carbon::parse($filter['sampai']) : Fungsi::tanggalData())->startOfMonth()->toDateString();
        $sampai = $filter['sampai'] ?? max($dari, Fungsi::tanggalData()->endOfMonth()->toDateString());

        // Satu jurnal = beberapa baris akun. Urut tanggal lalu nomor, saldo berjalan seperti contoh Transaksi Jurnal.
        $saring = fn () => Fungsi::buku($dari, $sampai)
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('jenis', $v))
            ->when($filter['kelompok'] ?? null, fn ($q, $v) => $q->whereIn('jenis', self::KELOMPOK[$v][1]))
            ->when(($filter['sumber'] ?? null) === 'otomatis', fn ($q) => $q->where('otomatis', true))
            ->when(($filter['sumber'] ?? null) === 'manual', fn ($q) => $q->where('otomatis', false))
            ->when($filter['cari'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('nobukti', 'like', "%{$v}%")
                ->orWhere('nokontrak', 'like', "%{$v}%")->orWhere('keterangan', 'like', "%{$v}%")));
        $kepala = $saring()->groupBy('id_transaksi')->selectRaw('id_transaksi, MIN('.Fungsi::TGL.') as tgl, COUNT(*) as n, SUM(pemasukan) as d, SUM(pengeluaran) as k')
            ->orderBy('tgl')->orderBy('id_transaksi')->get();
        $total = ['pemasukan' => $kepala->sum(fn ($j) => Fungsi::sen((string) $j->d)), 'pengeluaran' => $kepala->sum(fn ($j) => Fungsi::sen((string) $j->k))];

        if ($request->query('unduh') === 'excel') {
            return $this->excel($this->baris($saring, $kepala, 0, $kepala->count()), $total, $dari, $sampai);
        }
        // Dicetak: semua baris pada periode ini, tidak hanya satu halaman
        $cetak = $request->boolean('cetak');
        $perHalaman = $cetak ? max(1, $kepala->count()) : 30;
        $hal = $cetak ? 1 : LengthAwarePaginator::resolveCurrentPage();
        $daftarJurnal = new LengthAwarePaginator($this->baris($saring, $kepala, ($hal - 1) * $perHalaman, $perHalaman), $kepala->count(), $perHalaman, $hal,
            ['path' => $request->url(), 'query' => $request->except('page')]);

        $belumDijurnal = \App\Models\Penyaluran::query()->belumDijurnal()->count()
            + \App\Models\Konfirmasi::query()->where('status', 'Diterima')->whereNull('id_transaksi')->count();

        return view('jurnal', [
            'belumDijurnal' => $belumDijurnal,
            'daftarJurnal' => $daftarJurnal,
            'filter' => $filter,
            'dari' => $dari,
            'sampai' => $sampai,
            'total' => $total,
            'cetak' => $cetak,
            'judul' => self::judul($dari, $sampai),
            'pilihanAkun' => Fungsi::pilihanAkunJurnal(),
            'pilihanKontrak' => Mitra::query()->orderBy('nokontrak')->get(['id', 'nokontrak', 'nama_peminjam']),
            'lihat' => isset($filter['lihat']) ? Jurnal::with(['detail.akun', 'kontrak'])->find($filter['lihat']) : null,
        ]);
    }

    /** Tiga baris judul seperti contoh perusahaan. @return array<int, string> */
    private static function judul(string $dari, string $sampai): array
    {
        [$awal, $akhir] = [Fungsi::tanggal($dari, 'F Y'), Fungsi::tanggal($sampai, 'F Y')];

        return ['Transaksi Jurnal', $awal === $akhir ? $awal : $awal.' s.d. '.$akhir,
            'Transaksi yang ditampilkan mulai tanggal : '.Fungsi::tanggal($dari, 'd-m-Y').' s.d. '.Fungsi::tanggal($sampai, 'd-m-Y')];
    }

    /**
     * Baris jurnal untuk sebagian daftar, lengkap dengan nomor urut dan saldo berjalan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function baris(\Closure $saring, Collection $kepala, int $mulai, int $banyak): array
    {
        $sebelum = $kepala->take($mulai);
        $no = (int) $sebelum->sum('n');
        $saldo = $sebelum->sum(fn ($j) => Fungsi::sen((string) $j->d) - Fungsi::sen((string) $j->k));
        $id = $kepala->slice($mulai, $banyak)->pluck('id_transaksi');
        $isi = $id->chunk(2000)->flatMap(fn ($c) => $saring()->whereIntegerInRaw('id_transaksi', $c->all())->orderBy('id_opex')
            ->get(['id_opex', 'id_transaksi', 'id_akun', 'tanggal', 'pemasukan', 'pengeluaran', 'keterangan', 'nobukti', 'updated', 'tglUpdate', 'nokontrak']))->groupBy('id_transaksi');
        $nama = Akun::query()->get()->mapWithKeys(fn (Akun $a) => [trim($a->korek) => $a->nama_asli]);

        $hasil = [];
        foreach ($id as $jurnal) {
            foreach ($isi[$jurnal] ?? [] as $b) {
                [$masuk, $keluar] = [Fungsi::sen((string) $b->pemasukan), Fungsi::sen((string) $b->pengeluaran)];
                $saldo += $masuk - $keluar;
                $kode = trim((string) $b->id_akun);
                $hasil[] = ['no' => ++$no, 'id' => $b->id_opex, 'jurnal' => $jurnal, 'akun' => $kode.' : '.($nama[$kode] ?? ''),
                    'tanggal' => $b->tanggal >= '1990-01-01' ? Carbon::parse($b->tanggal)->format('d/m/Y') : '–', // tanggal rusak di data lama
                    'pemasukan' => $masuk, 'pengeluaran' => $keluar, 'saldo' => $saldo, 'keterangan' => trim((string) $b->keterangan), 'nobukti' => trim((string) $b->nobukti),
                    'oleh' => trim((string) $b->updated), 'waktu' => Fungsi::waktuEntry($b->tglUpdate)];
            }
        }

        return $hasil;
    }

    private function excel(array $baris, array $total, string $dari, string $sampai): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $akhir = count($baris) + 7;

        return Fungsi::excel('Transaksi Jurnal '.$dari.' sd '.$sampai, [[
            'nama' => 'Jurnal Transaksi', 'judul' => ['TANGGUNG JAWAB SOSIAL LINGKUNGAN (TJSL)', ...self::judul($dari, $sampai)], 'lebar' => [14, 78, 13, 19, 19, 19, 70, 46, 18, 26],
            'kolom' => ['No/idOpex', 'Korek/Deskripsi', 'Tanggal', 'Pemasukan', 'Pengeluaran', 'Saldo', 'Keterangan', 'No Bukti', 'Diperbarui oleh', 'Waktu entry'],
            'baris' => [
                ...array_map(fn ($b) => [$b['no'].' / '.$b['id'], $b['akun'], $b['tanggal'], Fungsi::rp($b['pemasukan']), Fungsi::rp($b['pengeluaran']), Fungsi::rp($b['saldo']), $b['keterangan'], $b['nobukti'], $b['oleh'], $b['waktu']], $baris),
                ['sel' => ['Total', '', '', Fungsi::rp($total['pemasukan']), Fungsi::rp($total['pengeluaran']), null, '', '', '', ''], 'gaya' => 'total'],
            ],
            'format' => ["D1:F{$akhir}" => '#,##0.00'],
        ]]);
    }

    /** Perkiraan nomor bukti untuk form; nomor final ditetapkan saat disimpan. */
    public function nomor(Request $request): JsonResponse
    {
        $data = $request->validate(['jenis' => ['required', Rule::in(Jurnal::JENIS)], 'tanggal' => ['required', 'date']]);

        return response()->json(['nomor' => Fungsi::nomorBukti($data['jenis'], $data['tanggal'])]);
    }

    /** Halaman form input (masih di menu yang sama). */
    public function tambah(Request $request): View
    {
        return $this->index($request)->with('halaman', 'form');
    }

    /** Generate jurnal otomatis untuk penyaluran dan angsuran yang belum berjurnal. */
    public function generate(Request $request): RedirectResponse
    {
        $hasil = Fungsi::generateJurnal($request->user());
        $jumlah = $hasil['penyaluran'] + $hasil['angsuran'];

        return back()->with($jumlah ? 'sukses' : 'peringatan', $jumlah
            ? "Jurnal otomatis dibuat: {$hasil['penyaluran']} penyaluran dan {$hasil['angsuran']} angsuran."
            : 'Semua penyaluran dan angsuran yang disetujui sudah berjurnal. Tidak ada yang perlu di-generate.');
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today', Mitra::setelahPkbl()],
            'jenis' => ['required', Rule::in(Jurnal::JENIS)],
            'no_kontrak' => ['nullable', Mitra::harusAda()],
            'keterangan' => ['required', 'string', 'max:255'],
            'token' => ['required', 'uuid'],
            'baris' => ['required', 'array', 'min:2', 'max:30'],
            'baris.*.kode_akun' => ['nullable', 'exists:akun,korek'],
            'baris.*.debet' => ['nullable', 'string', 'max:30'],
            'baris.*.kredit' => ['nullable', 'string', 'max:30'],
        ], ['baris.*.kode_akun.exists' => 'Ada akun yang tidak dikenal.']);

        if (in_array($data['jenis'], ['Angsuran', 'Penyaluran'], true) && empty($data['no_kontrak'])) {
            return back()->withInput()->withErrors(['no_kontrak' => "Jurnal {$data['jenis']} wajib memilih nomor kontrak."]);
        }

        $baris = [];
        foreach ($data['baris'] as $b) {
            if (empty($b['kode_akun'])) {
                continue;
            }
            $baris[] = [$b['kode_akun'], Fungsi::sen($b['debet'] ?? 0), Fungsi::sen($b['kredit'] ?? 0)];
        }

        $jurnal = Fungsi::simpanJurnal([
            'tanggal' => $data['tanggal'],
            'jenis' => $data['jenis'],
            'no_kontrak' => $data['no_kontrak'] ?? null,
            'keterangan' => $data['keterangan'],
            'referensi' => 'form:'.$data['token'],
            'otomatis' => false,
        ], $baris, $request->user());

        return redirect()->route('jurnal', ['lihat' => $jurnal->id_opex, 'dari' => $data['tanggal'], 'sampai' => $data['tanggal']])
            ->with('sukses', "Jurnal {$jurnal->nobukti} tersimpan.");
    }
}
