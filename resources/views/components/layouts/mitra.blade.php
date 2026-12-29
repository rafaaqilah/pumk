@props(['judul', 'kecil' => null, 'subjudul' => null, 'kolektibilitas' => null, 'tanpaKepala' => false])
{{--
    Tata letak Portal Mitra Binaan.
    "Shell" bersudut membulat bergradasi navy -> biru, sidebar navy polos di kiri,
    area konten terang (#F5F8FC) menempel di kanan sidebar. Menu aktif berupa tab putih
    yang menyambung ke area konten (sudut lengkung terbalik).
    Gaya ada di public/css/tampilan-tjsl.css (awalan pm-), dipakai juga oleh layouts/app, jadi tidak perlu build ulang Tailwind.
--}}
@php
    use App\Support\Fungsi as F;

    $pengguna = auth()->user();
    $kontrakSaya = $pengguna->kontrak;
    $kolektibilitas ??= $kontrakSaya ? F::posisi($kontrakSaya, now()->toDateString())['kolektibilitas'] : null;
    $menu = [
        ['Beranda', 'portal.index', 'M2.25 12l8.954-8.955a1.126 1.126 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25'],
        ['Konfirmasi Pembayaran', 'portal.konfirmasi', 'M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5'],
        ['Kartu Piutang', 'portal.kartu', 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z'],
        ['Kritik & Saran', 'portal.kritik', 'M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z'],
    ];
    $warnaKolektibilitas = [
        'Lancar' => 'pm-pil-hijau', 'Kurang Lancar' => 'pm-pil-kuning', 'Diragukan' => 'pm-pil-oranye', 'Macet' => 'pm-pil-merah',
        'Lunas' => 'pm-pil-hijau',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $judul }} · Portal Mitra TJSL PT INTI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/rapi.css') }}?v={{ @filemtime(public_path('css/rapi.css')) }}">
    <script src="{{ asset('js/isian.js') }}?v={{ @filemtime(public_path('js/isian.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/tampilan-tjsl.css') }}?v={{ @filemtime(public_path('css/tampilan-tjsl.css')) }}">
</head>
<body class="pm-body print:bg-kertas" x-data="{ menuTerbuka: false, toast: false, _t: null, salin(teks) {
        const selesai = () => { this.toast = true; clearTimeout(this._t); this._t = setTimeout(() => this.toast = false, 1600); };
        if (navigator.clipboard?.writeText) { navigator.clipboard.writeText(teks).then(selesai, selesai); }
        else { const t = document.createElement('textarea'); t.value = teks; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (e) {} t.remove(); selesai(); }
    } }">
    <div class="pm-shell">
        <div class="pm-latar-menu" x-show="menuTerbuka" x-cloak x-on:click="menuTerbuka = false"></div>

        {{-- ================= SIDEBAR ================= --}}
        <aside class="pm-sidebar" :class="menuTerbuka && 'pm-buka'">
            <div class="pm-merek">
                <span class="pm-merek-logo"><img src="{{ asset('img/logo-inti.png') }}" alt="PT INTI (Persero)"></span>
                <div>
                    <p class="pm-merek-judul">Portal Mitra</p>
                    <p class="pm-merek-sub">Unit TJSL PT INTI</p>
                </div>
                <button type="button" class="pm-tutup-menu" x-on:click="menuTerbuka = false" aria-label="Tutup menu">
                    <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>

            {{-- Kartu Nomor Kontrak --}}
            <div class="pm-kartu-kontrak">
                <div class="pm-kartu-kontrak-atas">
                    <span class="pm-label-kecil">Nomor Kontrak</span>
                    <button type="button" class="pm-tombol-ikon" x-on:click="salin({{ \Illuminate\Support\Js::from((string) $pengguna->no_kontrak) }})" aria-label="Salin nomor kontrak" title="Salin nomor kontrak">
                        <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75" /></svg>
                    </button>
                </div>
                <p class="pm-nomor-kontrak">{{ $pengguna->no_kontrak ?? '-' }}</p>
                <div class="pm-pil-baris">
                    <span class="pm-pil pm-pil-titik {{ $warnaKolektibilitas[$kolektibilitas] ?? 'pm-pil-abu' }}">{{ $kolektibilitas ?? '-' }}</span>
                    <span class="pm-pil pm-pil-navy">{{ $kontrakSaya?->sektor ?? '-' }}</span>
                </div>
            </div>

            <p class="pm-menu-judul">MENU</p>
            <nav class="pm-menu" aria-label="Menu Portal Mitra">
                @foreach ($menu as [$label, $rute, $jalur])
                    @php $aktif = request()->routeIs($rute); @endphp
                    <a href="{{ route($rute) }}" @class(['pm-aktif' => $aktif]) @if ($aktif) aria-current="page" @endif>
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $jalur }}" /></svg>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            @php
                $namaLogin = $kontrakSaya?->nama_peminjam ?: ($pengguna->nama ?: $pengguna->username);
                $inisial = collect(preg_split('/\s+/', trim((string) $namaLogin)))->filter()->take(2)->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->join('');
            @endphp
            <div class="pm-dorong"></div>
            <div class="pm-profil" title="Masuk sebagai {{ $namaLogin }}">
                <span class="pm-avatar" aria-hidden="true">{{ $inisial ?: 'M' }}</span>
                <div class="min-w-0">
                    <p class="pm-profil-nama">{{ $namaLogin }}</p>
                    <p class="pm-profil-sub">{{ $kontrakSaya?->namaPerusahaan ?: 'Mitra Binaan' }}</p>
                </div>
            </div>
            <nav class="pm-menu pm-menu-bawah pm-menu-bawah-akun" aria-label="Akun">
                <a href="{{ route('ganti-sandi') }}">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" /></svg>
                    Ganti Password
                </a>
                <form method="POST" action="{{ route('keluar') }}" data-tanpa-konfirmasi>@csrf
                    <button type="submit">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" /></svg>
                        Keluar
                    </button>
                </form>
            </nav>
        </aside>

        {{-- ================= KONTEN ================= --}}
        <main class="pm-konten">
            @unless ($tanpaKepala)
                <header class="pm-kepala print:hidden">
                    <button type="button" class="pm-hamburger" x-on:click="menuTerbuka = true" aria-label="Buka menu">
                        <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                    </button>
                    <div class="min-w-0 flex-1">
                        @if ($kecil)<p class="pm-kepala-kecil">{{ $kecil }}</p>@endif
                        <h1 class="pm-kepala-judul">{{ $judul }}</h1>
                        @if ($subjudul)<p class="pm-kepala-sub">{{ $subjudul }}</p>@endif
                    </div>
                </header>
            @else
                <button type="button" class="pm-hamburger" style="margin-bottom: 14px" x-on:click="menuTerbuka = true" aria-label="Buka menu">
                    <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                </button>
            @endunless

            <x-pesan />
            {{ $slot }}
        </main>
    </div>

    <div class="pm-toast" x-show="toast" x-cloak x-transition.opacity role="status">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
        Disalin
    </div>
    <x-konfirmasi />
</body>
</html>
