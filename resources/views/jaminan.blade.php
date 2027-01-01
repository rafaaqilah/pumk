@php use App\Support\Fungsi; $ops = auth()->user()->punyaPeran('Unit TJSL'); @endphp
<x-layouts.app judul="Jaminan" subjudul="Jaminan per kontrak · satu kontrak bisa lebih dari satu jaminan · diambil setelah pinjaman lunas">
    @if (($halaman ?? 'daftar') === 'form')
        @php $ubah = $ubah ?? null; @endphp
        <x-slot:aksi><x-tombol :href="route('jaminan')" varian="sekunder" ikon="kembali">Kembali ke daftar jaminan</x-tombol></x-slot:aksi>
        <x-form-satu :action="$ubah ? route('jaminan.ubah', $ubah) : route('jaminan.simpan')" :judul="$ubah ? 'Ubah jaminan kontrak '.$ubah->no_kontrak : 'Entry jaminan'" :batal="route('jaminan')" :simpan="$ubah ? 'Simpan perubahan' : 'Simpan jaminan'">
            <x-form-bagian judul="Kontrak dan jaminan">
                <div class="rp-grid">
                    @if ($ubah)
                        <div>
                            <span class="mb-1.5 block text-sm font-medium text-slate-700">Kontrak</span>
                            <p class="rp-tetap">{{ $ubah->no_kontrak }} · {{ $ubah->kontrak->nama_peminjam }}</p>
                        </div>
                    @else
                        <x-field name="no_kontrak" label="Kontrak" jenis="select" wajib :value="request('kontrak')" data-cari="Cari nomor kontrak atau nama mitra…"
                                 data-hampa="Semua kontrak aktif sudah punya jaminan."
                                 :opsi="$pilihanKontrak->mapWithKeys(fn ($k) => [$k->no_kontrak => $k->no_kontrak.' · '.$k->nama_peminjam])->all()" />
                    @endif
                    <x-field name="nama_jaminan" label="Nama jaminan" :wajib="! $ubah || $ubah->nama_jaminan" maxlength="150" :value="$ubah?->nama_jaminan" placeholder="Mis. BPKB Honda Beat D 1234 AB" />
                    <x-field name="jenis" label="Jenis jaminan" wajib list="daftar-jenis-jaminan" :value="$ubah?->jenis" />
                    <datalist id="daftar-jenis-jaminan"><option value="BPKB Motor"><option value="BPKB Mobil"><option value="Sertifikat Tanah"><option value="Akta Jual Beli"><option value="Girik"></datalist>
                    <x-field name="alamat_jaminan" label="Alamat jaminan" :value="$ubah?->alamat_jaminan" />
                </div>
            </x-form-bagian>
            <x-form-bagian judul="Penyimpanan">
                <div class="rp-grid">
                    <x-field name="tanggal_terima" label="Tanggal masuk" jenis="date" :wajib="! $ubah || $ubah->tanggal_terima" :value="$ubah ? $ubah->tanggal_terima?->toDateString() : now()->toDateString()" :hint="$ubah && ! $ubah->tanggal_terima ? 'Tidak tercatat di data lama. Isi hanya bila tanggalnya pasti.' : null" :max="now()->toDateString()" />
                    <x-field name="tanggal_kembali" label="Tanggal pengambilan" jenis="date" :value="$ubah?->tanggal_kembali?->toDateString()" :max="now()->toDateString()" data-min-dari="#f-tanggal_terima" />
                    <x-field name="tempat_simpan" label="Tempat simpan" :value="$ubah?->tempat_simpan" />
                    <x-field name="keterangan" label="Keterangan" :value="$ubah?->keterangan" />
                </div>
            </x-form-bagian>
        </x-form-satu>
    @else
    @if ($ops)
        <x-slot:aksi><x-tombol :href="route('jaminan.tambah')" ikon="tambah">Entry jaminan</x-tombol></x-slot:aksi>
    @endif

    <x-kartu rapat>
        <form method="GET" class="tj-filter">
            <x-field name="cari" label="Cari kontrak / nama" :value="$filter['cari'] ?? null" class="w-60" />
            <x-field name="status" label="Status" jenis="select" kosong="Semua" :value="$filter['status'] ?? null" :opsi="['Disimpan' => 'Disimpan', 'Dikembalikan' => 'Dikembalikan', 'Tidak tercatat' => 'Tidak tercatat']" class="w-44" />
            <x-tombol-filter />
        </form>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>Kontrak</th><th>Nama jaminan</th><th>Jenis</th><th>Tanggal masuk</th><th>Status</th><th class="aksi">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftarJaminan as $j)
                        <tr>
                            <td><a href="{{ route('jaminan.lihat', $j) }}" class="tautan font-semibold">{{ $j->no_kontrak }}</a><p class="rp-sub">{{ $j->kontrak->nama_peminjam }}</p></td>
                            <td><a href="{{ route('jaminan.lihat', $j) }}" class="rp-utama hover:underline">{{ $j->nama_jaminan ?: '–' }}</a></td>
                            <td>{{ $j->jenis }}</td>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($j->tanggal_terima) }}</td>
                            <td>@if ($j->tanggal_kembali)<x-status nilai="Dikembalikan">Diambil {{ Fungsi::tanggal($j->tanggal_kembali) }}</x-status>@else<x-status :nilai="$j->status" />@endif</td>
                            <td class="aksi" x-data="{ catat: false }">
                                @if ($ops)
                                    <div class="rp-aksi">
                                        <a href="{{ route('jaminan.lihat', $j) }}" class="tautan text-xs font-semibold">Lihat</a>
                                        <span class="rp-pemisah">|</span>
                                        <a href="{{ route('jaminan.edit', $j) }}" class="tautan text-xs">Ubah</a>
                                        <span class="rp-pemisah">|</span>
                                        <a href="{{ route('jaminan.tambah', ['kontrak' => $j->no_kontrak]) }}" class="tautan text-xs">+ Jaminan lain</a>
                                        @if (! $j->tanggal_kembali)
                                            <span class="rp-pemisah">|</span>
                                            <button type="button" class="tautan text-xs" x-on:click="catat = ! catat">Catat diambil</button>
                                        @endif
                                    </div>
                                    @if (! $j->tanggal_kembali)
                                        <form method="POST" action="{{ route('jaminan.kembali', $j) }}" x-show="catat" x-cloak class="mt-2 flex items-center justify-center gap-2">@csrf @method('PUT')
                                            <input type="date" name="tanggal_kembali" required value="{{ $j->tanggal_terima ? now()->toDateString() : '' }}" max="{{ now()->toDateString() }}" class="min-h-9 rounded-lg border-0 bg-isian px-2 text-xs ring-1 ring-slate-300">
                                            <x-tombol type="submit" kecil>Simpan</x-tombol>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500"><x-kosong ikon="cari">Belum ada jaminan.</x-kosong></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4">{{ $daftarJaminan->links() }}</div>
    </x-kartu>
    @endif
</x-layouts.app>
