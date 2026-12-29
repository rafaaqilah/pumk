<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Mitra;
use App\Support\Fungsi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Entry Cicilan: setiap cicilan langsung menjadi jurnal angsuran,
 * sehingga kartu piutang, dashboard, dan laporan langsung terbarui.
 */
class CicilanController extends Controller
{
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $data = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'cari' => ['nullable', 'string', 'max:100'],
        ]);
        $awal = Fungsi::tanggalData();
        $dari = $data['dari'] ?? (isset($data['sampai']) ? \Illuminate\Support\Carbon::parse($data['sampai']) : Fungsi::tanggalData())->startOfMonth()->toDateString();
        $sampai = $data['sampai'] ?? max($dari, min(now()->toDateString(), $awal->copy()->endOfMonth()->toDateString()));

        $daftarCicilan = Fungsi::daftarCicilan($dari, $sampai, $data['cari'] ?? null)->reverse()->values();

        if ($request->query('unduh') === 'excel') {
            return Fungsi::excel('Cicilan '.$dari.' sd '.$sampai, [[
                'nama' => 'Cicilan', 'judul' => ['DAFTAR CICILAN ANGSURAN MITRA BINAAN', Fungsi::tanggal($dari, 'd F Y').' s.d. '.Fungsi::tanggal($sampai, 'd F Y')],
                'kolom' => ['Tanggal', 'No Bukti', 'No Kontrak', 'Nama', 'Pokok', 'Jasa', 'Jumlah', 'Kelebihan Bayar', 'Kode Rekening', 'Keterangan', 'Diperbarui oleh', 'Waktu entry'],
                'baris' => [
                    ...$daftarCicilan->map(fn ($c) => [$c['tanggal']->format('d/m/Y'), (string) $c['no_bukti'], (string) $c['no_kontrak'], (string) $c['nama'],
                        Fungsi::rp($c['pokok']), Fungsi::rp($c['jasa']), Fungsi::rp($c['pokok'] + $c['jasa']), Fungsi::rp($c['lebih']), $c['korek'], $c['ket'], (string) $c['dicatat'], Fungsi::waktuEntry($c['waktu'])])->all(),
                    ['sel' => ['Jumlah', '', '', '', Fungsi::rp($daftarCicilan->sum('pokok')), Fungsi::rp($daftarCicilan->sum('jasa')), Fungsi::rp($daftarCicilan->sum('pokok') + $daftarCicilan->sum('jasa')), Fungsi::rp($daftarCicilan->sum('lebih')), '', '', '', ''], 'gaya' => 'total'],
                ],
            ]]);
        }

        return view('cicilan', [
            'daftarCicilan' => $daftarCicilan,
            'dari' => $dari,
            'sampai' => $sampai,
            'cari' => $data['cari'] ?? null,
            'pilihanKontrak' => Mitra::query()->status('Aktif')->orderBy('nokontrak')->get(['id', 'nokontrak', 'nama_peminjam', 'lokasiUsaha', 'cicilanperbln']),
            'pilihanRekening' => collect(Akun::REKENING)->map(fn ($nama, $kode) => $kode.' '.$nama)->all(),
            'pilihKontrak' => $request->string('kontrak')->toString() ?: null,
        ]);
    }

    /** Halaman form input (masih di menu yang sama). */
    public function tambah(Request $request): View
    {
        return $this->index($request)->with('halaman', 'form');
    }

    /** Halaman form ubah: isian terisi data cicilan yang sudah tersimpan. */
    public function ubahForm(Request $request, Jurnal $jurnal): View
    {
        abort_unless($jurnal->bolehDiubah(), 404, 'Cicilan dari data lama tidak bisa diubah.');
        $jurnal->load(['detail', 'kontrak']);

        return $this->index($request)->with(['halaman' => 'form', 'ubah' => $jurnal, 'bagianLama' => Fungsi::bagianJurnal($jurnal)]);
    }

    public function ubah(Request $request, Jurnal $jurnal): RedirectResponse
    {
        abort_unless($jurnal->bolehDiubah(), 404, 'Cicilan dari data lama tidak bisa diubah.');
        $data = $this->validasi($request, baru: false);

        [$jumlah, $bagianManual, $galat] = $this->jumlahDanBagian($request, $data);
        if ($galat) {
            return back()->withInput()->withErrors($galat);
        }

        $kontrak = Mitra::nomorAtauGagal($data['no_kontrak']);
        $jurnal = Fungsi::ubahCicilan($jurnal, $kontrak, $data['tanggal'], $jumlah, $data['keterangan'] ?? null, $jurnal->referensi, $bagianManual, $data['kode_rekening']);

        return redirect()->route('cicilan', ['dari' => min($data['tanggal'], now()->startOfMonth()->toDateString())])
            ->with('sukses', "Cicilan {$jurnal->nobukti} ({$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam}) diperbarui menjadi ".Fungsi::rupiah($jumlah).'. Jurnal, kartu piutang, dan laporan ikut diperbarui.');
    }

    private function validasi(Request $request, bool $baru): array
    {
        return $request->validate([
            'no_kontrak' => ['required', Mitra::harusAda()],
            'tanggal' => ['required', 'date', 'before_or_equal:today', Mitra::setelahPkbl()],
            'jumlah' => ['required', 'string', 'max:30'],
            'kode_rekening' => ['required', Rule::in(array_keys(Akun::REKENING))],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'token' => [$baru ? 'required' : 'nullable', 'uuid'],
            'manual' => ['nullable', 'boolean'],
            'pokok' => ['nullable', 'required_if:manual,1', 'string', 'max:30'],
            'jasa' => ['nullable', 'required_if:manual,1', 'string', 'max:30'],
        ], ['kode_rekening.required' => 'Kode Rekening wajib dipilih.', 'kode_rekening.in' => 'Kode Rekening hanya boleh Kas, BRI, atau Mandiri.']);
    }

    /** @return array{0:int, 1:?array, 2:?array} jumlah (sen), pembagian manual, kesalahan */
    private function jumlahDanBagian(Request $request, array $data): array
    {
        $jumlah = Fungsi::sen($data['jumlah']);
        if ($jumlah <= 0) {
            return [$jumlah, null, ['jumlah' => 'Jumlah dibayar harus lebih dari nol.']];
        }
        if (! $request->boolean('manual')) {
            return [$jumlah, null, null];
        }
        $pokok = Fungsi::sen($data['pokok']);
        $jasa = Fungsi::sen($data['jasa']);
        $bagian = ['pokok' => $pokok, 'jasa' => $jasa, 'lebih' => $jumlah - $pokok - $jasa];

        return [$jumlah, $bagian, $bagian['lebih'] < 0 ? ['pokok' => 'Pokok + jasa melebihi jumlah cicilan.'] : null];
    }

    /** Pratinjau pembagian pokok, jasa, dan kelebihan sebelum disimpan. */
    public function rincian(Request $request): JsonResponse
    {
        $data = $request->validate([
            'no_kontrak' => ['required', Mitra::harusAda()],
            'tanggal' => ['required', 'date'],
            'jumlah' => ['nullable', 'string', 'max:30'],
            'kecuali' => ['nullable', 'integer'],
        ]);

        $kontrak = Mitra::nomorAtauGagal($data['no_kontrak']);
        $jumlah = Fungsi::sen($data['jumlah'] ?? 0);
        $hitung = function () use ($kontrak, $data, $jumlah) {
            $posisi = Fungsi::posisi($kontrak, $data['tanggal']);

            return [$posisi, ($posisi['disalurkan'] && $jumlah > 0) ? Fungsi::bagiCicilan($kontrak, $jumlah, $data['tanggal']) : null];
        };

        // Saat mengubah cicilan, cicilan yang sedang diubah tidak ikut dihitung (sementara, lalu dibatalkan)
        $kecuali = $request->integer('kecuali');
        if ($kecuali > 0) {
            DB::beginTransaction();
            try {
                if (($lama = Jurnal::query()->with('kontrak')->find($kecuali)) && $lama->bolehDiubah()) {
                    Fungsi::lepasCicilan($lama);
                }
                [$posisi, $bagian] = $hitung();
            } finally {
                DB::rollBack();
            }
        } else {
            [$posisi, $bagian] = $hitung();
        }

        return response()->json([
            'no_bukti' => Fungsi::nomorBukti('Angsuran', $data['tanggal']),
            'nama' => $kontrak->nama_peminjam,
            'wilayah' => $kontrak->kabupaten.', '.$kontrak->provinsi,
            'disalurkan' => $posisi['disalurkan'],
            'angsuran_bulanan' => Fungsi::rupiah($kontrak->cicilanperbln),
            'saldo_pokok' => Fungsi::rupiah($posisi['saldo_pokok']),
            'saldo_jasa' => Fungsi::rupiah($posisi['saldo_jasa']),
            'tunggakan' => Fungsi::rupiah($posisi['tunggakan']),
            'kolektibilitas' => $posisi['kolektibilitas'],
            'telat' => $posisi['telat'],
            'bagian' => $bagian ? array_map(fn ($v) => Fungsi::angka($v), $bagian) : null,
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, baru: true);

        $kontrak = Mitra::nomorAtauGagal($data['no_kontrak']);
        [$jumlah, $bagianManual, $galat] = $this->jumlahDanBagian($request, $data);
        if ($galat) {
            return back()->withInput()->withErrors($galat);
        }

        $jurnal = Fungsi::catatCicilan(
            $kontrak,
            $data['tanggal'],
            $jumlah,
            $data['kode_rekening'],
            $data['keterangan'] ?? null,
            'form:'.$data['token'], // mencegah tersimpan dua kali
            $request->user(),
            $bagianManual,
        );

        return redirect()->route('cicilan')->with('sukses', "Cicilan {$kontrak->no_kontrak} a.n. {$kontrak->nama_peminjam} sebesar ".Fungsi::rupiah($jumlah)." tercatat dengan jurnal {$jurnal->nobukti}.");
    }
}
