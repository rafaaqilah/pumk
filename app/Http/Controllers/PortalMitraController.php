<?php

namespace App\Http\Controllers;

use App\Models\Konfirmasi;
use App\Models\KritikSaran;
use App\Models\User;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal Mitra Binaan (login dengan nomor kontrak): Beranda, Konfirmasi Pembayaran,
 * Kartu Piutang, Kritik & Saran. Konfirmasi masuk ke menu Verifikasi Konfirmasi dan
 * kritik/saran masuk ke menu Kritik & Saran di panel Tim TJSL.
 */
class PortalMitraController extends Controller
{
    public function beranda(Request $request): View
    {
        return $this->tampilkan($request, 'beranda');
    }

    public function konfirmasi(Request $request): View
    {
        return $this->tampilkan($request, 'konfirmasi');
    }

    public function kartu(Request $request): View
    {
        return $this->tampilkan($request, 'kartu');
    }

    public function kritik(Request $request): View
    {
        return $this->tampilkan($request, 'kritik');
    }

    private function tampilkan(Request $request, string $halaman): View
    {
        $pengguna = $request->user();
        $kontrak = $pengguna->kontrak;
        abort_unless($kontrak, 404, 'Akun ini belum terhubung dengan kontrak.');

        $kartu = Fungsi::kartuPiutang($kontrak->load('penagihan'), now()->toDateString());

        return view('portal-mitra', [
            'halaman' => $halaman,
            'kontrak' => $kontrak,
            'kartu' => $kartu,
            'konfirmasi' => Konfirmasi::query()->where('id_user', $pengguna->id)->orderByDesc('created_at')->limit(20)->get(),
            'kritik' => KritikSaran::query()->where('id_user', $pengguna->id)->orderByDesc('created_at')->get(),
            'ringkasan' => $this->ringkasan($kontrak, $kartu, $pengguna->id),
        ]);
    }

    /**
     * Angka tambahan untuk tampilan Beranda (tanpa mengubah rumus Kartu Piutang):
     * semua angka uang tetap diambil dari Fungsi::kartuPiutang(), di sini hanya diturunkan.
     */
    private function ringkasan($kontrak, array $kartu, int $idPengguna): array
    {
        $berikut = $kartu['berikutnya'];
        $tenor = (int) $kontrak->lama_pinjam;

        return [
            // sisa hari = jatuh tempo angsuran berikutnya - hari ini (negatif = sudah lewat)
            'sisa_hari' => $berikut ? (int) now()->startOfDay()->diffInDays($berikut['jatuh_tempo']->copy()->startOfDay(), false) : null,
            // persen lunas = angsuran lunas / tenor x 100
            'persen_angsuran' => $tenor > 0 ? (int) floor($kartu['lunas_ke'] / $tenor * 100) : 0,
            // angsuran yang konfirmasinya masih menunggu verifikasi Unit TJSL
            'menunggu_ke' => Konfirmasi::query()->where('id_user', $idPengguna)->where('status', 'Menunggu')
                ->whereNotNull('angsuran_ke')->pluck('angsuran_ke')->map(fn ($k) => (int) $k)->unique()->values()->all(),
        ];
    }

    public function kirimKonfirmasi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tanggal_bayar' => ['required', 'date', 'before_or_equal:today', \App\Models\Mitra::setelahPkbl()],
            'jumlah' => ['required', 'string', 'max:30'],
            'bukti' => ['required', 'file', 'mimes:'.config('tjsl.bukti.mimes'), 'max:'.config('tjsl.bukti.maks_kb')],
            'token' => ['required', 'uuid'],
        ], [
            'bukti.mimes' => 'Bukti harus berupa file JPG, PNG, atau PDF.',
            'bukti.max' => 'Ukuran bukti maksimal 2 MB.',
            'bukti.required' => 'Bukti transfer wajib diunggah.',
        ]);

        $jumlah = Fungsi::sen($data['jumlah']);
        if ($jumlah <= 0) {
            return back()->withInput()->withErrors(['jumlah' => 'Jumlah pembayaran harus lebih dari nol.']);
        }

        if (! Konfirmasi::query()->where('token', $data['token'])->exists()) {
            $path = $request->file('bukti')->store('', config('tjsl.bukti.disk'));
            DB::transaction(fn () => Konfirmasi::firstOrCreate(['token' => $data['token']], [
                'id_user' => $request->user()->id,
                'angsuran_ke' => $this->angsuranDibayar($request->user()),
                'tanggal_bayar' => $data['tanggal_bayar'],
                'jumlah' => Fungsi::desimal($jumlah),
                'bank_pengirim' => 'BRI', // Perusahaan dan Mitra Binaan sama-sama memakai BRI
                'file_bukti' => $path,
                'status' => 'Menunggu',
            ]));
        }

        return redirect()->route('portal.konfirmasi')->with('sukses', 'Konfirmasi pembayaran terkirim ke Tim TJSL dan menunggu verifikasi.');
    }

    /**
     * Bulan cicilan untuk konfirmasi baru: cicilan paling awal yang belum lunas dan belum dikonfirmasi,
     * sama dengan urutan pelunasan di Kartu Piutang. Mitra tidak perlu memilih bulan.
     */
    private function angsuranDibayar(User $pengguna): ?int
    {
        if (! $pengguna->kontrak) {
            return null;
        }
        $menunggu = Konfirmasi::query()->where('id_user', $pengguna->id)->where('status', 'Menunggu')->pluck('angsuran_ke')->map(fn ($k) => (int) $k)->all();

        return collect(Fungsi::kartuPiutang($pengguna->kontrak, now()->toDateString())['jadwal'])
            ->first(fn ($a) => $a['status'] !== 'Lunas' && ! in_array((int) $a['ke'], $menunggu, true))['ke'] ?? null;
    }

    public function kirimKritik(Request $request): RedirectResponse
    {
        $data = $request->validate(['isi' => ['required', 'string', 'min:5', 'max:2000']]);
        KritikSaran::create(['id_user' => $request->user()->id, 'isi' => $data['isi'], 'status' => 'Baru']);

        return redirect()->route('portal.kritik')->with('sukses', 'Terima kasih, kritik dan saran Anda terkirim ke Tim TJSL.');
    }

    public function bukti(Request $request, Konfirmasi $konfirmasi): StreamedResponse
    {
        abort_unless($konfirmasi->id_user === $request->user()->id, 403);
        $disk = Storage::disk(config('tjsl.bukti.disk'));
        abort_unless($disk->exists($konfirmasi->file_bukti), 404);

        return $disk->response($konfirmasi->file_bukti);
    }
}
