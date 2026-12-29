@php use App\Support\Fungsi; @endphp
<x-layouts.app judul="Buku Besar" :subjudul="$akun ? $akun->korek.' · '.$akun->nama.' · '.Fungsi::tanggal($dari).' s.d. '.Fungsi::tanggal($sampai) : ''">
    <x-slot:aksi>
            <x-tombol type="button" varian="sekunder" ikon="cetak" x-data x-on:click="window.print()">Cetak</x-tombol>
            <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
    </x-slot:aksi>
    <x-kartu rapat>
        <form method="GET" class="tj-filter print:hidden">
            <x-field name="akun" label="Kode Rekening" jenis="select" :kosong="false" :value="$akun?->korek" :opsi="$pilihanAkun" class="w-80" data-cari="Cari kode atau nama akun…" />
            <x-field name="dari" label="Dari" jenis="date" :value="$dari" />
            <x-field name="sampai" label="Sampai" jenis="date" :value="$sampai" />
            <x-tombol type="submit" ikon="cari">Tampilkan</x-tombol>
        </form>
        @if ($buku)
            @php $tgl = fn ($t) => \Illuminate\Support\Carbon::parse($t)->format('d/m/Y'); @endphp
            {{-- Susunan Kartu Perkiraan sesuai contoh perusahaan --}}
            <style>
                .bb { width: 100%; min-width: 860px; border-collapse: collapse; font-size: 13px; color: #1E293B; }
                .bb th { padding: 9px 8px; border: 1px solid #94A3B8; border-width: 1px 0; font-weight: 700; text-align: center; }
                .bb td { padding: 8px; border-bottom: 1px solid #94A3B8; border-left: 1px solid #E2E8F0; vertical-align: top; }
                .bb td:first-child { border-left: 0; }
                .bb .bb-angka { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
                .bb .bb-tebal td { font-weight: 700; }
                @media print { .bb { min-width: 0; font-size: 9.5px; } .bb td, .bb th { padding: 4px 5px; } .bb thead { display: table-header-group; } .bb tfoot { display: table-row-group; } .bb-gulir { overflow: visible !important; padding: 12px 0 0 !important; } .bb tr { break-inside: avoid; } }
            </style>
            <div class="px-6 pt-6 print:p-0">
                <x-laporan.kepala unit="Program Kemitraan dan Bina Lingkungan" judul="Mutasi Transaksi Keuangan" :tengah="false" style="margin-bottom: 0"
                    :baris="[['KODE REKENING', Fungsi::korek($akun->korek)], ['POS REKENING', $akun->nama_asli], 'Transaksi Tgl '.$tgl($dari).' s/d '.$tgl($sampai)]" />
            </div>
            <div class="bb-gulir overflow-x-auto px-6 pb-6 pt-4">
                <table class="bb">
                    <thead><tr><th>NO</th><th>TANGGAL</th><th>NO.BUKTI</th><th>URAIAN</th><th>DEBET</th><th>KREDIT</th><th>SALDO</th></tr></thead>
                    <tbody>
                        <tr class="bb-tebal"><td colspan="6" class="bb-angka" style="font-weight: 400">Saldo Awal Tanggal : {{ $tgl($dari) }}</td><td class="bb-angka">{{ Fungsi::duaDesimal($buku['saldo_awal']) }}</td></tr>
                        @forelse ($buku['baris'] as $i => $b)
                            <tr>
                                <td class="bb-angka">{{ $i + 1 }}</td>
                                <td class="whitespace-nowrap">{{ $tgl($b['tanggal']) }}</td>
                                <td style="word-break: break-word; overflow-wrap: anywhere; min-width: 110px"><a class="hover:underline" href="{{ route('jurnal', ['lihat' => $b['id_transaksi'], 'dari' => $b['tanggal'], 'sampai' => $b['tanggal']]) }}">{{ $b['nobukti'] }}</a></td>
                                <td style="min-width: 140px">{{ $b['keterangan'] }}</td>
                                <td class="bb-angka">{{ Fungsi::duaDesimal($b['debet_sen']) }}</td>
                                <td class="bb-angka">{{ Fungsi::duaDesimal($b['kredit_sen']) }}</td>
                                <td class="bb-angka">{{ Fungsi::duaDesimal($b['saldo']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-slate-500"><x-kosong ikon="cari">Tidak ada mutasi pada periode ini.</x-kosong></td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="bb-tebal"><td colspan="4" class="bb-angka">Jumlah</td><td class="bb-angka">{{ Fungsi::duaDesimal($buku['total_debet']) }}</td><td class="bb-angka">{{ Fungsi::duaDesimal($buku['total_kredit']) }}</td><td class="bb-angka">{{ Fungsi::duaDesimal($buku['saldo_akhir']) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-kartu>
</x-layouts.app>
