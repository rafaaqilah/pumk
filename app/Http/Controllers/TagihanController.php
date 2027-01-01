<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatatPenagihanRequest;
use App\Http\Requests\UnggahBuktiPenagihanRequest;
use App\Models\BuktiPenagihan;
use App\Models\Mitra;
use App\Models\Penagihan;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Tunggakan & Surat Tagih: daftar Mitra Binaan yang menunggak, monitoring penagihan
 * (kapan terakhir di-WhatsApp/telepon/dikunjungi), penerbitan surat tagih, dan cetak surat.
 */
class TagihanController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', Rule::in(array_keys(config('tjsl.wilayah')))],
            'kabupaten' => ['nullable', 'string', 'max:60'],
            'kolektibilitas' => ['nullable', Rule::in(array_keys(config('tjsl.kolektibilitas')))],
            'tab' => ['nullable', Rule::in(['tunggakan', 'surat', 'riwayat'])],
        ]);
        $tanggal = now()->toDateString();

        $menunggak = Fungsi::daftarPosisi($tanggal, $filter)
            ->filter(fn ($b) => $b['posisi']['tunggakan'] > 0)
            ->sortByDesc(fn ($b) => $b['posisi']['telat'])->values();

        $terakhir = Penagihan::query()->whereIn('id_mitra', $menunggak->pluck('kontrak.id'))
            ->orderByDesc('tanggal')->orderByDesc('id')->get()->groupBy('id_mitra');

        return view('tagihan', [
            'menunggak' => $menunggak,
            'terakhir' => $terakhir,
            'suratTerbit' => Penagihan::query()->where('cara', 'Surat')->with(['kontrak', 'bukti'])->orderByDesc('tanggal')->orderByDesc('id')->paginate(20, ['*'], 'hal_surat')->withQueryString(),
            'riwayat' => Penagihan::query()->with(['kontrak', 'pembuat', 'bukti'])->orderByDesc('tanggal')->orderByDesc('id')->paginate(25, ['*'], 'hal_riwayat')->withQueryString(),
            // Tanggal penagihan yang tercatat di PKBL (tidak sebelum kontraknya), hanya dibaca dari tabel mitra
            'riwayatPkbl' => Mitra::query()->where('tglkontrak', '<=', Mitra::AKHIR_PKBL)->whereBetween('tglpenagihan', ['1980-01-01', Mitra::AKHIR_PKBL])
                ->whereColumn('tglpenagihan', '>=', 'tglkontrak')->orderByDesc('tglpenagihan')->orderByDesc('id')->get(),
            'filter' => $filter,
            'tab' => $filter['tab'] ?? 'tunggakan',
        ]);
    }

    /** Halaman form catat penagihan untuk satu kontrak. */
    public function formCatat(Mitra $kontrak): View
    {
        return view('tagihan', [
            'formCatat' => true,
            'kontrak' => $kontrak,
            'posisi' => Fungsi::posisi($kontrak, now()->toDateString()),
            'riwayatKontrak' => Penagihan::query()->with('bukti')->where('id_mitra', $kontrak->id)->orderByDesc('tanggal')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    /** Catat penagihan lewat WhatsApp, telepon, atau kunjungan, beserta bukti penagihan. */
    public function catat(CatatPenagihanRequest $request): RedirectResponse
    {
        $data = collect($request->validated())->except('bukti')->all();
        $kontrak = Mitra::nomorAtauGagal($data['no_kontrak']);
        $posisi = Fungsi::posisi($kontrak, $data['tanggal']);

        // Data penagihan + file bukti dalam satu transaksi: bila unggah gagal, penagihan tidak tersimpan
        $this->dalamTransaksi(function (array &$tersimpan) use ($data, $kontrak, $posisi, $request) {
            $penagihan = Penagihan::create(['id_mitra' => $kontrak->id] + $data + [
                'tunggakan' => Fungsi::desimal($posisi['tunggakan']),
                'telat' => $posisi['telat'],
                'kolektibilitas' => $posisi['kolektibilitas'],
                'dibuat_oleh' => $request->user()->id,
            ]);
            $this->simpanBukti($penagihan, $request->file('bukti', []), $request->user()->id, $tersimpan);
            $this->tanggalTerakhir($kontrak, $data['tanggal']);
        });

        return redirect()->route('tagihan')->with('sukses', "Penagihan {$data['cara']} ke {$kontrak->nama_peminjam} ({$kontrak->no_kontrak}) tercatat.");
    }

    /** Unggah bukti untuk penagihan yang sudah ada (scan/foto surat tagih yang dikirim). */
    public function unggahBukti(UnggahBuktiPenagihanRequest $request, Penagihan $penagihan): RedirectResponse
    {
        $this->dalamTransaksi(function (array &$tersimpan) use ($penagihan, $request) {
            $this->simpanBukti($penagihan, $request->file('bukti', []), $request->user()->id, $tersimpan);
        });

        return back()->with('sukses', 'Bukti '.($penagihan->nomor_surat ? 'surat '.$penagihan->nomor_surat : 'penagihan').' berhasil diunggah.');
    }

    /** Buka/unduh file bukti penagihan (hanya pegawai Unit TJSL, dibatasi middleware route). */
    public function lihatBukti(BuktiPenagihan $bukti): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $disk = Storage::disk('penagihan');
        abort_unless($disk->exists($bukti->path), 404, 'File bukti tidak ditemukan.');

        return $disk->response($bukti->path, $bukti->nama_file, ['Content-Type' => $bukti->mime]);
    }

    /**
     * Jalankan simpan data + file dalam satu DB transaction. File yang sudah tertulis
     * dihapus lagi bila terjadi kegagalan, supaya tidak ada file yatim.
     */
    private function dalamTransaksi(callable $kerja): void
    {
        $tersimpan = [];
        try {
            DB::transaction(function () use ($kerja, &$tersimpan) {
                $kerja($tersimpan);
            });
        } catch (\Throwable $e) {
            if ($tersimpan) {
                Storage::disk('penagihan')->delete($tersimpan);
            }
            report($e);
            throw ValidationException::withMessages(['bukti' => 'Bukti penagihan gagal disimpan, data penagihan tidak dicatat. Silakan coba lagi.']);
        }
    }

    /** @param  array<int, UploadedFile>  $files  @param  array<int, string>  $tersimpan */
    private function simpanBukti(Penagihan $penagihan, array $files, ?int $idUser, array &$tersimpan): void
    {
        foreach ($files as $file) {
            $path = $file->store((string) $penagihan->id, 'penagihan');
            if (! $path) {
                throw new \RuntimeException('Gagal menyimpan file bukti penagihan.');
            }
            $tersimpan[] = $path;
            BuktiPenagihan::create([
                'id_penagihan' => $penagihan->id,
                'nama_file' => mb_substr($file->getClientOriginalName(), 0, 255),
                'path' => $path,
                'mime' => $file->getMimeType() ?: $file->getClientMimeType(),
                'ukuran' => $file->getSize(),
                'diunggah_oleh' => $idUser,
            ]);
        }
    }

    /** Tanggal penagihan terakhir juga disimpan di tabel mitra (kolom bawaan PKBL). */
    private function tanggalTerakhir(Mitra $kontrak, string $tanggal): void
    {
        if ($kontrak->tglpenagihan === null || $kontrak->tglpenagihan->toDateString() < $tanggal) {
            $kontrak->update(['tglpenagihan' => $tanggal]);
        }
    }

    /** Terbitkan surat tagih bernomor untuk satu kontrak. */
    public function terbitkan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'no_kontrak' => ['required', Mitra::harusAda()],
            'tanggal' => ['required', 'date', 'before_or_equal:today', Mitra::setelahPkbl()],
        ]);
        $kontrak = Mitra::nomorAtauGagal($data['no_kontrak']);
        $posisi = Fungsi::posisi($kontrak, $data['tanggal']);
        if ($posisi['tunggakan'] <= 0) {
            return back()->with('galat', "Kontrak {$kontrak->no_kontrak} tidak punya tunggakan, surat tagih tidak perlu diterbitkan.");
        }

        $surat = DB::transaction(function () use ($data, $kontrak, $posisi, $request) {
            $awalan = 'ST-'.Carbon::parse($data['tanggal'])->format('Y/m').'/';
            $terakhir = Penagihan::query()->where('nomor_surat', 'like', $awalan.'%')->lockForUpdate()->max('nomor_surat');
            $urut = $terakhir ? (int) substr($terakhir, -3) + 1 : 1;

            $this->tanggalTerakhir($kontrak, $data['tanggal']);

            return Penagihan::create([
                'id_mitra' => $kontrak->id,
                'tanggal' => $data['tanggal'],
                'cara' => 'Surat',
                'nomor_surat' => $awalan.str_pad((string) $urut, 3, '0', STR_PAD_LEFT),
                'surat_ke' => Penagihan::query()->where('id_mitra', $kontrak->id)->where('cara', 'Surat')->count() + 1,
                'tunggakan' => Fungsi::desimal($posisi['tunggakan']),
                'telat' => $posisi['telat'],
                'kolektibilitas' => $posisi['kolektibilitas'],
                'dibuat_oleh' => $request->user()->id,
            ]);
        });

        return redirect()->route('tagihan', ['tab' => 'surat'])->with('sukses', "Surat tagih {$surat->nomor_surat} untuk {$kontrak->nama_peminjam} diterbitkan. Klik Cetak untuk mencetak.");
    }

    public function cetak(Penagihan $surat): View
    {
        abort_unless($surat->cara === 'Surat', 404);
        $kontrak = $surat->kontrak;

        return view('tagihan', [
            'cetak' => $surat,
            'kontrak' => $kontrak,
            'posisi' => Fungsi::posisi($kontrak, $surat->tanggal->toDateString()),
        ]);
    }
}
