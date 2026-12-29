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
            $tgl = fn ($t) => \Illuminate\Support\Carbon::parse($t)->format('d/m/Y');
            $kosong = count($buku['baris']) + 9;

            return Fungsi::excel("Buku Besar {$akun->korek} {$dari} sd {$sampai}", [[
                'nama' => 'Buku Besar', 'judul' => ['PROGRAM KEMITRAAN DAN BINA LINGKUNGAN', 'MUTASI TRANSAKSI KEUANGAN', 'KODE REKENING : '.Fungsi::korek($akun->korek), 'POS REKENING : '.$akun->nama_asli,
                    'Transaksi Tgl '.$tgl($dari).' s/d '.$tgl($sampai)],
                'kolom' => ['NO', 'TANGGAL', 'NO.BUKTI', 'URAIAN', 'DEBET', 'KREDIT', 'SALDO'], 'lebar' => [7, 13, 34, 62, 20, 20, 22],
                'baris' => [
                    ['sel' => ['', '', '', 'Saldo Awal Tanggal : '.$tgl($dari), null, null, Fungsi::rp($buku['saldo_awal'])], 'gaya' => 'jumlah'],
                    ...array_map(fn ($b, $i) => [$i + 1, $tgl($b['tanggal']), $b['nobukti'], $b['keterangan'], Fungsi::rp($b['debet_sen']), Fungsi::rp($b['kredit_sen']), Fungsi::rp($b['saldo'])], $buku['baris'], array_keys($buku['baris'])),
                    ['sel' => ['', '', '', 'Jumlah', Fungsi::rp($buku['total_debet']), Fungsi::rp($buku['total_kredit']), Fungsi::rp($buku['saldo_akhir'])], 'gaya' => 'total'],
                ],
                'format' => ["E1:G{$kosong}" => '#,##0.00'],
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
