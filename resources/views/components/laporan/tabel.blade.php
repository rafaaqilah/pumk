@props(['baris', 'kolom', 'jorok' => true, 'bulat' => false])
{{-- Susunan laporan sesuai contoh perusahaan: dipakai data lama PKBL dan hitungan sistem, supaya susunannya sama. --}}
<table class="tabel tabel-laporan">
    <thead><tr>@foreach ($kolom as $i => $k)<th @class(['angka' => $i > 0])>{{ $k }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($baris as $b)
            @if (in_array($b['gaya'], ['judul', 'subjudul'], true))
                <tr class="baris-{{ $b['gaya'] }}"><td colspan="{{ count($kolom) }}">{{ $b['nama'] }}</td></tr>
            @else
                <tr @class(['baris-'.$b['gaya'] => $b['gaya']])>
                    <td @class(['pl-8' => ! $b['gaya'] && $jorok])>@if ($b['no']){{ $b['no'] }}&nbsp;&nbsp;@endif{{ $b['nama'] }}</td>
                    @foreach ($b['nilai'] as $v)<td class="angka">{{ $bulat ? \App\Support\Fungsi::bulat($v) : \App\Support\Fungsi::angka($v) }}</td>@endforeach
                </tr>
            @endif
        @empty
            <tr><td colspan="{{ count($kolom) }}" class="py-6 text-center text-slate-500">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>
