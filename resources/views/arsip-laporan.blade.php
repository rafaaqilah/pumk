@php
    use App\Support\Fungsi as F;
    $bulanOpsi = collect(range(1, 12))->mapWithKeys(fn ($b) => [$b => F::tanggal(\Illuminate\Support\Carbon::create(2000, $b, 1), 'F')])->all();
    // Hanya bulan yang datanya ada di database, tahun terbaru dulu
    $periodeOpsi = collect($tersedia)->sortKeysDesc()->map(fn ($daftar, $t) => collect($daftar)->mapWithKeys(fn ($b) => [sprintf('%d-%02d', $t, $b) => $bulanOpsi[$b].' '.$t])->all())->all();
    $pilih = fn (array $ubah) => route($rute, array_merge(['sumber' => 'pkbl', 'tahun' => $tahun, 'bulan' => $bulan], $jenis === 'piutang' ? ['kelompok' => $kelompok] : [], $ubah));
@endphp
<x-layouts.app :judul="$jenis === 'piutang' ? 'Piutang Bermasalah' : $judul" :subjudul="'Periode '.$judulPeriode.' · data lama PKBL, hanya untuk dilihat'">
    @if ($jenis !== 'piutang')
        <x-sumber-laporan sumber="pkbl" :rute="$rute" :sistem="$jenis === 'neraca-saldo' ? ['periode' => sprintf('%d-%02d', $tahun, $bulan)] : ['periode' => 'bulan', 'tahun' => $tahun, 'nomor' => $bulan]"
                          :lama="['tahun' => $tahun, 'bulan' => $bulan]" />
    @endif
    <x-kartu class="mb-6 print:hidden" rapat>
        <form method="GET" action="{{ route($rute) }}" data-tanpa-otomatis class="flex flex-wrap items-end gap-3 px-6 py-4">
            <input type="hidden" name="sumber" value="pkbl">
            @if ($jenis === 'aging')
                <x-field name="tahun" label="Tahun" jenis="select" :value="$tahun" :opsi="[2022 => '2022', 2023 => '2023', 2024 => '2024']" class="w-28" />
            @endif
            @if ($perBulan)
                <x-field name="periode" label="Periode" jenis="select" :kosong="false" :value="sprintf('%d-%02d', $tahun, $bulan)" :opsi="$periodeOpsi" class="w-48" />
            @endif
            @if ($jenis === 'piutang')
                <x-field name="kelompok" label="Kelompok" jenis="select" :kosong="false" :value="$kelompok" :opsi="['Bermasalah' => 'Bermasalah', 'Tidak Bermasalah' => 'Tidak Bermasalah', 'Semua' => 'Semua']" class="w-48" />
                <x-field name="cari" label="Cari mitra" :value="$cari" class="w-48" />
            @endif
            @if ($jenis !== 'proposal')<x-tombol type="submit" ikon="cari">Tampilkan</x-tombol>@endif
            @if ($adaData)
                <x-tombol type="button" varian="sekunder" ikon="cetak" onclick="window.print()">Cetak / simpan PDF</x-tombol>
                <x-tombol :href="request()->fullUrlWithQuery(['tahun' => $tahun, 'bulan' => $bulan, 'unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
            @endif
        </form>
    </x-kartu>

    @if (! $adaData)
        <x-kartu>
            <p class="text-sm font-semibold text-slate-800">{{ $judul }} {{ $judulPeriode }} tidak ada di data lama.</p>
            <p class="mt-1 text-sm text-slate-600">Bulan yang tersedia:</p>
            @foreach ($tersedia as $t => $daftar)
                <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                    <span class="w-12 font-semibold text-slate-700">{{ $t }}</span>
                    @foreach ($daftar as $b)
                        <a href="{{ $pilih(['tahun' => $t, 'bulan' => $b]) }}" class="rounded-full px-3 py-1.5 font-semibold text-navy-700 ring-1 ring-slate-300 hover:bg-slate-50">{{ $bulanOpsi[$b] }}</a>
                    @endforeach
                </div>
            @endforeach
        </x-kartu>
    @else
        <section class="halaman-laporan">
            @if ($perBulan)
                <x-laporan.kepala :judul="$judul" :sampai="$sampai" />
            @else
                <div class="mb-4 text-center">
                    <p class="text-sm font-bold uppercase tracking-wide text-navy-800">Tanggung Jawab Sosial Lingkungan (TJSL)</p>
                    <p class="mt-2 text-base font-bold uppercase text-slate-800">{{ $judul }}{{ $jenis === 'aging' ? ' '.$tahun : '' }}</p>
                </div>
            @endif

            @if ($kinerja)
                <x-laporan.kinerja :data="$kinerja" />
            @elseif ($piutang !== null)
                <table class="tabel tabel-laporan">
                    <thead><tr><th>Kelompok</th><th>Status</th><th class="angka">Jumlah mitra</th><th class="angka">Sisa pinjaman</th></tr></thead>
                    <tbody>
                        @foreach ($rekap as $nama => $perStatus)
                            @foreach ($perStatus as $status => $r)
                                <tr><td>{{ $nama }}</td><td>{{ $status ?: '–' }}</td><td class="angka">{{ number_format($r['jumlah'], 0, ',', '.') }}</td><td class="angka">{{ F::angka($r['sisa']) }}</td></tr>
                            @endforeach
                            <tr class="baris-jumlah"><td colspan="2">Jumlah {{ $nama }}</td><td class="angka">{{ number_format($perStatus->sum('jumlah'), 0, ',', '.') }}</td><td class="angka">{{ F::angka($perStatus->sum('sisa')) }}</td></tr>
                        @endforeach
                        <tr class="baris-total"><td colspan="2">JUMLAH</td><td class="angka">{{ number_format($rekap->sum(fn ($s) => $s->sum('jumlah')), 0, ',', '.') }}</td><td class="angka">{{ F::angka($rekap->sum(fn ($s) => $s->sum('sisa'))) }}</td></tr>
                    </tbody>
                </table>
                <p class="mb-2 mt-6 font-semibold text-navy-800">Rincian per Mitra Binaan</p>
                <table class="tabel tabel-laporan">
                    <thead><tr><th>NK</th><th>Nama</th><th>Kabupaten/kota</th><th>Sektor</th><th>Kelompok</th><th>Status</th><th class="angka">Sisa pinjaman</th></tr></thead>
                    <tbody>
                        @forelse ($piutang as $b)
                            <tr>
                                <td>@if ($b['ada'])<a class="font-semibold text-navy-700 hover:underline" href="{{ route('kartu-piutang', ['kontrak' => $b['no']]) }}">{{ $b['no'] }}</a>@else{{ $b['no'] }}@endif</td>
                                <td>{{ $b['nama'] }}</td><td>{{ $b['kabupaten'] }}</td><td>{{ $b['sektor'] }}</td><td>{{ $b['kelompok'] }}</td><td>{{ $b['status'] ?: '–' }}</td><td class="angka">{{ F::angka($b['sisa']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-6 text-center text-slate-500">Tidak ada mitra yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4 print:hidden">{{ $piutang->links() }}</div>
            @else
                <table class="tabel tabel-laporan">
                    <thead><tr>@foreach ($kolom as $i => $k)<th @class(['angka' => $i > 0])>{{ $k }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($baris as $b)
                            @if (in_array($b['gaya'], ['judul', 'subjudul'], true))
                                <tr class="baris-{{ $b['gaya'] }}"><td colspan="{{ count($kolom) }}">{{ $b['nama'] }}</td></tr>
                            @else
                                <tr @class(['baris-'.$b['gaya'] => $b['gaya']])>
                                    <td @class(['pl-8' => ! $b['gaya'] && ! in_array($jenis, ['aging', 'proposal'], true)])>@if ($b['no']){{ $b['no'] }}&nbsp;&nbsp;@endif{{ $b['nama'] }}</td>
                                    @foreach ($b['nilai'] as $v)<td class="angka">{{ F::angka($v) }}</td>@endforeach
                                </tr>
                            @endif
                        @empty
                            <tr><td colspan="{{ count($kolom) }}" class="py-6 text-center text-slate-500">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </section>
        @if ($tahun === 2023 && $bulan === 12 && in_array($jenis, ['posisi', 'calk', 'neraca-saldo'], true))
            <p class="mt-3 text-xs font-medium text-inti-700">Catatan: di data lama, sebagian angka Desember 2023 (antara lain kas dan bank) sama dengan Desember 2022, jadi perlu dicek sebelum dipakai.</p>
        @endif
        <p class="mt-3 text-xs text-slate-500 print:hidden">Angka di halaman ini diambil apa adanya dari laporan lama dan bisa sedikit berbeda dari hitungan sistem, yang dihitung dari jurnal.{{ $jenis === 'proposal' ? ' Data lama tidak mencatat tahun proposalnya.' : '' }}</p>
    @endif
</x-layouts.app>
