<?php

namespace App\Http\Controllers;

use App\Models\Jaminan;
use App\Models\Mitra;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Menu Jaminan: penerimaan dan pengembalian dokumen jaminan per kontrak.
 * Jaminan hanya boleh dikembalikan bila kontrak sudah lunas.
 */
class JaminanController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Disimpan,Dikembalikan,Tidak tercatat'],
        ]);

        $daftarJaminan = Jaminan::query()->with('kontrak')
            ->when($filter['cari'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('nama_jaminan', 'like', "%{$v}%")->orWhereHas('kontrak', fn ($k) => $k->cari($v))))
            ->when(($filter['status'] ?? null) === 'Disimpan', fn ($q) => $q->whereNull('tanggal_kembali')->whereNotNull('tanggal_terima'))
            ->when(($filter['status'] ?? null) === 'Tidak tercatat', fn ($q) => $q->whereNull('tanggal_kembali')->whereNull('tanggal_terima'))
            ->when(($filter['status'] ?? null) === 'Dikembalikan', fn ($q) => $q->whereNotNull('tanggal_kembali'))
            ->orderByDesc('tanggal_terima')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        // Pilihan kontrak: kontrak aktif yang BELUM punya jaminan (agar daftar tidak menumpuk).
        // Jaminan tambahan untuk kontrak yang sama ditambahkan lewat tautan "Tambah jaminan lain" (?kontrak=...).
        $tambahan = $request->string('kontrak')->toString();
        $pilihanKontrak = Mitra::query()->status('Aktif')
            ->where(fn ($q) => $q->doesntHave('daftarJaminan')->when($tambahan !== '', fn ($w) => $w->orWhere(fn ($x) => $x->bernomor([$tambahan]))))
            ->orderBy('nokontrak')->get(['id', 'nokontrak', 'nama_peminjam']);

        return view('jaminan', [
            'daftarJaminan' => $daftarJaminan,
            'filter' => $filter,
            'pilihanKontrak' => $pilihanKontrak,
        ]);
    }

    /** Halaman form input (masih di menu yang sama). */
    public function tambah(Request $request): View
    {
        return $this->index($request)->with('halaman', 'form');
    }

    /** Form ubah jaminan (tanpa hapus). */
    public function ubahForm(Request $request, Jaminan $jaminan): View
    {
        return $this->index($request)->with(['halaman' => 'form', 'ubah' => $jaminan->load('kontrak')]);
    }

    /** Nama dan tanggal masuk jaminan lama tidak tercatat di PKBL, jadi boleh tetap kosong saat diubah. */
    private function aturan(bool $bolehKosong = false, ?string $terima = null, bool $namaWajib = true): array
    {
        return [
            'nama_jaminan' => [$namaWajib ? 'required' : 'nullable', 'string', 'max:150'],
            'jenis' => ['required', 'string', 'max:50'],
            'tempat_simpan' => ['nullable', 'string', 'max:255'],
            'alamat_jaminan' => ['nullable', 'string', 'max:255'],
            'tanggal_terima' => [$bolehKosong ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'tanggal_kembali' => ['nullable', 'date', 'before_or_equal:today', ...($bolehKosong && ! $terima ? [] : ['after_or_equal:tanggal_terima'])],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    private const PESAN = [
        'tanggal_terima.before_or_equal' => 'Tanggal masuk tidak boleh melewati hari ini.',
        'tanggal_kembali.after_or_equal' => 'Tanggal pengambilan tidak boleh sebelum tanggal masuk.',
        'tanggal_kembali.before_or_equal' => 'Tanggal pengambilan tidak boleh melewati hari ini.',
    ];

    /** Jaminan baru boleh diambil (dikembalikan) bila kontrak sudah lunas. */
    private function cekPengambilan(Mitra $kontrak, ?string $tanggalKembali): ?string
    {
        if (! $tanggalKembali) {
            return null;
        }
        $posisi = Fungsi::posisi($kontrak, now()->toDateString());

        return $posisi['lunas'] ? null : "Jaminan belum bisa diambil: kontrak {$kontrak->no_kontrak} masih bersaldo ".Fungsi::rupiah($posisi['saldo_jumlah']).'.';
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate(array_merge(['no_kontrak' => ['required', Mitra::harusAda()]], $this->aturan()), self::PESAN);
        $kontrak = Mitra::nomor($data['no_kontrak']);
        if ($galat = $this->cekPengambilan($kontrak, $data['tanggal_kembali'] ?? null)) {
            return back()->withInput()->withErrors(['tanggal_kembali' => $galat]);
        }

        DB::transaction(function () use ($data, $kontrak) {
            Jaminan::create(['id_mitra' => $kontrak->id] + $data);
            // Uraian jaminan disimpan di mitra.jaminan; jaminan berikutnya ditambahkan di belakangnya
            if (! empty($data['keterangan'])) {
                $kontrak->update(['jaminan' => trim(trim((string) $kontrak->jaminan).'; '.$data['keterangan'], '; ')]);
            }
        });

        return redirect()->route('jaminan')->with('sukses', "Jaminan {$data['jenis']} untuk kontrak {$data['no_kontrak']} berhasil dibuat.")
            ->with('langkah', [['Tambah jaminan lain untuk kontrak ini', route('jaminan.tambah', ['kontrak' => $data['no_kontrak']])]]);
    }

    public function ubah(Request $request, Jaminan $jaminan): RedirectResponse
    {
        $data = $request->validate($this->aturan($jaminan->tanggal_terima === null, $request->input('tanggal_terima'), filled($jaminan->nama_jaminan)), self::PESAN);
        $kembaliBerubah = ($data['tanggal_kembali'] ?? null) !== $jaminan->tanggal_kembali?->toDateString();
        if ($kembaliBerubah && $galat = $this->cekPengambilan($jaminan->kontrak, $data['tanggal_kembali'] ?? null)) {
            return back()->withInput()->withErrors(['tanggal_kembali' => $galat]);
        }

        DB::transaction(function () use ($jaminan, $data) {
            $jaminan->update($data);
            if ((string) ($data['keterangan'] ?? '') !== (string) $jaminan->keterangan) {
                $jaminan->kontrak->update(['jaminan' => (string) ($data['keterangan'] ?? '')]);
            }
        });

        return redirect()->route('jaminan')->with('sukses', "Jaminan {$jaminan->jenis} kontrak {$jaminan->no_kontrak} diperbarui.");
    }

    public function kembalikan(Request $request, Jaminan $jaminan): RedirectResponse
    {
        $data = $request->validate(['tanggal_kembali' => ['required', 'date', 'before_or_equal:today']]);

        $posisi = Fungsi::posisi($jaminan->kontrak, now()->toDateString());
        if (! $posisi['lunas']) {
            return back()->with('galat', "Jaminan belum bisa diambil: kontrak {$jaminan->no_kontrak} masih bersaldo ".Fungsi::rupiah($posisi['saldo_jumlah']).'.');
        }

        $jaminan->update($data);

        return back()->with('sukses', "Jaminan kontrak {$jaminan->no_kontrak} dicatat sudah diambil (dikembalikan).");
    }

    /** Detail satu jaminan beserta kontrak dan jaminan lain pada kontrak yang sama. */
    public function lihat(Jaminan $jaminan): View
    {
        $jaminan->load('kontrak.daftarJaminan');

        return view('jaminan-lihat', ['j' => $jaminan, 'k' => $jaminan->kontrak]);
    }
}
