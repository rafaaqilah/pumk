@props(['ikon' => 'info'])
{{-- Data kosong: ikon, satu kalimat, dan tombol (slot aksi) bila ada yang bisa dilakukan. --}}
<div {{ $attributes->merge(['class' => 'tj-kosong']) }}>
    <span class="tj-kosong-ikon print:hidden"><x-ikon :nama="$ikon" kelas="h-6 w-6" /></span>
    <p>{{ $slot }}</p>
    @isset($aksi)<div class="print:hidden">{{ $aksi }}</div>@endisset
</div>
