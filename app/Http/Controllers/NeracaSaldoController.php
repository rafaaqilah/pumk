<?php

namespace App\Http\Controllers;

use App\Support\Fungsi;
use App\Support\LaporanSistem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Menu Neraca Saldo: saldo tahun lalu, mutasi sejak Januari, dan saldo semua akun per bulan (susunan contoh perusahaan).
 */
class NeracaSaldoController extends Controller
{
    public function index(Request $request): View|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        if ($bulan = $request->validate(['bulan_laporan' => ['nullable', 'date_format:Y-m']])['bulan_laporan'] ?? null) {
            return redirect()->route('neraca-saldo', ['periode' => $bulan]);
        }
        if ($request->query('sumber') === 'pkbl') {
            return app(ArsipLaporanController::class)->tampil($request, 'neraca-saldo');
        }

        $dipilih = $request->validate(['periode' => ['nullable', 'date_format:Y-m']])['periode'] ?? null;
        if ($pkbl = ArsipLaporanController::periodePkbl($request, 'neraca-saldo', $dipilih ? array_map('intval', explode('-', $dipilih)) : null)) {
            return app(ArsipLaporanController::class)->tampil($request->merge(['periode' => sprintf('%d-%02d', ...$pkbl)]), 'neraca-saldo');
        }
        $periode = $dipilih ?? Fungsi::tanggalData()->format('Y-m');
        $sampai = Carbon::parse($periode.'-01')->endOfMonth()->toDateString();
        $neraca = LaporanSistem::neracaSaldo($sampai);

        if ($request->query('unduh') === 'excel') {
            return self::excel($neraca, $sampai);
        }

        return view('neraca-saldo', ['neraca' => $neraca, 'periode' => $periode, 'sampai' => $sampai]);
    }

    /** Excel dengan susunan yang sama dengan contoh: NO, KOREK, URAIAN, saldo tahun lalu, DEBET, KREDIT, SALDO. */
    public static function excel(array $neraca, string $sampai): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return Fungsi::excel('Neraca Saldo '.substr($sampai, 0, 7), [[
            'nama' => 'Neraca Saldo', 'judul' => ['PROGRAM KEMITRAAN & BINA LINGKUNGAN', 'NERACA SALDO', 'PER '.mb_strtoupper(Fungsi::tanggal($sampai, 'd M Y'))],
            'kolom' => ['NO', 'KOREK', 'URAIAN', (string) $neraca['tahun'], 'DEBET', 'KREDIT', 'SALDO'], 'lebar' => [8, 14, 48, 20, 20, 20, 20],
            'baris' => array_map(fn ($b, $i) => ['sel' => [$i + 1, $b['korek'] === '' ? '' : Fungsi::korek($b['korek']), $b['nama'], ...array_map(fn ($v) => Fungsi::rp($v), $b['nilai'])], 'gaya' => $b['induk'] ? 'jumlah' : null],
                $neraca['baris'], array_keys($neraca['baris'])),
        ]]);
    }
}
