<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Support\Fungsi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Menu Buku Besar: mutasi dan saldo berjalan satu akun pada rentang tanggal.
 */
class BukuBesarController extends Controller
{
    /** Akun gabungan (semua sektor) atau satu akun PKBL. */
    private function akun(string $kode): ?Akun
    {
        $laporan = Akun::untukLaporan();

        return $laporan[$kode] ?? Akun::kode($kode) ?? $laporan->first();
    }

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $data = $request->validate([
            'akun' => ['nullable', 'string', 'max:20'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $dari = $data['dari'] ?? (isset($data['sampai']) ? \Illuminate\Support\Carbon::parse($data['sampai']) : Fungsi::tanggalData())->startOfMonth()->toDateString();
        $sampai = $data['sampai'] ?? max($dari, Fungsi::tanggalData()->endOfMonth()->toDateString());
        $akun = $this->akun($data['akun'] ?? config('tjsl.akun.piutang'));

        if ($akun && $request->query('unduh') === 'excel') {
            $buku = Fungsi::bukuBesar($akun, $dari, $sampai);

            return Fungsi::excel("Buku Besar {$akun->korek} {$dari} sd {$sampai}", [[
                'nama' => 'Buku Besar', 'judul' => ['BUKU BESAR', "{$akun->korek} · {$akun->nama}", Fungsi::tanggal($dari, 'd F Y').' s.d. '.Fungsi::tanggal($sampai, 'd F Y')],
                'kolom' => ['Tanggal', 'No bukti', 'Jenis', 'NK', 'Keterangan', 'Debet', 'Kredit', 'Saldo'],
                'baris' => [
                    ['sel' => ['Saldo awal', '', '', '', '', null, null, Fungsi::rp($buku['saldo_awal'])], 'gaya' => 'jumlah'],
                    ...array_map(fn ($b) => [\Illuminate\Support\Carbon::parse($b['tanggal'])->format('d/m/Y'), $b['nobukti'], $b['jenis'], str_replace('/', '-', (string) $b['nokontrak']), $b['keterangan'],
                        Fungsi::rp($b['debet_sen']), Fungsi::rp($b['kredit_sen']), Fungsi::rp($b['saldo'])], $buku['baris']),
                    ['sel' => ['Jumlah / saldo akhir', '', '', '', '', Fungsi::rp($buku['total_debet']), Fungsi::rp($buku['total_kredit']), Fungsi::rp($buku['saldo_akhir'])], 'gaya' => 'total'],
                ],
            ]]);
        }

        return view('buku-besar', [
            'akun' => $akun,
            'buku' => $akun ? Fungsi::bukuBesar($akun, $dari, $sampai) : null,
            'dari' => $dari,
            'sampai' => $sampai,
            'pilihanAkun' => Fungsi::pilihanBukuBesar(),
        ]);
    }
}
