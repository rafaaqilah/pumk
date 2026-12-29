@props(['judul', 'periode' => null])
{{-- Kop dengan jarak tepi, untuk rekap penerimaan, cetak kolektibilitas, dan data mitra. Susunannya sama dengan header laporan lain. --}}
<div {{ $attributes->merge(['class' => 'px-6 pt-6']) }}>
    <x-laporan.kepala :judul="$judul" :baris="[$periode]" />
</div>
