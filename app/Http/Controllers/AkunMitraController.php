<?php

namespace App\Http\Controllers;

use App\Models\Mitra;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Menu Akun Mitra Binaan (master data): akun login Portal Mitra.
 * Username = nomor kontrak; kata sandi sementara diganti sendiri oleh mitra saat login pertama.
 */
class AkunMitraController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:sudah,belum,aktif,nonaktif'],
        ]);

        $daftar = Mitra::query()->cari($filter['cari'] ?? null)->with('pengguna')
            ->when(($filter['status'] ?? null) === 'belum', fn ($q) => $q->doesntHave('pengguna'))
            ->when(($filter['status'] ?? null) === 'sudah', fn ($q) => $q->has('pengguna'))
            ->when(($filter['status'] ?? null) === 'aktif', fn ($q) => $q->whereHas('pengguna', fn ($u) => $u->where('aktif', true)))
            ->when(($filter['status'] ?? null) === 'nonaktif', fn ($q) => $q->whereHas('pengguna', fn ($u) => $u->where('aktif', false)))
            ->orderBy('nokontrak')->paginate(30)->withQueryString();

        return view('akun-mitra', [
            'daftar' => $daftar,
            'filter' => $filter,
            'belumPunya' => Mitra::query()->status('Aktif')->doesntHave('pengguna')->count(),
            'jumlahAkun' => [
                'semua' => Mitra::query()->count(),
                'sudah' => Mitra::query()->has('pengguna')->count(),
                'belum' => Mitra::query()->doesntHave('pengguna')->count(),
                'nonaktif' => Mitra::query()->whereHas('pengguna', fn ($u) => $u->where('aktif', false))->count(),
            ],
        ]);
    }

    public function buat(Mitra $kontrak): RedirectResponse
    {
        if ($kontrak->pengguna()->exists()) {
            return back()->with('galat', "Kontrak {$kontrak->no_kontrak} sudah punya akun.");
        }
        $sandi = $this->sandiSementara();
        User::create([
            'nama' => $kontrak->nama_peminjam, 'username' => $kontrak->no_kontrak, 'password' => Hash::make($sandi),
            'peran' => User::MITRA, 'id_mitra' => $kontrak->id, 'aktif' => true, 'harus_ganti_password' => true,
            'sandi_sementara' => $sandi,
        ]);

        return back()->with('akun_baru', ['judul' => 'Akun berhasil dibuat', 'daftar' => [[$kontrak->no_kontrak, $kontrak->nama_peminjam, $sandi]]]);
    }

    /** Buat akun untuk semua kontrak aktif yang belum punya akun sekaligus. */
    public function buatSemua(): RedirectResponse
    {
        $hasil = [];
        foreach (Mitra::query()->status('Aktif')->doesntHave('pengguna')->orderBy('nokontrak')->get() as $kontrak) {
            $sandi = $this->sandiSementara();
            User::create([
                'nama' => $kontrak->nama_peminjam, 'username' => $kontrak->no_kontrak, 'password' => Hash::make($sandi),
                'peran' => User::MITRA, 'id_mitra' => $kontrak->id, 'aktif' => true, 'harus_ganti_password' => true,
                'sandi_sementara' => $sandi,
            ]);
            $hasil[] = [$kontrak->no_kontrak, $kontrak->nama_peminjam, $sandi];
        }

        return $hasil
            ? back()->with('akun_baru', ['judul' => count($hasil).' akun berhasil dibuat', 'daftar' => $hasil])
            : back()->with('galat', 'Semua kontrak aktif sudah punya akun.');
    }

    public function reset(User $pengguna): RedirectResponse
    {
        abort_unless($pengguna->adalahMitra(), 404);
        $sandi = $this->sandiSementara();
        $pengguna->update(['password' => Hash::make($sandi), 'harus_ganti_password' => true, 'sandi_sementara' => $sandi]);

        return back()->with('akun_baru', ['judul' => 'Kata sandi berhasil direset', 'daftar' => [[$pengguna->username, $pengguna->nama, $sandi]]]);
    }

    public function status(User $pengguna): RedirectResponse
    {
        abort_unless($pengguna->adalahMitra(), 404);
        $pengguna->update(['aktif' => ! $pengguna->aktif]);

        return back()->with('sukses', "Akun {$pengguna->username} ".($pengguna->aktif ? 'diaktifkan' : 'dinonaktifkan').'.');
    }

    private function sandiSementara(): string
    {
        return 'Tjsl'.random_int(1000, 9999).Str::lower(Str::random(3));
    }
}
