@props(['sumber', 'rute', 'sistem' => [], 'lama' => []])
{{-- Pilihan sumber angka laporan: dihitung sistem dari jurnal, atau laporan lama dari tabel PKBL. --}}
<div class="mb-4 flex flex-wrap gap-2 text-xs print:hidden">
    @foreach (['sistem' => ['Hitungan sistem', ['sumber' => 'sistem'] + $sistem], 'pkbl' => ['Data lama PKBL', ['sumber' => 'pkbl'] + $lama]] as $kunci => [$nama, $query])
        <a href="{{ route($rute, $query) }}" @if ($kunci === $sumber) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 font-semibold ring-1', 'bg-navy-800 text-white ring-navy-800' => $kunci === $sumber, 'text-navy-700 ring-slate-300 hover:bg-slate-50' => $kunci !== $sumber])>{{ $nama }}</a>
    @endforeach
</div>
