<?php

namespace App\Http\Controllers;

use App\Models\Mitra;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Mitra Binaan: daftar mitra yang sudah diterima (sudah punya kontrak).
 * Satu baris = satu nomor kontrak (mitra tidak punya ID tersendiri).
 * Kontrak baru dibuat di menu Kontrak; di sini hanya lihat dan ubah identitas mitra.
 */
class MitraBinaanController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', 'string', 'max:40'],
            'kabupaten' => ['nullable', 'string', 'max:60'],
            'sektor' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', Rule::in(KontrakController::STATUS)],
        ]);

        $daftarMitra = Mitra::query()
            ->cari($filter['cari'] ?? null)
            ->wilayah($filter['provinsi'] ?? null, $filter['kabupaten'] ?? null)
            ->sektor($filter['sektor'] ?? null)
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->status($v))
            ->with('penyaluran')
            ->orderByDesc('tglkontrak')->orderBy('nokontrak')
            ->paginate(25)->withQueryString();

        // Jumlah per status (Aktif = masih mencicil, Lunas = sudah selesai) untuk tab
        $jumlahStatus = Mitra::query()
            ->cari($filter['cari'] ?? null)
            ->wilayah($filter['provinsi'] ?? null, $filter['kabupaten'] ?? null)
            ->sektor($filter['sektor'] ?? null)
            ->selectRaw(Mitra::SQL_STATUS.' as status_kontrak, count(*) as jumlah')->groupBy('status_kontrak')->toBase()->pluck('jumlah', 'status_kontrak');

        return view('mitra-binaan', [
            'jumlahStatus' => $jumlahStatus,
            'daftarMitra' => $daftarMitra,
            'filter' => $filter,
            'ubah' => $request->filled('ubah') ? Mitra::nomor((string) $request->string('ubah')) : null,
        ]);
    }

    /** Kontrak baru sekarang dibuat di menu Kontrak (alur: Proposal → Survei → Kontrak). */
    public function tambah(Request $request): RedirectResponse
    {
        return redirect()->route('kontrak.tambah', array_filter(['proposal' => $request->integer('proposal') ?: null]));
    }

    /** Overview lengkap data Mitra Binaan (bisa dicetak). */
    public function lihat(Mitra $kontrak): View
    {
        $kontrak->load(['proposal', 'penyaluran', 'daftarJaminan', 'pengguna']);
        $hariIni = now()->toDateString();
        $posisi = Fungsi::posisi($kontrak, $hariIni);

        return view('mitra-lihat', [
            'm' => $kontrak,
            'pkbl' => \App\Support\DataPkbl::mitra($kontrak),
            'posisi' => $posisi,
            'jatuhTempo' => Fungsi::jatuhTempoAkhir($kontrak),
            'realisasi' => Fungsi::tanggalRealisasi($kontrak),
            'bermasalah' => Fungsi::tanggalBermasalah($posisi, $hariIni),
        ]);
    }

    /** Halaman form ubah (masih di menu yang sama). */
    public function ubahForm(Request $request, Mitra $kontrak): View|RedirectResponse
    {
        // Mitra dari proposal: datanya diubah di tempat asalnya, menu Proposal
        if ($kontrak->id_proposal) {
            return redirect()->route('proposal.edit', $kontrak->id_proposal);
        }
        $request->merge(['ubah' => $kontrak->no_kontrak]);

        return $this->index($request)->with('halaman', 'form');
    }

    public function ubah(Request $request, Mitra $kontrak): RedirectResponse
    {
        if ($kontrak->id_proposal) {
            return redirect()->route('proposal.edit', $kontrak->id_proposal)->with('galat', 'Data mitra ini berasal dari proposal, jadi diubah di menu Proposal.');
        }
        $data = $request->validate(self::aturanIdentitas($request), [
            'kabupaten.in' => 'Kabupaten/kota tidak sesuai provinsi yang dipilih.',
        ]);

        DB::transaction(function () use ($kontrak, $data) {
            $kontrak->update($data);
            Fungsi::samakanDariKontrak($kontrak->fresh());
        });

        return redirect()->route('mitra.lihat', $kontrak)->with('sukses', "Data Mitra Binaan {$kontrak->no_kontrak} diperbarui.");
    }

    /** @return array<string, mixed> */
    public static function aturanIdentitas(Request $request): array
    {
        $wilayah = config('tjsl.wilayah');

        return [
            'nama_mitra' => ['required', 'string', 'max:100'],
            'nama_usaha' => ['nullable', 'string', 'max:150'],
            'no_ktp' => ['nullable', 'digits_between:8,20'],
            'no_telp' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+\-\s\/]+$/'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'alamat_usaha' => ['nullable', 'string', 'max:255'],
            'mulai_usaha' => ['nullable', 'date', 'before_or_equal:today'],
            'provinsi' => ['required', Rule::in(array_keys($wilayah))],
            'kabupaten' => ['required', Rule::in($wilayah[$request->input('provinsi')] ?? [])],
            'sektor' => ['required', Rule::in(config('tjsl.sektor'))],
        ];
    }
}
