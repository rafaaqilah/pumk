<?php

namespace App\Http\Controllers;

use App\Models\Mitra;
use App\Models\Proposal;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Proposal: entry proposal calon Mitra Binaan dan pencatatan keputusan seleksi.
 * Alur status: Menunggu Survei → Sudah Disurvei → Diterima / Ditolak.
 * Rekomendasi petugas survei hanya bahan pertimbangan; keputusan akhir dari Manager
 * (untuk sementara dicatat oleh Unit TJSL melalui "Catat Keputusan").
 */
class ProposalController extends Controller
{
    /**
     * Nilai status di database (tidak diubah) → label yang tampil. Hanya 3 status di layar:
     * Menunggu Survei (belum diputuskan, termasuk yang surveinya sudah diinput), Diterima, Ditolak.
     */
    public const LABEL = [
        'Diajukan' => 'Menunggu Survei',
        'Disurvei' => 'Menunggu Survei',
        'Layak' => 'Menunggu Survei',
        'Tidak Layak' => 'Menunggu Survei',
        'Diterima' => 'Diterima',
        'Dikontrakkan' => 'Diterima',
        'Ditolak' => 'Ditolak',
    ];

    public const STATUS = ['Diajukan', 'Disurvei', 'Diterima', 'Ditolak', 'Dikontrakkan'];

    /** Pengelompokan status untuk kartu ringkasan, tab, dan filter. */
    public const KELOMPOK = [
        'menunggu' => ['label' => 'Menunggu Survei', 'status' => ['Diajukan', 'Disurvei', 'Layak', 'Tidak Layak'], 'ket' => 'Perlu ditinjau / diputuskan'],
        'diterima' => ['label' => 'Diterima', 'status' => ['Diterima', 'Dikontrakkan'], 'ket' => 'Disetujui untuk dibuatkan kontrak'],
        'ditolak' => ['label' => 'Ditolak', 'status' => ['Ditolak'], 'ket' => 'Tidak disetujui'],
    ];

    public static function label(string $status): string
    {
        return self::LABEL[$status] ?? $status;
    }

    public static function kelompok(string $status): string
    {
        foreach (self::KELOMPOK as $kunci => $k) {
            if (in_array($status, $k['status'], true)) {
                return $kunci;
            }
        }

        return 'menunggu';
    }

    public function index(Request $request): View
    {
        $filter = $request->validate([
            'kelompok' => ['nullable', Rule::in(['menunggu', 'diterima', 'ditolak'])],
            'tahun' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'cari' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:60'],
        ]);

        $dasar = fn () => Proposal::query()
            ->when($filter['tahun'] ?? null, fn ($q, $v) => $q->whereYear('tanggal', $v))
            ->when($filter['lokasi'] ?? null, fn ($q, $v) => $q->where('kabupaten', $v))
            ->when($filter['cari'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('nama', 'like', "%{$v}%")->orWhere('nomor', 'like', "%{$v}%")));

        // Mitra lama PKBL ikut tampil sebagai proposal yang sudah diterima (hanya dibaca dari tabel mitra, tidak disalin).
        $lama = fn () => Mitra::query()->proposalLama()->cari($filter['cari'] ?? null)
            ->when($filter['tahun'] ?? null, fn ($q, $v) => $q->whereRaw('YEAR('.Mitra::SQL_TGL_PROPOSAL.') = ?', [$v]))
            ->when($filter['lokasi'] ?? null, fn ($q, $v) => $q->wilayah(null, $v));

        // Daftar semua proposal (bisa disaring per status). Survei & keputusan dicatat di menu Survei.
        $gabungan = $dasar()->selectRaw("'baru' as sumber, id, tanggal as urut, tanggal as urut2")
            ->when($filter['kelompok'] ?? null, fn ($q, $v) => $q->whereIn('status', self::KELOMPOK[$v]['status']))->toBase();
        if (in_array($filter['kelompok'] ?? null, [null, 'diterima'], true)) {
            $gabungan->unionAll($lama()->selectRaw("'lama' as sumber, mitra.id, ".Mitra::SQL_TGL_PROPOSAL.' as urut, mitra.tglkontrak as urut2')->toBase());
        }
        $daftarProposal = DB::query()->fromSub($gabungan, 'g')
            ->orderByDesc('urut')->orderByDesc('urut2')->orderByDesc('id') // tanggal terbaru dulu, yang tidak tercatat di akhir
            ->paginate(25)->withQueryString();
        $id = $daftarProposal->getCollection()->groupBy('sumber')->map->pluck('id');
        $isi = [
            'baru' => Proposal::query()->with('kontrak')->findMany($id['baru'] ?? [])->keyBy('id'),
            'lama' => Mitra::query()->findMany($id['lama'] ?? [])->keyBy('id'),
        ];
        $daftarProposal->setCollection($daftarProposal->getCollection()->map(fn ($b) => $isi[$b->sumber][$b->id]));
        $jumlahLama = $lama()->count();

        $perStatus = $dasar()->selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        $jumlahKelompok = collect(self::KELOMPOK)->map(fn ($k) => (int) collect($k['status'])->sum(fn ($st) => $perStatus[$st] ?? 0));
        $jumlahKelompok['diterima'] += $jumlahLama;

        return view('proposal', [
            'daftarProposal' => $daftarProposal,
            'filter' => $filter,
            'jumlahKelompok' => $jumlahKelompok,
            'jumlahSemua' => (int) $perStatus->sum() + $jumlahLama,
            'jumlahLama' => $jumlahLama,
            'daftarTahun' => Proposal::query()->selectRaw('DISTINCT YEAR(tanggal) as th')->pluck('th')
                ->merge(Mitra::query()->proposalLama()->selectRaw('DISTINCT YEAR('.Mitra::SQL_TGL_PROPOSAL.') as th')->pluck('th'))
                ->filter()->map(fn ($th) => (int) $th)->unique()->sortDesc()->values()->all(),
            'rekapLokasi' => \App\Support\DataPkbl::rekapProposalGabungan(),
        ]);
    }

    /** Halaman form input (masih di menu yang sama). */
    public function tambah(Request $request): View
    {
        return $this->index($request)->with('halaman', 'form');
    }

    /** Aturan isian proposal (dipakai entry dan ubah). */
    private function validasi(Request $request): array
    {
        $wilayah = config('tjsl.wilayah');

        return $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today', Mitra::setelahPkbl()],
            'nama' => ['required', 'string', 'max:100'],
            'nama_usaha' => ['nullable', 'string', 'max:150'],
            'mulai_usaha' => ['nullable', 'date', 'before_or_equal:today'],
            'no_ktp' => ['nullable', 'digits_between:8,20'],
            'no_telp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]+$/'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'alamat_usaha' => ['nullable', 'string', 'max:255'],
            'provinsi' => ['required', Rule::in(array_keys($wilayah))],
            'kabupaten' => ['required', Rule::in($wilayah[$request->input('provinsi')] ?? [])],
            'sektor' => ['required', Rule::in(config('tjsl.sektor'))],
            'jenis' => ['required', Rule::in(['Baru', 'Lanjutan'])],
            'nilai_pengajuan' => ['required', 'string', 'max:30'],
        ], [
            'kabupaten.in' => 'Kabupaten/kota tidak sesuai provinsi yang dipilih.',
            'mulai_usaha.before_or_equal' => 'Tanggal mulai usaha tidak boleh melewati hari ini.',
        ]);
    }

    /** Periksa nilai pengajuan (lebih dari nol, tidak melebihi batas). Mengembalikan sen atau pesan galat. */
    private function periksaNilai(string $teks): int|string
    {
        $nilai = Fungsi::sen($teks);
        $maks = Fungsi::sen((string) config('tjsl.maks_pinjaman'));
        if ($nilai <= 0) {
            return 'Nilai pengajuan harus lebih dari nol.';
        }
        if ($nilai > $maks) {
            return 'Nilai pengajuan paling banyak '.Fungsi::rupiah($maks).'.';
        }

        return $nilai;
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);
        $nilai = $this->periksaNilai($data['nilai_pengajuan']);
        if (is_string($nilai)) {
            return back()->withInput()->withErrors(['nilai_pengajuan' => $nilai]);
        }

        $proposal = DB::transaction(fn () => Proposal::create(array_merge($data, [
            'nomor' => Fungsi::nomorProposal($data['tanggal']),
            'nilai_pengajuan' => Fungsi::desimal($nilai),
            'status' => 'Diajukan',
        ])));

        return redirect()->route('proposal')->with('sukses', "Proposal {$proposal->nomor} a.n. {$proposal->nama} berhasil dibuat.")
            ->with('langkah', [['Catat Survei', route('survei.tambah', ['proposal' => $proposal->id])]]);
    }

    /** Form ubah proposal (tanpa hapus). */
    /** Detail satu calon mitra: proposal → survei → keputusan → kontrak. */
    public function lihat(Proposal $proposal): View
    {
        $proposal->load(['survei' => fn ($q) => $q->orderByDesc('tanggal')->orderByDesc('id'), 'kontrak', 'penilai']);

        return view('proposal-lihat', ['p' => $proposal, 'label' => self::label($proposal->status), 'kelompok' => self::kelompok($proposal->status)]);
    }

    public function ubahForm(Request $request, Proposal $proposal): View
    {
        return $this->index($request)->with(['halaman' => 'form', 'ubah' => $proposal]);
    }

    public function ubah(Request $request, Proposal $proposal): RedirectResponse
    {
        $data = $this->validasi($request);
        $nilai = $this->periksaNilai($data['nilai_pengajuan']);
        if (is_string($nilai) && Fungsi::sen($data['nilai_pengajuan']) !== Fungsi::sen($proposal->nilai_pengajuan)) {
            return back()->withInput()->withErrors(['nilai_pengajuan' => $nilai]);
        }
        // Tanggal proposal tidak boleh setelah tanggal survei yang sudah dicatat
        $survei = $proposal->survei()->min('tanggal');
        if ($survei && \Illuminate\Support\Carbon::parse($data['tanggal'])->gt(\Illuminate\Support\Carbon::parse($survei))) {
            return back()->withInput()->withErrors(['tanggal' => 'Tanggal proposal tidak boleh setelah tanggal survei ('.Fungsi::tanggal($survei).').']);
        }

        DB::transaction(function () use ($proposal, $data) {
            $proposal->update(array_merge($data, ['nilai_pengajuan' => Fungsi::desimal(Fungsi::sen($data['nilai_pengajuan']))]));
            Fungsi::samakanDariProposal($proposal->fresh());
        });

        return redirect()->route('proposal')
            ->with('sukses', "Proposal {$proposal->nomor} a.n. {$proposal->nama} diperbarui."
                .($proposal->kontrak()->exists() ? ' Data Mitra Binaan '.$proposal->kontrak->no_kontrak.' ikut diperbarui.' : ''));
    }

    /** Proposal yang keputusannya masih boleh dicatat/diubah: sudah disurvei dan belum dibuatkan kontrak. */
    private function bolehDiputuskan(Proposal $proposal): bool
    {
        return in_array($proposal->status, ['Disurvei', 'Diterima', 'Ditolak', 'Layak', 'Tidak Layak'], true)
            && $proposal->survei()->exists() && ! $proposal->kontrak()->exists();
    }

    /** Form "Catat Keputusan" (keputusan Manager di luar sistem, dicatat Unit TJSL). */
    public function keputusanForm(Request $request, Proposal $proposal): View|RedirectResponse
    {
        if (! $this->bolehDiputuskan($proposal)) {
            return redirect()->route('proposal')->with('galat', "Keputusan proposal {$proposal->nomor} tidak bisa dicatat: proposal belum disurvei atau sudah dibuatkan kontrak.");
        }

        return $this->index($request)->with([
            'halaman' => 'keputusan',
            'putus' => $proposal->load(['survei' => fn ($q) => $q->orderByDesc('tanggal')->orderByDesc('id')]),
        ]);
    }

    public function keputusan(Request $request, Proposal $proposal): RedirectResponse
    {
        if (! $this->bolehDiputuskan($proposal)) {
            return redirect()->route('proposal')->with('galat', "Keputusan proposal {$proposal->nomor} tidak bisa dicatat: proposal belum disurvei atau sudah dibuatkan kontrak.");
        }

        $request->merge(['id_putus' => $proposal->id]); // agar pop-up terbuka lagi bila ada galat
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['Diterima', 'Ditolak'])],
            'tanggal_keputusan' => ['required', 'date', 'before_or_equal:today'],
            'nilai_disetujui' => ['nullable', 'required_if:keputusan,Diterima', 'string', 'max:30'],
            'catatan_kelayakan' => ['nullable', 'required_if:keputusan,Ditolak', 'string', 'max:1000'],
            'id_putus' => ['nullable', 'integer'],
        ], [
            'nilai_disetujui.required_if' => 'Nilai yang disetujui wajib diisi bila proposal diterima.',
            'catatan_kelayakan.required_if' => 'Alasan wajib diisi bila proposal ditolak.',
            'tanggal_keputusan.before_or_equal' => 'Tanggal keputusan tidak boleh melewati hari ini.',
        ]);

        // Urutan alur: keputusan tidak boleh sebelum tanggal survei terakhir
        $tanggalSurvei = $proposal->survei()->max('tanggal');
        if ($tanggalSurvei && \Illuminate\Support\Carbon::parse($data['tanggal_keputusan'])->lt(\Illuminate\Support\Carbon::parse($tanggalSurvei)->startOfDay())) {
            return back()->withInput()->withErrors(['tanggal_keputusan' => 'Tanggal keputusan tidak boleh sebelum tanggal survei ('.Fungsi::tanggal($tanggalSurvei).').']);
        }

        $nilai = null;
        if ($data['keputusan'] === 'Diterima') {
            $nilai = Fungsi::sen($data['nilai_disetujui']);
            $maks = Fungsi::sen(config('tjsl.maks_pinjaman'));
            if ($nilai <= 0) {
                return back()->withInput()->withErrors(['nilai_disetujui' => 'Nilai yang disetujui harus lebih dari nol.']);
            }
            if ($nilai > $maks) {
                return back()->withInput()->withErrors(['nilai_disetujui' => 'Nilai yang disetujui paling banyak '.Fungsi::rupiah($maks).'.']);
            }
        }

        $proposal->update([
            'status' => $data['keputusan'],
            'tanggal_keputusan' => $data['tanggal_keputusan'],
            'nilai_disetujui' => $nilai !== null ? Fungsi::desimal($nilai) : null,
            'catatan_kelayakan' => $data['catatan_kelayakan'] ?? null,
            'dinilai_oleh' => $request->user()->id,
        ]);

        $pesan = "Keputusan proposal {$proposal->nomor} a.n. {$proposal->nama}: {$data['keputusan']}"
            .($nilai !== null ? ' dengan nilai disetujui '.Fungsi::rupiah($nilai) : '').'.';

        return redirect()->route('survei', ['tab' => 'keputusan'])->with('sukses', $pesan)
            ->with('langkah', $data['keputusan'] === 'Diterima' ? [['Buat Kontrak', route('kontrak.tambah', ['proposal' => $proposal->id])]] : null);
    }
}
