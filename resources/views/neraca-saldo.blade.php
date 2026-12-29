@php
    use App\Support\Fungsi;
    [$thn, $bln] = array_map('intval', explode('-', $periode));
@endphp
<x-layouts.app judul="Neraca Saldo" :subjudul="'Per '.Fungsi::tanggal($sampai, 'd F Y').' · mutasi debet dan kredit sejak 1 Januari '.$thn">
    <x-slot:aksi>
                <x-tombol type="button" varian="sekunder" ikon="cetak" x-data x-on:click="window.print()">Cetak</x-tombol>
                <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
    </x-slot:aksi>
    <x-sumber-laporan sumber="sistem" rute="neraca-saldo" :sistem="['periode' => $periode]" :lama="$thn >= 2022 && $thn <= 2024 ? ['tahun' => $thn, 'bulan' => $bln] : []" />
    <x-kartu class="mb-6 print:hidden" rapat>
        <div class="flex flex-wrap items-end justify-between gap-3 px-6 py-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                @if (request('sumber') === 'sistem')<input type="hidden" name="sumber" value="sistem">@endif
                <x-field name="periode" label="Periode (bulan)" jenis="month" :value="$periode" />
                <x-tombol type="submit" ikon="cari">Tampilkan</x-tombol>
            </form>
            <x-laporan.seimbang :data="$neraca" />
        </div>
    </x-kartu>
    <section class="halaman-laporan"><x-laporan.neraca-saldo :data="$neraca" :sampai="$sampai" /></section>
</x-layouts.app>
