@props(['judul'])
{{-- Satu bagian berjudul di dalam form satu halaman --}}
<div {{ $attributes->merge(['class' => 'rp-kelompok']) }}>
    <h3 class="rp-bagian-judul"><span class="rp-judul">{{ $judul }}</span></h3>
    {{ $slot }}
</div>
