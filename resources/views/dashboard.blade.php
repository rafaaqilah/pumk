@php
    use App\Support\Fungsi;
    use Illuminate\Support\Carbon;
    $pengguna = auth()->user();
    $warnaKategori = ['Lancar' => '#22B573', 'Kurang Lancar' => '#F5B82E', 'Diragukan' => '#F0803C', 'Macet' => '#DC2626'];
    $mgr = $manager !== null;
    $unit = $pengguna->punyaPeran('Unit TJSL');
    // Admin tidak punya menu Kartu Piutang dan Kolektibilitas, jadi namanya tampil tanpa tautan
    $bukaRincian = ! $pengguna->punyaPeran('Admin');
    // Manager dan VP tidak membuka menu Kolektibilitas di Transaksi; arahkan ke Laporan Kolektibilitas
    $ruteKolektibilitas = $mgr ? 'laporan.kolektibilitas' : 'kolektibilitas';
    $tautanKolektibilitas = fn (string $tanggal, string $kategori) => $mgr
        ? route('laporan.kolektibilitas', ['periode' => 'bulan', 'tahun' => (int) substr($tanggal, 0, 4), 'nomor' => (int) substr($tanggal, 5, 2)])
        : route('kolektibilitas', ['tanggal' => $tanggal, 'kolektibilitas' => $kategori]);

    // Pintasan sesuai peran: entry untuk Unit TJSL, laporan untuk Manager dan VP, akun untuk Admin
    $pintasan = match (true) {
        $mgr => [
            ['Posisi Keuangan', 'laporan.posisi', 'gedung'], ['Neraca Saldo', 'neraca-saldo', 'timbangan'],
            ['Rekap Penerimaan', 'rekap-penerimaan', 'uang'], ['Laporan Kolektibilitas', 'laporan.kolektibilitas', 'grafik'],
        ],
        $unit => [
            ['Entry Cicilan', 'cicilan.tambah', 'uang'], ['Input Jurnal', 'jurnal.tambah', 'buku'], ['Tambah Kontrak', 'kontrak.tambah', 'kontrak'],
            ['Kartu Piutang', 'kartu-piutang', 'kartu'], ['Neraca Saldo', 'neraca-saldo', 'timbangan'], ['Kolektibilitas', 'kolektibilitas', 'grafik'],
        ],
        default => [['Pengguna Tim TJSL', 'pengguna', 'pengguna'], ['Akun Mitra Binaan', 'akun-mitra', 'kunci'], ['Kritik & Saran', 'kritik-saran', 'pesan']],
    };

    // Donat: bagian saldo pokok per kategori pada bulan yang dipilih
    [$kolLalu, $kolIni] = $kolektibilitas;
    $jumlahSaldo = collect($kolIni['kategori'])->sum('saldo');
    $persenLancar = $jumlahSaldo > 0 ? $kolIni['kategori']['Lancar']['saldo'] / $jumlahSaldo * 100 : 0;
    $keliling = 2 * M_PI * 52;
    $daftarTugas = array_values(array_filter([
        $unit ? ['verifikasi', 'Konfirmasi pembayaran', 'Cocokkan dengan mutasi bank', 'centang'] : null,
        ['kritik-saran', 'Kritik & saran baru', 'Belum ditanggapi', 'pesan'],
    ]));
@endphp
<x-layouts.app :judul="$mgr ? 'Dashboard '.$pengguna->peran : 'Dashboard Unit TJSL'" :tanpa-kepala="true">

    {{-- ================= BANNER ================= --}}
    <section class="pb-banner">
        <div class="pb-hias">
            <span class="pb-bulat" style="right: -60px; top: -90px; height: 300px; width: 300px; background: rgba(255,255,255,.07)"></span>
            <span class="pb-bulat" style="right: 230px; bottom: -150px; height: 260px; width: 260px; background: rgba(255,255,255,.06)"></span>
            <span class="pb-bulat pb-titik-hias" style="right: 46%; top: 50px; height: 34px; width: 34px; background: rgba(255,255,255,.14)"></span>
            <span class="pb-bulat pb-titik-hias" style="right: 49%; top: 120px; height: 14px; width: 14px; background: rgba(255,255,255,.18)"></span>
        </div>
        <div class="pb-isi">
            <div class="min-w-0">
                <span class="pb-tanggal">
                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" /></svg>
                    {{ Fungsi::tanggal(now(), 'l, d F Y') }}
                </span>
                <p class="pb-sapa">Selamat datang kembali,</p>
                <h1 class="pb-nama">{{ $pengguna->nama }}</h1>
                <div class="mt-3 flex flex-wrap gap-2"><span class="pb-label"><x-ikon nama="pengguna" kelas="h-4 w-4" /> {{ $pengguna->peran }}</span></div>
            </div>
            <div class="pb-va">
                <span class="pb-va-ikon"><x-ikon nama="uang" kelas="h-6 w-6" /></span>
                <div class="min-w-0">
                    <p style="font-size: 13px; color: #D6EAFB">Uang masuk bulan ini</p>
                    <p class="pb-va-nomor" style="letter-spacing: 0">{{ Fungsi::rupiah($masukBulanIni) }}</p>
                    <p style="font-size: 12.5px; color: #D6EAFB">Pokok {{ Fungsi::rupiah($pokokBulanIni) }} · Jasa {{ Fungsi::rupiah($jasaBulanIni) }}</p>
                </div>
            </div>
        </div>

        @unless ($mgr)
            {{-- Lonceng pekerjaan: angkanya diperbarui otomatis bersama badge menu --}}
            <div class="absolute" style="top: 26px; right: 28px" x-data="{ buka: false }" x-on:click.outside="buka = false">
                <button type="button" class="pb-lonceng" style="position: relative" x-on:click="buka = !buka" aria-label="Pekerjaan menunggu">
                    <x-ikon nama="lonceng" kelas="h-6 w-6" />
                    <span x-cloak x-show="(angka.total ?? 0) > 0" x-text="angka.total" class="tj-badge"></span>
                </button>
                <div class="pb-notif" x-show="buka" x-cloak x-transition.opacity>
                    <p style="padding: 8px 12px 6px; font-size: 13px; font-weight: 700">Pekerjaan menunggu</p>
                    @foreach ($daftarTugas as [$kunci, $label, $ket])
                        <a href="{{ route($kunci) }}" x-show="(angka['{{ $kunci }}'] ?? 0) > 0">
                            <p style="font-size: 13.5px; font-weight: 700"><span x-text="angka['{{ $kunci }}']"></span> {{ mb_strtolower($label) }}</p>
                            <p class="pb-redup">{{ $ket }}</p>
                        </a>
                    @endforeach
                    <p class="pb-redup" style="padding: 6px 12px 12px" x-show="(angka.total ?? 0) === 0">Tidak ada pekerjaan yang menunggu.</p>
                </div>
            </div>
        @endunless
    </section>

    <nav class="tj-pintasan" aria-label="Pintasan">
        @foreach ($pintasan as [$label, $rute, $ikon])
            <a href="{{ route($rute) }}"><span><x-ikon :nama="$ikon" kelas="h-4 w-4" /></span>{{ $label }}</a>
        @endforeach
    </nav>

    {{-- ================= RINGKASAN: satu baris pendek ================= --}}
    <div class="tj-tiga">
        @foreach ([
            ['Saldo piutang pokok', Fungsi::rupiah($totalSaldo), 'seluruh kontrak berjalan', 'uang', 'background:#EEF2FB; color:#1F4AA0'],
            ['Tunggakan', Fungsi::rupiah($totalTunggakan), $jumlahMenunggak > 0 ? Fungsi::angka($jumlahMenunggak * 100).' mitra perlu ditagih' : 'Tidak ada tunggakan', 'peringatan', $jumlahMenunggak > 0 ? 'background:#FEE2E2; color:#B91C1C' : 'background:#E4F7EC; color:#15803D'],
            ['Kontrak berjalan', Fungsi::angka($jumlahKontrak * 100), 'sudah disalurkan dan belum lunas', 'kontrak', 'background:#E3F5FD; color:#0B79B3'],
        ] as [$label, $nilai, $ket, $ikon, $gaya])
            <section class="pb-kartu tj-angka">
                <span class="pb-ringkas-ikon" style="{{ $gaya }}"><x-ikon :nama="$ikon" kelas="h-6 w-6" /></span>
                <div class="min-w-0">
                    <p class="pb-redup">{{ $label }}</p>
                    <p class="tj-angka-besar">{{ $nilai }}</p>
                    <p class="pb-redup">{{ $ket }}</p>
                </div>
            </section>
        @endforeach
    </div>

    {{-- ================= PERLU DITAGIH DAN KOLEKTIBILITAS: dua kartu sama tinggi ================= --}}
    <div class="tj-dua">
        <section class="pb-kartu tj-tumpuk">
            <div class="pb-kartu-kepala">
                <h2 class="pb-kartu-judul">Perlu Ditagih</h2>
                <span class="pb-redup">urut dari telat terlama</span>
            </div>
            <div class="tj-tagih">
                <div class="pb-hari {{ $jumlahMenunggak ? 'pb-telat' : '' }}" @if (! $jumlahMenunggak) style="background: #E3F8EC; color: #13734A" @endif>
                    <span class="pb-hari-angka">{{ Fungsi::angka($jumlahMenunggak * 100) }}</span>
                    <span class="pb-hari-teks">mitra</span>
                </div>
                <div class="tj-tagih-isi">
                    <div>
                        <p class="pb-redup">Total tunggakan</p>
                        <p class="tj-angka-besar">{{ Fungsi::rupiah($totalTunggakan) }}</p>
                    </div>
                    @if ($jumlahMenunggak && $bukaRincian)<a href="{{ route('perlu-ditagih') }}" class="pb-tombol-gradasi">Lihat semua</a>@endif
                </div>
            </div>
            @if ($menunggak->isEmpty())
                <x-kosong ikon="centang">Tidak ada tunggakan.</x-kosong>
            @else
                <ul class="tj-daftar">
                    @foreach ($menunggak as $b)
                        @php $hp = trim((string) $b['kontrak']->hp, ' /-0') ? trim((string) $b['kontrak']->hp) : null; @endphp
                        <li>
                            <div>
                                <p>@if ($bukaRincian)<a class="tj-nama-tagih" href="{{ route('kartu-piutang', ['kontrak' => $b['kontrak']->no_kontrak]) }}">{{ $b['kontrak']->no_kontrak }} · {{ $b['kontrak']->nama_peminjam }}</a>@else<span class="tj-nama-tagih">{{ $b['kontrak']->no_kontrak }} · {{ $b['kontrak']->nama_peminjam }}</span>@endif</p>
                                <p class="pb-redup">{{ $b['kontrak']->kabupaten }} · telat {{ Fungsi::angka($b['posisi']['telat'] * 100) }} hari{{ $hp ? ' · '.$hp : '' }}</p>
                            </div>
                            <x-status :nilai="$b['posisi']['kolektibilitas']" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Kolektibilitas: donat bulan yang dipilih, tabel perbandingan dengan bulan sebelumnya --}}
        <section class="pb-kartu tj-tumpuk">
            <div class="pb-kartu-kepala">
                <h2 class="pb-kartu-judul">Kolektibilitas</h2>
                <span class="pb-redup">{{ $kolIni['judul'] }}</span>
            </div>
            <div class="tj-kol-atas">
                <div class="tj-donat">
                    <svg width="100%" height="100%" viewBox="0 0 132 132" role="img" aria-label="Lancar {{ number_format($persenLancar, 1, ',', '.') }} persen dari saldo pokok">
                        <circle cx="66" cy="66" r="52" fill="none" stroke="#EAF0F8" stroke-width="14" />
                        @php $mulai = 0; @endphp
                        @foreach ($kolIni['kategori'] as $kategori => $isi)
                            @php $panjang = $jumlahSaldo > 0 ? $isi['saldo'] / $jumlahSaldo * $keliling : 0; @endphp
                            @if ($panjang > 0)<circle cx="66" cy="66" r="52" fill="none" stroke="{{ $warnaKategori[$kategori] }}" stroke-width="14"
                                stroke-dasharray="{{ round(max($panjang, 1.5), 2) }} {{ round($keliling, 2) }}" stroke-dashoffset="{{ round(-$mulai, 2) }}" transform="rotate(-90 66 66)"><title>{{ $kategori }}: {{ Fungsi::rupiah($isi['saldo']) }}</title></circle>@endif
                            @php $mulai += $panjang; @endphp
                        @endforeach
                    </svg>
                    <div class="tj-donat-teks">
                        <span style="font-size: 21px; font-weight: 800; line-height: 1.1; color: #14215A">{{ number_format($persenLancar, 1, ',', '.') }}%</span>
                        <span class="pb-redup">Lancar</span>
                    </div>
                </div>
                <form method="GET">
                    <x-field name="bulan" label="Bulan" jenis="select" :kosong="false" :value="$dipilih->month"
                             :opsi="collect(range(1, 12))->mapWithKeys(fn ($b) => [$b => Fungsi::tanggal(Carbon::create(2024, $b, 1), 'F')])->all()" />
                    <x-field name="tahun" label="Tahun" jenis="select" :kosong="false" :value="$dipilih->year" :opsi="collect(range(now()->year, 2010))->mapWithKeys(fn ($t) => [$t => $t])->all()" />
                </form>
            </div>
            <table class="tj-banding" aria-label="Jumlah mitra dan saldo pokok per kategori">
                <thead>
                    <tr><th rowspan="2">Kategori</th>@foreach ($kolektibilitas as $k)<th colspan="2" class="tj-bulan" title="Posisi {{ Fungsi::tanggal($k['tanggal']) }}">{{ Fungsi::tanggal($k['tanggal'], 'M Y') }}</th>@endforeach</tr>
                    <tr>@foreach ($kolektibilitas as $k)<th class="tj-awal">Mitra</th><th>Saldo pokok</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($warnaKategori as $kategori => $warna)
                        <tr>
                            <td><span class="pb-legenda-titik" style="background: {{ $warna }}"></span>{{ $kategori }}</td>
                            @foreach ($kolektibilitas as $k)
                                <td class="tj-awal">@if ($bukaRincian)<a class="hover:underline" href="{{ $tautanKolektibilitas($k['tanggal'], $kategori) }}">{{ Fungsi::angka($k['kategori'][$kategori]['jumlah'] * 100) }}</a>@else{{ Fungsi::angka($k['kategori'][$kategori]['jumlah'] * 100) }}@endif</td>
                                <td>{{ Fungsi::angka($k['kategori'][$kategori]['saldo']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr>
                    <td>Jumlah</td>
                    @foreach ($kolektibilitas as $k)<td class="tj-awal">{{ Fungsi::angka(collect($k['kategori'])->sum('jumlah') * 100) }}</td><td>{{ Fungsi::angka(collect($k['kategori'])->sum('saldo')) }}</td>@endforeach
                </tr></tfoot>
            </table>
            @if ($kolIni['pkbl'])
                <p class="tj-catatan">{{ Fungsi::angka($kolIni['pkbl'] * 100) }} kontrak lama masih memakai posisi 30 Juni 2024 (data PKBL terakhir), karena belum ada transaksi baru.</p>
            @elseif ($kolIni['lama'])
                <p class="tj-catatan">Dihitung ulang dari kartu cicilan dan jurnal. Angka resmi PKBL bulan ini ada di Laporan Kolektibilitas, pilihan Data lama PKBL.</p>
            @endif
        </section>
    </div>

    @if ($mgr)
        {{-- ================= KINERJA (Manager dan VP) ================= --}}
        @php $maksBulan = max(1, $manager['per_bulan']->max()); @endphp
        <div class="tj-tiga">
            <section class="pb-kartu">
                <p class="pb-redup">Penyaluran s.d. hari ini ({{ $manager['tahun'] }})</p>
                <p class="tj-angka-besar">{{ Fungsi::rupiah($manager['disalurkan']) }}</p>
                <p class="pb-redup">Dana pinjaman yang sudah disalurkan</p>
            </section>
            <section class="pb-kartu">
                <p class="pb-redup">Tingkat pengembalian (kolektibilitas)</p>
                <p class="tj-angka-besar">{{ number_format($manager['persen_kolektibilitas'], 2, ',', '.') }}%</p>
                <div class="tj-ukur"><div style="width: {{ min(100, $manager['persen_kolektibilitas']) }}%"></div></div>
                <p class="pb-redup mt-2">Skor {{ $manager['skor_kolektibilitas'] }} dari 3</p>
            </section>
            <section class="pb-kartu">
                <p class="pb-redup">Efektivitas penyaluran</p>
                <p class="tj-angka-besar">{{ number_format($manager['persen_efektivitas'], 2, ',', '.') }}%</p>
                <div class="tj-ukur"><div style="width: {{ min(100, $manager['persen_efektivitas']) }}%"></div></div>
                <p class="pb-redup mt-2">Skor {{ $manager['skor_efektivitas'] }} dari 3</p>
            </section>
        </div>
        <section class="pb-kartu" style="margin-top: 18px">
            <div class="pb-kartu-kepala">
                <h2 class="pb-kartu-judul">Penerimaan angsuran {{ $manager['tahun'] }}</h2>
                <span class="pb-redup">Total {{ Fungsi::rupiah($manager['penerimaan_tahun']) }} · klik batang untuk rincian bulan</span>
            </div>
            <div class="tj-batang">
                @foreach ($manager['per_bulan'] as $b => $nilaiBulan)
                    <a href="{{ route('rekap-penerimaan', ['mode' => 'bulanan', 'tahun' => $manager['tahun'], 'bulan' => $b]) }}" title="{{ Fungsi::tanggal(Carbon::create($manager['tahun'], $b, 1), 'F').': '.Fungsi::rupiah($nilaiBulan) }}">
                        <b>{{ $nilaiBulan ? number_format($nilaiBulan / 100 / 1000000, 1, ',', '.').' jt' : '' }}</b>
                        <i class="{{ $nilaiBulan ? 'tj-ada' : '' }}" style="height: {{ $nilaiBulan ? max(4, round($nilaiBulan / $maksBulan * 78)) : 2 }}%"></i>
                        {{ Fungsi::tanggal(Carbon::create($manager['tahun'], $b, 1), 'M') }}
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ================= PEKERJAAN, CICILAN, DAN WILAYAH ================= --}}
    @unless ($mgr)
        <section class="pb-kartu" style="margin-top: 18px">
            <h2 class="pb-kartu-judul" style="margin-bottom: 14px">Menunggu Tindakan</h2>
            <div class="tj-baris-tugas">
                @foreach ($daftarTugas as [$kunci, $label, $ket, $ikon])
                    <a href="{{ route($kunci) }}" class="tj-tugas">
                        <span class="pb-ringkas-ikon" style="background:#E3F5FD; color:#0B79B3"><x-ikon :nama="$ikon" kelas="h-6 w-6" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="tj-nama-tagih" style="display: block">{{ $label }}</span>
                            <span class="pb-redup" x-text="(angka['{{ $kunci }}'] ?? {{ $tugas[$kunci] }}) > 0 ? '{{ $ket }}' : 'Tidak ada yang menunggu'">{{ $tugas[$kunci] ? $ket : 'Tidak ada yang menunggu' }}</span>
                        </span>
                        <span class="tj-angka-besar" x-text="angka['{{ $kunci }}'] ?? {{ $tugas[$kunci] }}">{{ $tugas[$kunci] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endunless

    <div style="margin-top: 18px">
        <x-kartu judul="Cicilan masuk bulan ini" keterangan="Setiap cicilan langsung menjadi jurnal angsuran" rapat>
            <x-slot:aksi>@if ($unit)<x-tombol :href="route('cicilan.tambah')" varian="sekunder" kecil ikon="tambah">Entry cicilan</x-tombol>@endif</x-slot:aksi>
            @if ($transaksiTerakhir->isEmpty())
                <x-kosong ikon="uang">Belum ada cicilan bulan ini.</x-kosong>
            @else
                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead><tr><th>Tanggal</th><th>No bukti</th><th>Mitra</th><th class="angka">Jumlah</th></tr></thead>
                        <tbody>
                            @foreach ($transaksiTerakhir as $j)
                                <tr>
                                    <td class="whitespace-nowrap">{{ Fungsi::tanggal($j->tanggal) }}</td>
<<<<<<< HEAD
                                    <td class="font-mono text-xs">{{ $j->nobukti }}</td>
                                    <td>@if ($bukaRincian)<a class="tautan" href="{{ route('kartu-piutang', ['kontrak' => $j->no_kontrak]) }}">{{ $j->no_kontrak }}</a>@else<strong>{{ $j->no_kontrak }}</strong>@endif <span class="text-slate-500">{{ $j->kontrak?->nama_peminjam }}</span></td>
                                    <td class="angka font-semibold">{{ Fungsi::angka($j->detail->sum(fn ($d) => Fungsi::sen($d->pemasukan))) }}</td>
=======
                                    <td class="whitespace-nowrap font-mono text-xs">{{ $j->no_bukti }}</td>
                                    <td><a class="tautan" href="{{ route('kartu-piutang', ['kontrak' => $j->no_kontrak]) }}">{{ $j->no_kontrak }}</a> <span class="text-slate-500">{{ $j->kontrak?->nama_mitra }}</span></td>
                                    <td class="angka font-semibold">{{ Fungsi::angka(Fungsi::rincianCicilan($j)['jumlah']) }}</td>
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-kartu>
    </div>

    <x-kartu judul="Per provinsi" keterangan="Saldo pokok dan tunggakan per wilayah" style="margin-top: 18px" rapat>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>Provinsi</th><th class="angka">Kontrak</th><th class="angka">Saldo pokok</th><th class="angka">% Lancar</th><th class="angka">Tunggakan</th></tr></thead>
                <tbody>
                    @forelse ($perProvinsi as $provinsi => $isi)
                        <tr>
                            <td>@if ($bukaRincian)<a class="tautan" href="{{ route($ruteKolektibilitas, ['provinsi' => $provinsi]) }}">{{ $provinsi }}</a>@else{{ $provinsi }}@endif</td>
                            <td class="angka">{{ Fungsi::angka($isi['jumlah'] * 100) }}</td>
                            <td class="angka">{{ Fungsi::angka($isi['saldo']) }}</td>
                            <td class="angka">{{ $isi['saldo'] > 0 ? number_format($isi['lancar'] / $isi['saldo'] * 100, 1, ',', '.') : '0' }}%</td>
                            <td class="angka text-inti-700">{{ Fungsi::angka($isi['tunggakan']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-kosong ikon="survei">Belum ada piutang berjalan.</x-kosong></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-kartu>
</x-layouts.app>
