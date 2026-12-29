@props(['data', 'sampai'])
@php use App\Support\Fungsi as F; @endphp
{{-- Neraca Saldo sesuai contoh perusahaan: NO, KOREK/URAIAN, saldo tahun lalu, DEBET, KREDIT, SALDO. Dipakai hitungan sistem dan data lama PKBL. --}}
<style>
    .ns { width: 100%; min-width: 760px; border-collapse: collapse; font-size: 13px; color: #1E293B; }
    .ns th { padding: 9px 8px; border-top: 1px solid #94A3B8; border-bottom: 1px solid #94A3B8; font-weight: 700; text-align: center; }
    .ns td { padding: 5px 8px; border-bottom: 1px solid #CBD5E1; }
    .ns .ns-angka { width: 128px; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ns th.ns-angka { text-align: right; }
    .ns .ns-no { width: 42px; text-align: right; }
    .ns .ns-korek { width: 98px; font-variant-numeric: tabular-nums; }
    .ns .ns-induk td { font-weight: 700; }
    @media print { .ns { min-width: 0; font-size: 11px; } .ns td { padding: 3px 6px; } .ns thead { display: table-header-group; } .ns tr { break-inside: avoid; } .ns .ns-angka { width: 104px; } }
</style>
<x-laporan.kepala unit="Program Kemitraan & Bina Lingkungan" judul="Neraca Saldo" :sampai="$sampai" :tengah="false" />
<div class="overflow-x-auto">
    <table class="ns">
        <thead><tr><th class="ns-no">NO</th><th colspan="2">KOREK/URAIAN</th><th class="ns-angka">{{ $data['tahun'] }}</th><th class="ns-angka">DEBET</th><th class="ns-angka">KREDIT</th><th class="ns-angka">SALDO</th></tr></thead>
        <tbody>
            @foreach ($data['baris'] as $i => $b)
                <tr @class(['ns-induk' => $b['induk']])>
                    <td class="ns-no">{{ $i + 1 }}</td>
                    @if ($b['induk'])<td colspan="2">{{ $b['nama'] }}</td>@else<td class="ns-korek">{{ F::korek($b['korek']) }}</td><td>{{ $b['nama'] }}</td>@endif
                    @foreach ($b['nilai'] as $v)<td class="ns-angka">{{ F::bulat($v) }}</td>@endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
