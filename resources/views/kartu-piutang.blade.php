@php use App\Support\Fungsi; @endphp
@if ($kartu)
    <x-layouts.app :judul="'Kartu Piutang '.$kartu['kontrak']->no_kontrak" :subjudul="$kartu['kontrak']->nama_peminjam.' · '.$kartu['kontrak']->kabupaten">
        <x-slot:aksi>
            <x-tombol :href="route('kartu-piutang', array_filter(\Illuminate\Support\Arr::except($filter, ['kontrak'])))" varian="sekunder" ikon="kembali">Daftar kartu piutang</x-tombol>
            <x-tombol type="button" ikon="cetak" x-data x-on:click="window.print()">Cetak kartu piutang</x-tombol>
            <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
            @if (auth()->user()->punyaPeran('Unit TJSL'))<x-tombol :href="route('cicilan.tambah', ['kontrak' => $kartu['kontrak']->no_kontrak])" varian="sekunder" ikon="uang">Entry cicilan</x-tombol>@endif
            @if ($kartu['posisi']['tunggakan'] > 0)<x-tombol :href="route('tagihan', ['cari' => $kartu['kontrak']->no_kontrak])" varian="sekunder" ikon="surat">Penagihan</x-tombol>@endif
        </x-slot:aksi>
        <form method="GET" class="tj-kartu tj-filter mb-6 print:hidden"><input type="hidden" name="kontrak" value="{{ $kartu['kontrak']->no_kontrak }}"><x-field name="tanggal" label="Posisi per" jenis="date" :value="$tanggal" /><x-tombol type="submit" varian="sekunder" ikon="cari">Tampilkan</x-tombol></form>
        <x-kartu-isi :kartu="$kartu" :tanggal="$tanggal" />
        @if ($kartu['kontrak']->penagihan->isNotEmpty())
            <x-kartu judul="Riwayat penagihan" class="mt-6 print:hidden" rapat>
                <table class="tabel">
                    <thead><tr><th>Tanggal</th><th>Cara</th><th>Nomor surat</th><th class="angka">Tunggakan saat itu</th><th>Hasil</th></tr></thead>
                    <tbody>
                        @foreach ($kartu['kontrak']->penagihan->sortByDesc('tanggal') as $t)
                            <tr><td>{{ Fungsi::tanggal($t->tanggal) }}</td><td>{{ $t->cara }}</td><td class="font-mono text-xs">@if ($t->nomor_surat)<a class="tautan" href="{{ route('tagihan.cetak', $t) }}">{{ $t->nomor_surat }}</a>@else–@endif</td><td class="angka">{{ Fungsi::angka($t->tunggakan) }}</td><td class="text-xs">{{ $t->hasil }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </x-kartu>
        @endif
    </x-layouts.app>
@else
    <x-layouts.app judul="Kartu Piutang" :subjudul="'Piutang setiap Mitra Binaan per '.Fungsi::tanggal($tanggal, 'd F Y').' · klik NK untuk membuka dan mencetak kartu'">
    <x-slot:aksi>
                <x-tombol type="button" varian="sekunder" ikon="cetak" x-data x-on:click="window.print()">Cetak daftar</x-tombol>
                <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
    </x-slot:aksi>
        <x-kartu rapat class="mb-6 print:hidden">
            <form method="GET" class="tj-filter">
                <x-field name="tanggal" label="Per tanggal" jenis="date" :value="$tanggal" />
                <x-field name="cari" label="Cari NK / nama" :value="$filter['cari'] ?? null" class="w-48" />
                <x-pilih-wilayah :provinsi="$filter['provinsi'] ?? null" :kabupaten="$filter['kabupaten'] ?? null" :wajib="false" kosong="Semua" />
                <x-field name="sektor" label="Sektor" jenis="select" kosong="Semua" :value="$filter['sektor'] ?? null" :opsi="array_combine(config('tjsl.sektor'), config('tjsl.sektor'))" class="w-36" />
                <x-field name="kolektibilitas" label="Kolektibilitas" jenis="select" kosong="Semua" :value="$filter['kolektibilitas'] ?? null"
                    :opsi="array_combine($pilihan = [...array_keys(config('tjsl.kolektibilitas')), 'Lunas', 'Belum Disalurkan'], $pilihan)" class="w-44" />
                <x-field name="tahun" label="Tahun kontrak" jenis="number" :value="$filter['tahun'] ?? null" class="w-28" />
                <x-tombol-filter />
            </form>
        </x-kartu>
        <x-kartu rapat>
            <div class="px-6 pt-6 print:p-0"><x-laporan.kepala judul="Daftar Piutang Mitra Binaan" :sampai="$tanggal" style="margin-bottom: 0" /></div>
            <style>
    @media print {
        @page { size: landscape; margin: 10mm; }
        .lap-lebar { overflow: visible !important; }
        .lap-lebar table { width: 100%; font-size: 8.5px; } .lap-lebar th, .lap-lebar td { padding: 3px 4px !important; font-size: 8.5px !important; } .lap-lebar td p { font-size: 7.5px; }
        .lap-lebar thead { display: table-header-group; } .lap-lebar tfoot { display: table-row-group; } .lap-lebar tr { break-inside: avoid; }
    }
</style>
            <div class="lap-lebar overflow-x-auto">
                <table class="tabel">
                    <thead><tr><th>NK</th><th>Nama</th><th>Wilayah</th><th>Sektor</th><th>Thn</th><th class="angka">Pinjaman</th><th class="angka">Angsuran pokok</th><th class="angka">Saldo pokok</th><th class="angka">Saldo jasa</th><th class="angka">Tunggakan</th><th class="angka">Telat</th><th>Kolektibilitas</th><th class="aksi print:hidden">Aksi</th></tr></thead>
                    <tbody>
                        @forelse ($daftar as $b)
                            @php [$k, $p] = [$b['kontrak'], $b['posisi']]; @endphp
                            <tr>
                                <td><a class="tautan" href="{{ route('kartu-piutang', ['kontrak' => $k->no_kontrak, 'tanggal' => $tanggal]) }}">{{ $k->no_kontrak }}</a></td>
                                <td>{{ $k->nama_peminjam }}</td>
                                <td class="tj-wilayah">{{ $k->kabupaten }}<p class="text-xs text-slate-500">{{ $k->provinsi }}</p></td>
                                <td>{{ $k->sektor }}</td>
                                <td>{{ $k->tglkontrak->year }}</td>
                                <td class="angka">{{ Fungsi::angka($p['pinjaman_pokok']) }}</td>
                                <td class="angka">{{ Fungsi::angka($p['angsuran_pokok']) }}</td>
                                <td class="angka font-semibold">{{ Fungsi::angka($p['saldo_pokok']) }}</td>
                                <td class="angka">{{ Fungsi::angka($p['saldo_jasa']) }}</td>
                                <td class="angka text-inti-700">{{ $p['tunggakan'] ? Fungsi::angka($p['tunggakan']) : '–' }}</td>
                                <td class="angka">{{ $p['telat'] }}</td>
                                <td><x-status :nilai="$p['kolektibilitas']" /></td>
                                <td class="aksi print:hidden"><x-tombol :href="route('kartu-piutang', ['kontrak' => $k->no_kontrak, 'tanggal' => $tanggal])" varian="sekunder" kecil>Kartu</x-tombol></td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="py-10 text-center text-slate-500"><x-kosong ikon="cari">Tidak ada kontrak pada filter ini.</x-kosong></td></tr>
                        @endforelse
                    </tbody>
                    @if ($daftar->isNotEmpty())
                        <tfoot class="bg-navy-800 font-bold text-white">
                            <tr><td colspan="5" class="px-3 py-2.5">Jumlah ({{ $daftar->count() }} kontrak)</td>
                                @foreach (['pinjaman_pokok', 'angsuran_pokok', 'saldo_pokok', 'saldo_jasa', 'tunggakan'] as $kol)<td class="angka px-3">{{ Fungsi::angka($total[$kol]) }}</td>@endforeach
                                <td colspan="3"></td></tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-kartu>
    </x-layouts.app>
@endif
