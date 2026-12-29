@props(['data'])
{{-- Keterangan seimbang atau tidaknya Neraca Saldo. Hanya tampil di layar. --}}
@php
    use App\Support\Fungsi as F;
    $beda = $data['selisih'];
    $bedaMutasi = $data['debet'] - $data['kredit'];
    $ok = abs($beda) <= 1000 && abs($bedaMutasi) <= 1000;
@endphp
<div class="text-right text-xs text-slate-600">
    <x-status :nilai="$ok ? 'Lancar' : 'Macet'">{{ $ok ? 'Seimbang'.(abs($beda) >= 100 ? ' (selisih '.F::rupiah(abs($beda)).' dari data lama)' : '') : 'Tidak seimbang di data lama' }}</x-status>
    <p class="mt-1.5">Total debet {{ F::rupiah($data['debet']) }} · total kredit {{ F::rupiah($data['kredit']) }}</p>
    @unless ($ok)<p>Saldo aset beda {{ F::rupiah(abs($beda)) }} dengan liabilitas dan aset neto</p>@endunless
</div>
