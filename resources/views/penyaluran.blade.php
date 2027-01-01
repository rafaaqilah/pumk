@php use App\Support\Fungsi; $boleh = auth()->user()->punyaPeran('Unit TJSL'); @endphp
<x-layouts.app judul="Penyaluran Dana" subjudul="Dicatat setelah dana ditransfer lewat BRI, jurnalnya dibuat otomatis">
    @if (($halaman ?? 'daftar') === 'form')
        <x-slot:aksi><x-tombol :href="route('penyaluran')" varian="sekunder" ikon="kembali">Kembali ke data penyaluran</x-tombol></x-slot:aksi>
        @if ($belumDisalurkan->isEmpty())
            <div class="tj-info-form">Semua kontrak aktif sudah tercatat penyalurannya, jadi form di bawah belum bisa disimpan. <a href="{{ route('kontrak.tambah') }}" class="tautan font-semibold">Buat kontrak baru</a> dulu, lalu kontraknya muncul di pilihan.</div>
        @endif
        <x-form-satu :action="route('penyaluran.simpan')" judul="Entry penyaluran" :batal="route('penyaluran')" simpan="Simpan penyaluran & buat jurnal" ikon="kirim" :kunci="$belumDisalurkan->isEmpty()" enctype="multipart/form-data"
                     data-judul="Simpan penyaluran?" data-konfirmasi="Penyaluran akan langsung dijurnal (Piutang Mitra Binaan / Bank). Satu kontrak hanya bisa disalurkan sekali."
                     x-data="{ kirim: false, kontrak: {{ Js::from(old('no_kontrak', $pilihKontrak)) }}, data: {{ Js::from($belumDisalurkan->mapWithKeys(fn ($k) => [$k->no_kontrak => ['nama' => $k->nama_peminjam, 'pinjaman' => Fungsi::rupiah($k->pinjpokok)]])) }} }">
            <x-form-bagian judul="Kontrak dan transfer">
                <div class="rp-grid">
                    <x-field name="no_kontrak" label="Kontrak" jenis="select" wajib x-model="kontrak" data-cari="Cari nomor kontrak, nama, wilayah…" data-hampa="Belum ada kontrak yang menunggu penyaluran."
                        :opsi="$belumDisalurkan->mapWithKeys(fn ($k) => [$k->no_kontrak => $k->no_kontrak.' · '.$k->nama_peminjam.' · '.$k->kabupaten.' · '.Fungsi::rupiah($k->pinjpokok)])->all()"
                        :data-opsi="$belumDisalurkan->mapWithKeys(fn ($k) => [$k->no_kontrak => ['data-tanggal' => $k->tglkontrak->toDateString()]])->all()" :value="$pilihKontrak" />
                    <div>
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Jumlah disalurkan (sesuai kontrak)</span>
                        <p class="rp-tetap font-semibold tabular-nums" x-text="data[kontrak]?.pinjaman ?? '–'">–</p>
                    </div>
                    <x-field name="tanggal" label="Tanggal transfer" jenis="date" wajib :value="now()->toDateString()" :max="now()->toDateString()" data-min-dari="#f-no_kontrak" />
                    <x-field name="no_referensi" label="No. referensi transfer" />
                </div>
            </x-form-bagian>
            <x-form-bagian judul="Rekening">
                <div class="rp-grid">
                    <div>
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Dari rekening</span>
                        <p class="rp-tetap">{{ config('tjsl.rekening_penerimaan')[config('tjsl.bank_utama')] ?? 'Bank BRI' }}</p>
                    </div>
                    <div>
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Bank tujuan</span>
                        <p class="rp-tetap">BRI</p>
                    </div>
                    <x-field name="no_rekening_tujuan" label="No. rekening Mitra Binaan" />
                    <x-field name="atas_nama" label="Atas nama rekening" x-bind:placeholder="data[kontrak]?.nama ?? ''" />
                </div>
            </x-form-bagian>
            <x-form-bagian judul="Bukti dan keterangan">
                <div class="rp-grid">
                    <div x-data="{ pratinjau: null, nama: '' }">
                        <label for="f-bukti" class="mb-1.5 block text-sm font-medium text-slate-700">Bukti transfer <span class="text-slate-400" style="font-weight: 400">(opsional)</span></label>
                        <input id="f-bukti" name="bukti" type="file" accept="image/png,image/jpeg"
                               x-on:change="const f = $event.target.files[0]; nama = f ? f.name + ' · ' + (f.size / 1048576).toFixed(2) + ' MB' : ''; pratinjau = f ? URL.createObjectURL(f) : null"
                               @if ($errors->has('bukti')) aria-invalid="true" @endif
                               class="block min-h-11 w-full rounded-xl border-0 bg-isian px-3.5 py-2 text-sm text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-navy-50 file:px-3 file:py-1.5 file:text-navy-700">
                        @error('bukti')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                        <p class="hint-isian mt-1.5 text-xs text-slate-500">Gambar PNG atau JPG, maksimal 2 MB.</p>
                        <template x-if="pratinjau">
                            <div class="mt-3 flex items-center gap-3 rounded-xl bg-slate-50 ring-1 ring-inset ring-slate-200" style="padding: 8px">
                                <img :src="pratinjau" alt="Pratinjau bukti transfer" class="rounded-lg" style="height: 80px; width: 80px; object-fit: cover">
                                <span class="text-xs text-slate-600" x-text="nama"></span>
                            </div>
                        </template>
                    </div>
                    <x-field name="keterangan" label="Keterangan" />
                </div>
            </x-form-bagian>
        </x-form-satu>
    @else
    <x-slot:aksi>
            <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
            @if ($boleh)<x-tombol :href="route('penyaluran.tambah')" ikon="tambah">Entry penyaluran</x-tombol>@endif
    </x-slot:aksi>
    <x-kartu rapat :judul="'Data penyaluran '.$tahun">
        <form method="GET" class="tj-filter">
            <x-field name="tahun" label="Tahun" jenis="number" :value="$tahun" class="w-28" />
            <x-field name="cari" label="Kontrak / nama" :value="$cari" class="w-56" />
            <x-tombol-filter />
        </form>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>Tanggal penyaluran</th><th>NK</th><th>Mitra</th><th>Wilayah</th><th class="angka">Jumlah</th><th class="aksi">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $d)
                        <tr>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($d->tanggal) }}@if (! $d->tanggal)<p class="rp-sub">Tgl. kontrak {{ Fungsi::tanggal($d->kontrak->tglkontrak) }}</p>@endif</td>
                            <td class="font-semibold"><a class="tautan" href="{{ route('penyaluran.lihat', $d) }}">{{ $d->no_kontrak }}</a></td>
                            <td style="min-width: 160px"><a href="{{ route('penyaluran.lihat', $d) }}" class="rp-utama hover:underline">{{ $d->kontrak->nama_peminjam }}</a><p class="rp-sub">{{ $d->kontrak->sektor }}</p></td>
                            <td>{{ $d->kontrak->kabupaten }}<p class="rp-sub">{{ $d->kontrak->provinsi }}</p></td>
                            <td class="angka font-semibold">{{ Fungsi::angka($d->jumlah) }}</td>
                            <td class="aksi"><a href="{{ route('penyaluran.lihat', $d) }}" class="tautan text-xs">Lihat</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-slate-500"><x-kosong ikon="cari">Belum ada penyaluran pada tahun ini.</x-kosong></td></tr>
                    @endforelse
                </tbody>
                @if ($daftar->isNotEmpty())
                    <tfoot class="bg-slate-50 font-semibold"><tr><td colspan="4" class="px-3 py-2.5">Jumlah {{ $daftar->count() }} Mitra Binaan</td><td class="angka px-3">{{ Fungsi::angka($daftar->sum(fn ($d) => Fungsi::sen($d->jumlah))) }}</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-kartu>

    {{-- Dana yang disalurkan menurut jurnal PKBL (per bulan dan sektor, bukan per mitra) --}}
    @if ($jurnalPkbl->isNotEmpty())
        <x-kartu rapat class="mt-6" :judul="'Dana yang disalurkan menurut jurnal PKBL '.$tahun"
                 keterangan="Dicatat PKBL per sektor, tidak per mitra. Yang ke mitra adalah penyaluran yang sama dengan tabel di atas, jadi jangan dijumlahkan. Yang lewat kerja sama BRI tidak punya data mitra di PKBL.">
            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Sektor</th><th>Dari rekening</th><th class="angka">Jumlah</th></tr></thead>
                    <tbody>
                        @foreach ($jurnalPkbl as $j)
                            <tr>
                                <td class="whitespace-nowrap">{{ Fungsi::tanggal($j['tanggal']) }}</td>
                                <td>{{ $j['keterangan'] }}<p class="rp-sub">{{ $j['bukti'] }}</p></td>
                                <td>{{ $j['sektor'] }}</td>
                                <td class="whitespace-nowrap">{{ $j['rekening'] ?: '–' }}</td>
                                <td class="angka font-semibold">{{ Fungsi::angka($j['jumlah']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-50 font-semibold">
                        <tr><td colspan="4" class="px-3 py-2.5">Langsung ke mitra</td><td class="angka px-3">{{ Fungsi::angka($jurnalPkbl->where('bri', false)->sum('jumlah')) }}</td></tr>
                        @if ($jurnalPkbl->contains('bri', true))
                            <tr><td colspan="4" class="px-3 py-2.5">Lewat kerja sama BRI</td><td class="angka px-3">{{ Fungsi::angka($jurnalPkbl->where('bri', true)->sum('jumlah')) }}</td></tr>
                            <tr><td colspan="4" class="px-3 py-2.5">Jumlah menurut jurnal PKBL</td><td class="angka px-3">{{ Fungsi::angka($jurnalPkbl->sum('jumlah')) }}</td></tr>
                        @endif
                    </tfoot>
                </table>
            </div>
        </x-kartu>
    @endif

    {{-- Rekap bulanan PKBL: tabel danayangdisalurkan22 s.d. 24 --}}
    @if ($rekapPkbl)
        <x-kartu rapat class="mt-6" :judul="'Rekap dana yang disalurkan PKBL '.$tahun" :keterangan="'Dari tabel danayangdisalurkan'.substr((string) $tahun, -2).'. Angka tiap bulan adalah jumlah sejak Januari sampai bulan itu.'">
            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead><tr><th>Sampai bulan</th><th class="angka">Bertambah bulan itu</th><th class="angka">Jumlah sejak Januari</th></tr></thead>
                    <tbody>
                        @foreach ($rekapPkbl as $bulan => $nilai)
                            <tr><td>{{ Fungsi::tanggal(sprintf('%d-%02d-01', $tahun, $bulan), 'F Y') }}</td><td class="angka">{{ Fungsi::angka($nilai - ($rekapPkbl[$bulan - 1] ?? 0)) }}</td><td class="angka font-semibold">{{ Fungsi::angka($nilai) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-kartu>
    @endif
    @endif
</x-layouts.app>
