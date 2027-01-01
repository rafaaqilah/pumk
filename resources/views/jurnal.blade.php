@php
    use App\Support\Fungsi;
    use App\Models\Jurnal;
    $akt = auth()->user()->punyaPeran('Unit TJSL');
    $barisAwal = old('baris', [['kode_akun' => '', 'debet' => '', 'kredit' => ''], ['kode_akun' => '', 'debet' => '', 'kredit' => '']]);
    $contoh = [
        'Angsuran' => 'Cicilan: Dr Bank BRI · Cr Piutang MB, Cr Jasa Adm. Pinjaman (wajib nomor kontrak)',
        'Penyaluran' => 'Penyaluran: Dr Piutang MB · Cr Bank BRI (wajib nomor kontrak)',
        'Piutang' => 'Reklasifikasi/hapus buku: Dr Piutang Bermasalah · Cr Piutang MB',
        'Penyisihan' => 'Penyisihan: Dr Beban Penyisihan Piutang · Cr Alokasi Penyisihan Piutang',
        'Pendapatan' => 'Pendapatan: Dr Bank · Cr Pendapatan Bunga/Jasa Giro/Lain-lain',
        'Beban' => 'Beban: Dr Beban Adm. & Umum · Cr Bank/Kas',
        'Saldo Awal' => 'Saldo awal akun atau saldo awal piutang kontrak lama',
        'Umum' => 'Jurnal penyesuaian lainnya',
    ];
@endphp
<x-layouts.app judul="Jurnal Umum" subjudul="Cicilan dan penyaluran dijurnal otomatis, jurnal lain dibuat sendiri">
    <div>
        @if (($halaman ?? 'daftar') === 'daftar')
            <x-slot:aksi>
                <x-tombol :href="request()->fullUrlWithQuery(['cetak' => 1, 'page' => null, 'lihat' => null])" target="_blank" varian="sekunder" ikon="cetak">Cetak</x-tombol>
                <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
                @if ($akt)<x-tombol :href="route('jurnal.tambah')" ikon="tambah">Input jurnal</x-tombol>@endif
            </x-slot:aksi>
        @endif
        @if (($halaman ?? 'daftar') === 'form' && $akt)
            <x-slot:aksi><x-tombol :href="route('jurnal')" varian="sekunder" ikon="kembali">Kembali ke daftar jurnal</x-tombol></x-slot:aksi>
            <x-kartu judul="Input jurnal sendiri" keterangan="Untuk jurnal piutang, penyisihan, beban, pendapatan, saldo awal, atau koreksi. Jurnal dengan nomor kontrak langsung masuk kartu piutang mitra tersebut." class="mb-6">
                <form method="POST" action="{{ route('jurnal.simpan') }}" data-judul="Simpan jurnal?" data-konfirmasi="Pastikan akun, debet, dan kredit sudah benar. Jurnal dengan nomor kontrak langsung masuk kartu piutang."
                      x-data="{ kirim: false, nomor: '', tanggal: {{ Js::from(old('tanggal', now()->toDateString())) }},
                                perkiraan() { fetch('{{ route('jurnal.nomor') }}?' + new URLSearchParams({ jenis: this.jenis, tanggal: this.tanggal }), { headers: { Accept: 'application/json' } }).then((r) => r.ok ? r.json() : {}).then((d) => { this.nomor = d.nomor ?? ''; }).catch(() => { this.nomor = ''; }) },
                                jenis: {{ Js::from(old('jenis', 'Umum')) }}, contoh: {{ Js::from($contoh) }}, terkait: {{ Js::from(Fungsi::AKUN_JURNAL) }}, semua: false,
                                cocok(kode) { const a = this.terkait[this.jenis]; return this.semua || ! a || a.some((x) => String(kode).startsWith(x)); },
                                saringAkun() { this.baris.forEach((b) => { if (b.kode_akun && ! this.cocok(b.kode_akun)) b.kode_akun = ''; }); },
                                baris: {{ Js::from(array_values($barisAwal)) }},
                                get debet() { return this.baris.reduce((t, b) => t + keAngka(b.debet), 0) },
                                get kredit() { return this.baris.reduce((t, b) => t + keAngka(b.kredit), 0) },
                                get seimbang() { return this.debet > 0 && Math.abs(this.debet - this.kredit) < 0.005 } }"
                      x-init="semua = baris.some((b) => b.kode_akun && ! cocok(b.kode_akun)); perkiraan(); $watch('jenis', () => { semua = false; saringAkun(); perkiraan(); }); $watch('tanggal', () => perkiraan())"
                      x-on:submit="kirim = true">
                    @csrf
                    <input type="hidden" name="token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="rp-grid rp-tiga">
                        <x-field name="tanggal" label="Tanggal" jenis="date" wajib :value="now()->toDateString()" :max="now()->toDateString()" x-model="tanggal" />
                        <x-field name="jenis" label="Jenis jurnal" jenis="select" wajib :kosong="false" x-model="jenis" :opsi="array_combine(Jurnal::JENIS, Jurnal::JENIS)" />
                        <div>
                            <span class="mb-1.5 block text-sm font-medium text-slate-700">No Bukti</span>
                            <p class="rp-tetap font-mono" x-text="nomor || 'Otomatis'">Otomatis</p>
                            <p class="hint-isian mt-1.5 text-xs text-slate-500">Perkiraan. Nomor final ditetapkan saat disimpan.</p>
                        </div>
                    </div>
                    <div class="rp-grid" style="margin-top: 16px">
                        <x-field name="no_kontrak" label="Nomor kontrak" jenis="select" kosong="— Tanpa kontrak —" data-cari="Cari nomor kontrak atau nama…" :opsi="$pilihanKontrak->mapWithKeys(fn ($k) => [$k->no_kontrak => $k->no_kontrak.' · '.$k->nama_peminjam])->all()" />
                        <x-field name="keterangan" label="Keterangan" wajib />
                    </div>
                    <p class="mt-3 rounded-xl bg-navy-50 px-4 py-2 text-xs text-navy-700" x-text="contoh[jenis]"></p>

                    <label class="mt-3 flex items-center gap-2 text-sm text-slate-600" x-show="terkait[jenis]" x-cloak>
                        <input type="checkbox" x-model="semua" x-on:change="if (! semua) saringAkun()" class="h-4 w-4">
                        <span>Tampilkan semua akun <span class="text-xs text-slate-500">(centang bila akun yang dicari tidak ada di pilihan)</span></span>
                    </label>

                    <div class="mt-4" style="overflow: visible">
                        <table class="tabel">
                            <thead><tr><th class="w-1/2">Kode Rekening (COA)</th><th class="angka">Debet</th><th class="angka">Kredit</th><th></th></tr></thead>
                            <tbody>
                                <template x-for="(b, i) in baris" :key="i">
                                    <tr>
                                        <td><select :name="`baris[${i}][kode_akun]`" x-model="b.kode_akun" data-cari="Ketik kode atau nama akun…" aria-label="Kode Rekening" class="min-h-11 w-full rounded-lg border-0 px-2 text-sm ring-1 ring-slate-300">
                                            <option value="">— Pilih akun —</option>
                                            @foreach ($pilihanAkun as $kode => $nama)<option value="{{ $kode }}" x-bind:hidden="! cocok('{{ $kode }}')">{{ $nama }}</option>@endforeach
                                        </select></td>
                                        <td><input :name="`baris[${i}][debet]`" x-model="b.debet" x-on:input="if (keAngka(b.debet) > 0) b.kredit = ''" inputmode="decimal" class="min-h-11 w-full rounded-lg border-0 px-2 text-right text-sm tabular-nums ring-1 ring-slate-300"></td>
                                        <td><input :name="`baris[${i}][kredit]`" x-model="b.kredit" x-on:input="if (keAngka(b.kredit) > 0) b.debet = ''" inputmode="decimal" class="min-h-11 w-full rounded-lg border-0 px-2 text-right text-sm tabular-nums ring-1 ring-slate-300"></td>
                                        <td><button type="button" x-show="baris.length > 2" x-on:click="baris.splice(i, 1)" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-inti-50 hover:text-inti-600" aria-label="Hapus baris"><x-ikon nama="tutup" /></button></td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot class="bg-slate-50 font-semibold">
                                <tr>
                                    <td class="px-3 py-2.5"><button type="button" class="tautan text-sm" x-on:click="baris.push({ kode_akun: '', debet: '', kredit: '' }); $nextTick(() => window.isianTjsl?.($root))">+ Tambah baris</button></td>
                                    <td class="angka px-3" x-text="rupiah(debet)"></td>
                                    <td class="angka px-3" x-text="rupiah(kredit)"></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @error('baris')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                    <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                        <span x-show="!seimbang" class="text-sm text-inti-700">Debet dan kredit belum seimbang</span>
                        <span x-show="seimbang" x-cloak class="text-sm text-emerald-700">Seimbang</span>
                        <x-tombol :href="route('jurnal')" varian="sekunder">Batal</x-tombol>
                        <x-tombol type="submit" ikon="centang" x-bind:disabled="kirim || !seimbang">Simpan jurnal</x-tombol>
                    </div>
                </form>
            </x-kartu>
        @else

        @if ($lihat)
            <x-kartu :judul="'Jurnal '.$lihat->nobukti" :keterangan="Fungsi::tanggal($lihat->tanggal, 'd F Y').' · '.$lihat->jenis.($lihat->no_kontrak ? ' · kontrak '.$lihat->no_kontrak.' '.$lihat->kontrak?->nama_peminjam : '').' · '.($lihat->otomatis ? 'otomatis' : 'manual')" class="mb-6" rapat>
                <x-slot:aksi><x-tombol type="button" varian="sekunder" kecil ikon="cetak" x-on:click="window.print()">Cetak bukti</x-tombol></x-slot:aksi>
                <p class="px-6 pt-4 text-sm text-slate-600">{{ $lihat->keterangan }}</p>
                <p class="px-6 pt-1 text-sm text-slate-600">Diperbarui oleh: <span class="font-semibold text-slate-800">{{ trim((string) $lihat->updated) ?: '–' }}</span> · {{ Fungsi::waktuEntry($lihat->tglUpdate) }}</p>
                <table class="tabel mt-2">
                    <thead><tr><th>Akun</th><th class="angka">Debet</th><th class="angka">Kredit</th></tr></thead>
                    <tbody>
                        @foreach ($lihat->detail as $d)
                            <tr><td><span class="font-mono text-xs">{{ $d->id_akun }}</span> {{ $d->akun?->nama }}</td><td class="angka">{{ Fungsi::sen($d->pemasukan) ? Fungsi::angka($d->pemasukan) : '' }}</td><td class="angka">{{ Fungsi::sen($d->pengeluaran) ? Fungsi::angka($d->pengeluaran) : '' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </x-kartu>
        @endif

        <div class="mb-4 flex flex-wrap gap-2 print:hidden">
            @php $tabAktif = $filter['kelompok'] ?? null; @endphp
            <a href="{{ route('jurnal', array_filter(['dari' => $dari, 'sampai' => $sampai])) }}" @class(['inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-semibold ring-1', 'bg-navy-800 text-white ring-navy-800' => ! $tabAktif, 'bg-kertas text-navy-800 ring-slate-300 hover:bg-slate-50' => $tabAktif])>Semua jurnal</a>
            @foreach (\App\Http\Controllers\JurnalController::KELOMPOK as $kunci => [$judulTab])
                <a href="{{ route('jurnal', ['kelompok' => $kunci, 'dari' => $dari, 'sampai' => $sampai]) }}" @class(['inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-semibold ring-1', 'bg-navy-800 text-white ring-navy-800' => $tabAktif === $kunci, 'bg-kertas text-navy-800 ring-slate-300 hover:bg-slate-50' => $tabAktif !== $kunci])>{{ $judulTab }}</a>
            @endforeach
        </div>

        <x-kartu rapat>
            <form method="GET" class="tj-filter print:hidden">
                @if ($tabAktif)<input type="hidden" name="kelompok" value="{{ $tabAktif }}">@endif
                <x-field name="dari" label="Dari" jenis="date" :value="$dari" />
                <x-field name="sampai" label="Sampai" jenis="date" :value="$sampai" />
                <x-field name="jenis" label="Jenis" jenis="select" kosong="Semua" :value="$filter['jenis'] ?? null" :opsi="array_combine(Jurnal::JENIS, Jurnal::JENIS)" class="w-40" />
                <x-field name="sumber" label="Dibuat" jenis="select" kosong="Semua" :value="$filter['sumber'] ?? null" :opsi="['otomatis' => 'Otomatis', 'manual' => 'Manual']" class="w-36" />
                <x-field name="cari" label="No bukti / kontrak / ket." :value="$filter['cari'] ?? null" class="w-56" />
                <x-tombol-filter />
            </form>
            {{-- Susunan Transaksi Jurnal sesuai contoh perusahaan --}}
            <style>
                .jt { width: 100%; min-width: 1030px; border-collapse: collapse; font-size: 12px; color: #1E293B; }
                .jt th { padding: 9px 8px; border: 1px solid #CBD5E1; background: #F1F5F9; font-weight: 700; text-align: center; }
                .jt td { padding: 6px; border: 1px solid #E2E8F0; vertical-align: top; }
                .jt .jt-angka { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
                .jt .jt-baru td { border-top: 1px solid #64748B; }
                .jt tfoot td { font-weight: 700; background: #F8FAFC; }
                @media print { @page { size: landscape; margin: 10mm; } .jt { min-width: 0; font-size: 8.5px; } .jt td, .jt th { padding: 3px 4px; } .jt thead { display: table-header-group; } .jt tfoot { display: table-row-group; } .jt tr { break-inside: avoid; } }
            </style>
            <div class="px-6 pt-6 print:p-0"><x-laporan.kepala :judul="$judul[0]" :baris="[$judul[1], $judul[2]]" :tengah="false" style="margin-bottom: 0" /></div>
            <div class="overflow-x-auto px-6 pt-4">
                <table class="jt">
                    <thead><tr><th>No/idOpex</th><th>Korek/Deskripsi</th><th>Tanggal</th><th>Pemasukan</th><th>Pengeluaran</th><th>Saldo</th><th>Keterangan</th><th>No Bukti</th><th>Diperbarui oleh</th></tr></thead>
                    <tbody>
                        @php $jurnalLalu = null; @endphp
                        @forelse ($daftarJurnal as $b)
                            <tr @class(['jt-baru' => $b['jurnal'] !== $jurnalLalu])>
                                <td class="whitespace-nowrap">{{ $b['no'] }} / {{ $b['id'] }}</td>
                                <td style="min-width: 150px">{{ $b['akun'] }}</td>
                                <td class="whitespace-nowrap">{{ $b['tanggal'] }}</td>
                                <td class="jt-angka">{{ Fungsi::duaDesimal($b['pemasukan']) }}</td>
                                <td class="jt-angka">{{ Fungsi::duaDesimal($b['pengeluaran']) }}</td>
                                <td class="jt-angka">{{ Fungsi::duaDesimal($b['saldo']) }}</td>
                                <td style="min-width: 140px">{{ $b['keterangan'] }}</td>
                                <td style="word-break: break-all; min-width: 105px"><a href="{{ request()->fullUrlWithQuery(['lihat' => $b['jurnal'], 'cetak' => null]) }}" class="hover:underline">{{ $b['nobukti'] }}</a></td>
                                <td style="min-width: 88px">{{ $b['oleh'] ?: '–' }}<br><span class="text-slate-500">{{ $b['waktu'] }}</span></td>
                            </tr>
                            @php $jurnalLalu = $b['jurnal']; @endphp
                        @empty
                            <tr><td colspan="9" style="padding: 40px; text-align: center; color: #64748B">Belum ada jurnal pada filter ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td colspan="3">Total{{ $daftarJurnal->hasPages() ? ' (semua halaman)' : '' }}</td><td class="jt-angka">{{ Fungsi::duaDesimal($total['pemasukan']) }}</td><td class="jt-angka">{{ Fungsi::duaDesimal($total['pengeluaran']) }}</td><td colspan="4"></td></tr></tfoot>
                </table>
            </div>
            <div class="px-6 py-4 print:hidden">{{ $daftarJurnal->links() }}</div>
            @if ($cetak)<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>@endif
        </x-kartu>
        @endif
    </div>
</x-layouts.app>
