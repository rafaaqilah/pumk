<?php

namespace App\Http\Controllers;

use App\Support\Fungsi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Menu Neraca Saldo: saldo awal, mutasi, dan saldo akhir semua akun per bulan.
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
        $dari = Carbon::parse($periode.'-01')->toDateString();
        $sampai = Carbon::parse($periode.'-01')->endOfMonth()->toDateString();

        if ($request->query('unduh') === 'excel') {
            $n = Fungsi::neracaSaldo($dari, $sampai);
            $kol = ['awal_debet', 'awal_kredit', 'debet', 'kredit', 'akhir_debet', 'akhir_kredit'];

            return Fungsi::excel('Neraca Saldo '.$periode, [[
                'nama' => 'Neraca Saldo', 'judul' => ['NERACA SALDO', 'Periode '.Fungsi::tanggal($dari, 'F Y')],
                'kolom' => ['Kode', 'Nama akun', 'Golongan', 'Saldo awal debet', 'Saldo awal kredit', 'Mutasi debet', 'Mutasi kredit', 'Saldo akhir debet', 'Saldo akhir kredit'],
                'baris' => [
                    ...array_map(fn ($b) => array_merge([$b['akun']->korek, $b['akun']->nama, $b['akun']->golongan], array_map(fn ($k) => Fungsi::rp($b[$k]), $kol)), $n['baris']),
                    ['sel' => array_merge(['', 'Total', ''], array_map(fn ($k) => Fungsi::rp($n['total'][$k]), $kol)), 'gaya' => 'total'],
                ],
            ]]);
        }

        return view('neraca-saldo', [
            'neraca' => Fungsi::neracaSaldo($dari, $sampai),
            'periode' => $periode,
        ]);
    }
}
