@php
    use App\Support\Fungsi;
    $ops = auth()->user()->punyaPeran('Unit TJSL');
@endphp
<x-layouts.app judul="Perlu Ditagih" :subjudul="'Semua Mitra Binaan yang menunggak per '.Fungsi::tanggal(now(), 'd F Y')">
    <x-slot:aksi><x-tombol :href="route('dashboard')" varian="sekunder" ikon="kembali">Kembali ke Dashboard</x-tombol></x-slot:aksi>

    <div class="mb-6 grid gap-4 md:grid-cols-2">
        <div class="rounded-3xl bg-kertas p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Mitra menunggak</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-navy-800">{{ $daftar->total() }}</p>
        </div>
        <div class="rounded-3xl bg-kertas p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Total tunggakan</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-inti-700">{{ Fungsi::rupiah($total) }}</p>
        </div>
    </div>

    <x-kartu rapat>
        <form method="GET" class="tj-filter">
            <x-field name="cari" label="Cari" :value="$filter['cari'] ?? null" placeholder="No kontrak atau nama" class="w-56" />
            <x-field name="provinsi" label="Provinsi" jenis="select" kosong="Semua" :value="$filter['provinsi'] ?? null" :opsi="array_combine($p = array_keys(config('tjsl.wilayah')), $p)" class="w-48" />
            @if ($filter['provinsi'] ?? null)
                <x-field name="kabupaten" label="Kabupaten/kota" jenis="select" kosong="Semua" :value="$filter['kabupaten'] ?? null" :opsi="array_combine($k = config('tjsl.wilayah')[$filter['provinsi']], $k)" class="w-48" />
            @endif
            <x-field name="sektor" label="Sektor" jenis="select" kosong="Semua" :value="$filter['sektor'] ?? null" :opsi="array_combine(config('tjsl.sektor'), config('tjsl.sektor'))" class="w-40" />
            <x-field name="kolektibilitas" label="Kolektibilitas" jenis="select" kosong="Semua" :value="$filter['kolektibilitas'] ?? null" :opsi="array_combine($c = array_keys(config('tjsl.kolektibilitas')), $c)" class="w-40" />
            <x-tombol-filter />
            @if (array_filter($filter))<a href="{{ route('perlu-ditagih') }}" class="tautan pb-3 text-sm">Reset</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>No Kontrak</th><th>Nama</th><th>Wilayah</th><th>No HP</th><th class="angka">Tunggakan</th><th class="angka">Lama telat</th><th>Kolektibilitas</th>@if ($ops)<th class="aksi">Aksi</th>@endif</tr></thead>
                <tbody>
                    @forelse ($daftar as $b)
                        <tr>
                            <td class="font-semibold"><a class="tautan" href="{{ route('kartu-piutang', ['kontrak' => $b['kontrak']->no_kontrak]) }}">{{ $b['kontrak']->no_kontrak }}</a></td>
                            <td>{{ $b['kontrak']->nama_peminjam }}</td>
                            <td class="tj-wilayah">{{ $b['kontrak']->kabupaten }}<p class="rp-sub">{{ $b['kontrak']->provinsi }}</p></td>
                            <td class="whitespace-nowrap">{{ trim((string) $b['kontrak']->hp, ' /-0') !== '' ? trim((string) $b['kontrak']->hp) : '–' }}</td>
                            <td class="angka font-semibold">{{ Fungsi::angka($b['posisi']['tunggakan']) }}</td>
                            <td class="angka whitespace-nowrap">{{ Fungsi::angka($b['posisi']['telat'] * 100) }} hari</td>
                            <td><x-status :nilai="$b['posisi']['kolektibilitas']" /></td>
                            @if ($ops)<td class="aksi"><a href="{{ route('tagihan.form', $b['kontrak']) }}" class="tautan text-xs font-semibold">Catat penagihan</a></td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-500"><x-kosong ikon="cari">{{ array_filter($filter) ? 'Tidak ada mitra yang cocok.' : 'Tidak ada tunggakan.' }}</x-kosong></td></tr>
                    @endforelse
                </tbody>
                @if ($daftar->total())
                    <tfoot class="bg-slate-50 font-semibold"><tr><td colspan="4" class="px-3 py-2.5">Total {{ $daftar->total() }} mitra (semua halaman)</td><td class="angka px-3">{{ Fungsi::angka($total) }}</td><td colspan="3"></td></tr></tfoot>
                @endif
            </table>
        </div>
        @if ($pkbl)<p class="px-6 pt-4 text-xs text-slate-500">{{ $pkbl }} mitra lama memakai posisi 30 Juni 2024 (data PKBL terakhir): tunggakan dan lama telat dihitung sampai tanggal itu, karena belum ada transaksi baru.</p>@endif
        <div class="px-6 py-4">{{ $daftar->links() }}</div>
    </x-kartu>
</x-layouts.app>
