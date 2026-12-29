@props(['judul', 'sampai' => null, 'unit' => 'Tanggung Jawab Sosial Lingkungan (TJSL)', 'baris' => [], 'tengah' => true])
{{--
    Header semua laporan: logo PT INTI di kiri, unit, judul, lalu periode. Tampil di layar dan saat dicetak.
    `baris` = keterangan tambahan; isi teks, atau [label, nilai]. `tengah` = tulisan di tengah (contoh Posisi Keuangan) atau di samping logo (contoh Buku Besar).
--}}
<style>
    .lap-kepala { display: grid; grid-template-columns: 112px minmax(0, 1fr); align-items: center; gap: 20px; margin-bottom: 18px; padding-bottom: 12px; border-bottom: 4px double #1B2A6B; color: #1E293B; font-size: 14px; line-height: 1.45; }
    .lap-kepala-tengah { grid-template-columns: 112px minmax(0, 1fr) 112px; text-align: center; }
    .lap-kepala img { width: 104px; height: auto; }
    .lap-kepala-unit { font-weight: 700; text-transform: uppercase; color: #1B2A6B; }
    .lap-kepala-judul { font-size: 17px; font-weight: 700; text-transform: uppercase; }
    .lap-kepala-per { font-weight: 700; text-transform: uppercase; }
    @media (max-width: 640px) { .lap-kepala, .lap-kepala-tengah { grid-template-columns: 72px minmax(0, 1fr); gap: 12px; text-align: left; font-size: 13px; } .lap-kepala img { width: 72px; } .lap-kepala-judul { font-size: 15px; } }
    @media print { .lap-kepala { font-size: 11.5px; margin-bottom: 12px; padding-bottom: 8px; break-inside: avoid; break-after: avoid; } .lap-kepala-tengah { grid-template-columns: 112px minmax(0, 1fr) 112px; text-align: center; } .lap-kepala-judul { font-size: 14px; } }
</style>
<header {{ $attributes->merge(['class' => 'lap-kepala'.($tengah ? ' lap-kepala-tengah' : '')]) }}>
    <img src="{{ asset('img/logo-inti.png') }}" alt="PT INTI (Persero)">
    <div>
        <p class="lap-kepala-unit">{{ $unit }}</p>
        <p class="lap-kepala-judul">{{ $judul }}</p>
        @if ($sampai)<p class="lap-kepala-per">Per {{ \App\Support\Fungsi::tanggal($sampai, 'd F Y') }}</p>@endif
        @foreach (array_filter($baris) as $b)
            <p>@if (is_array($b))<strong>{{ $b[0] }} :</strong> {{ $b[1] }}@else{{ $b }}@endif</p>
        @endforeach
    </div>
</header>
