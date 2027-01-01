@props(['judul', 'subjudul' => null, 'tanpaKepala' => false])
{{--
    Tata letak halaman Unit TJSL, Manager, VP, dan Admin. Kerangka dan sidebar sama dengan Portal Mitra
    (kelas pm- di public/css/tampilan-tjsl.css); penyesuaiannya memakai awalan tj-.
    Tombol utama halaman ditaruh di <x-slot:aksi>. Dashboard memakai tanpa-kepala karena punya banner sendiri.
--}}
@php
    $pengguna = auth()->user();
    $menu = \App\Support\Fungsi::menu($pengguna);
    $inisial = collect(preg_split('/\s+/', trim((string) ($pengguna->nama ?: $pengguna->username))))->filter()->take(2)->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->join('');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $judul }} · SI TJSL PT INTI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/rapi.css') }}?v={{ @filemtime(public_path('css/rapi.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/tampilan-tjsl.css') }}?v={{ @filemtime(public_path('css/tampilan-tjsl.css')) }}">
    <script src="{{ asset('js/isian.js') }}?v={{ @filemtime(public_path('js/isian.js')) }}" defer></script>
</head>
<body class="pm-body tj min-h-screen font-sans print:bg-kertas"
      x-data="badgeTjsl('{{ route('badge') }}', {{ (int) config('tjsl.polling_detik') }})" x-init="mulai()">
    <div class="pm-shell">
        <div class="pm-latar-menu" x-show="menuTerbuka" x-cloak x-on:click="menuTerbuka = false"></div>

        {{-- ================= SIDEBAR ================= --}}
        <aside class="pm-sidebar print:hidden" :class="menuTerbuka && 'pm-buka'">
            <div class="pm-merek">
                <span class="pm-merek-logo"><img src="{{ asset('img/logo-inti.png') }}" alt="PT INTI (Persero)"></span>
                <div class="min-w-0">
                    <p class="pm-merek-judul">SI TJSL</p>
                    <p class="pm-merek-sub">Unit TJSL PT INTI</p>
                </div>
                <button type="button" class="pm-tutup-menu" x-on:click="menuTerbuka = false" aria-label="Tutup menu"><x-ikon nama="tutup" /></button>
            </div>

            {{-- Hanya bagian ini yang bisa digulir; menu yang sedang dibuka langsung terlihat --}}
            <nav class="pm-menu tj-nav" aria-label="Menu utama"
                 x-data="{ terbuka: null, atas: false, bawah: false, cek() { const n = this.$root; this.atas = n.scrollTop > 4; this.bawah = n.scrollHeight - n.clientHeight - n.scrollTop > 4; } }"
                 x-init="$nextTick(() => {
                     const m = $el.querySelector('[aria-current]');
                     if (m) {
                         const k = $el.getBoundingClientRect(), b = m.getBoundingClientRect();
                         if (b.bottom > k.bottom - 44) $el.scrollTop += b.bottom - k.bottom + 44;
                     }
                     cek();
                     const o = new ResizeObserver(() => cek());
                     o.observe($el); [...$el.children].forEach(c => o.observe(c));
                 })"
                 x-on:scroll.passive="cek()" :class="{ 'tj-ada-atas': atas, 'tj-ada-bawah': bawah }">
                @php $ikonKelompok = ['Master Data' => 'daftar', 'Transaksi' => 'uang', 'Laporan' => 'rekap', 'Akun Mitra Binaan' => 'kunci', 'Kritik & Saran' => 'pesan', 'Utama' => 'beranda']; @endphp
                @foreach ($menu as $judulKelompok => $daftarItem)
                    @php
                        $ruteKelompok = array_column($daftarItem, 1);
                        $adaAktif = collect($ruteKelompok)->contains(fn ($r) => request()->routeIs($r, $r.'.*'));
                        $kunciBadge = \Illuminate\Support\Js::from($ruteKelompok);
                    @endphp
                    @if (count($daftarItem) === 1)
                        {{-- Kelompok berisi satu menu langsung tampil sebagai tautan --}}
                        @php [$label, $rute, $ikon] = $daftarItem[0]; @endphp
                        <a href="{{ route($rute) }}" @class(['pm-aktif' => $adaAktif]) @if ($adaAktif) aria-current="page" @endif>
                            <span class="tj-ikon"><x-ikon :nama="$ikon" /></span>
                            <span class="tj-teks">{{ $label }}</span>
                            <span x-cloak x-show="(angka['{{ $rute }}'] ?? 0) > 0" x-text="angka['{{ $rute }}']" class="tj-badge"></span>
                        </a>
                    @else
                        {{-- Hanya satu kelompok terbuka dalam satu waktu, supaya daftar menu tetap pendek --}}
                        <div class="tj-grup" :class="buka && 'tj-grup-buka'" @if ($adaAktif) x-init="terbuka = {{ $loop->index }}" @endif
                             x-data="{ get buka() { return this.terbuka === {{ $loop->index }}; } }">
                            <button type="button" x-on:click="terbuka = buka ? null : {{ $loop->index }}" :aria-expanded="buka" @class(['tj-induk-aktif' => $adaAktif])>
                                <span class="tj-ikon"><x-ikon :nama="$ikonKelompok[$judulKelompok] ?? 'daftar'" /></span>
                                <span class="tj-teks">{{ $judulKelompok }}</span>
                                <span x-cloak x-show="!buka && {{ $kunciBadge }}.reduce((t, r) => t + (angka[r] ?? 0), 0) > 0"
                                      x-text="{{ $kunciBadge }}.reduce((t, r) => t + (angka[r] ?? 0), 0)" class="tj-badge"></span>
                                <svg class="tj-panah" :class="buka && 'tj-buka'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                            </button>
                            <ul x-show="buka" x-collapse @if (! $adaAktif) x-cloak @endif class="tj-sub">
                                @foreach ($daftarItem as [$label, $rute, $ikon])
                                    @php $aktif = request()->routeIs($rute, $rute.'.*') && ! ($rute === 'laporan' && ! request()->routeIs('laporan')); @endphp
                                    <li>
                                        <a href="{{ route($rute) }}" @if ($aktif) aria-current="page" @endif @class(['pm-aktif' => $aktif])>
                                            <span class="tj-teks">{{ $label }}</span>
                                            <span x-cloak x-show="(angka['{{ $rute }}'] ?? 0) > 0" x-text="angka['{{ $rute }}']" class="tj-badge"></span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
            </nav>

            <div class="tj-bawah">
                <div class="tj-akun">
                    <div class="tj-akun-atas" title="{{ $pengguna->nama }} · {{ $pengguna->username }}">
                        <span class="pm-avatar" aria-hidden="true">{{ $inisial ?: 'U' }}</span>
                        <div class="min-w-0">
                            <p class="pm-profil-nama">{{ $pengguna->nama }}</p>
                            <p class="pm-profil-sub">{{ $pengguna->peran }} · {{ $pengguna->username }}</p>
                        </div>
                    </div>
                    <nav class="tj-akun-aksi" aria-label="Akun">
                        <a href="{{ route('ganti-sandi') }}"><x-ikon nama="kunci" /> Ganti Password</a>
                        <form method="POST" action="{{ route('keluar') }}" data-tanpa-konfirmasi>@csrf
                            <button type="submit"><x-ikon nama="keluar" /> Keluar</button>
                        </form>
                    </nav>
                </div>
            </div>
        </aside>

        {{-- ================= KONTEN ================= --}}
        <main class="pm-konten">
            @if ($tanpaKepala)
                <button type="button" class="pm-hamburger print:hidden" style="margin-bottom: 14px" x-on:click="menuTerbuka = true" aria-label="Buka menu"><x-ikon nama="menu" kelas="h-6 w-6" /></button>
            @else
                <header class="pm-kepala print:hidden">
                    <button type="button" class="pm-hamburger" x-on:click="menuTerbuka = true" aria-label="Buka menu"><x-ikon nama="menu" kelas="h-6 w-6" /></button>
                    <div class="pm-kepala-teks">
                        <h1 class="pm-kepala-judul">{{ $judul }}</h1>
                        @if ($subjudul)<p class="pm-kepala-sub">{{ $subjudul }}</p>@endif
                    </div>
                    @unless ($pengguna->punyaPeran(...\App\Models\User::PIMPINAN))
                        <a href="{{ route('dashboard') }}" class="tj-lonceng" aria-label="Pekerjaan menunggu" title="Pekerjaan menunggu">
                            <x-ikon nama="lonceng" kelas="h-6 w-6" />
                            <span x-cloak x-show="(angka.total ?? 0) > 0" x-text="angka.total" class="tj-badge"></span>
                        </a>
                    @endunless
                    @isset($aksi)<div class="pm-kepala-aksi">{{ $aksi }}</div>@endisset
                </header>
            @endif

            <x-pesan />
            {{ $slot }}
            <footer class="tj-kaki print:hidden">SI TJSL · Unit TJSL PT INTI (Persero) · Program PUMK</footer>
        </main>
    </div>
    <x-konfirmasi />
</body>
</html>
