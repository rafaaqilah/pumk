@php
    use App\Support\Fungsi;
    $form = ($halaman ?? 'daftar') === 'form';
    $bolehUbah = auth()->user()->punyaPeran('Unit TJSL');
@endphp
<x-layouts.app judul="Entry Cicilan" subjudul="Uang masuk dari Mitra Binaan langsung menjadi jurnal angsuran dan masuk kartu piutang">
    <x-slot:aksi>
        @if ($form)<x-tombol :href="route('cicilan')" varian="sekunder" ikon="kembali">Kembali ke daftar cicilan</x-tombol>
        @else
            <x-tombol :href="request()->fullUrlWithQuery(['unduh' => 'excel'])" varian="sukses" ikon="unduh">Unduh Excel</x-tombol>
            @if ($bolehUbah)<x-tombol :href="route('cicilan.tambah')" ikon="tambah">Entry cicilan</x-tombol>@endif
        @endif
    </x-slot:aksi>
    @if ($form)
    @php
        $ubah = $ubah ?? null;
        $rekLama = $ubah ? Fungsi::rekeningJurnal($ubah) : null;
        $rekLama = isset($pilihanRekening[$rekLama]) ? $rekLama : config('tjsl.bank_utama');
        $awal = [
            'no_kontrak' => old('no_kontrak', $ubah?->no_kontrak ?? $pilihKontrak),
            'jumlah' => old('jumlah', $ubah ? Fungsi::angka($bagianLama['jumlah']) : null),
            'tanggal' => old('tanggal', $ubah?->tanggal?->toDateString() ?? now()->toDateString()),
        ];
    @endphp
    @if ($ubah)<div class="mb-6"><x-status nilai="Menunggu">Mengubah cicilan {{ $ubah->nobukti }}</x-status></div>@endif

    {{-- Dua kolom: form di kiri (2/3), ringkasan kontrak di kanan (1/3). Di layar kecil bertumpuk. --}}
    <div class="grid items-start gap-6 xl:grid-cols-3"
         x-data="entryCicilan('{{ route('cicilan.rincian') }}', {{ Js::from($awal['no_kontrak']) }}, {{ Js::from($awal['jumlah']) }}, {{ Js::from($awal['tanggal']) }}, {{ (int) $ubah?->id_opex }})"
         x-init="periksa()">
        <x-kartu :judul="$ubah ? 'Ubah cicilan '.$ubah->nobukti : 'Entry cicilan'" keterangan="Pembagian otomatis: jasa → pokok tertunggak → angsuran berikutnya → kelebihan bayar" class="xl:col-span-2">
            <form method="POST" action="{{ $ubah ? route('cicilan.ubah', $ubah) : route('cicilan.simpan') }}"
                  data-judul="{{ $ubah ? 'Simpan perubahan cicilan?' : 'Simpan cicilan?' }}"
                  data-konfirmasi="{{ $ubah ? 'Jurnal '.$ubah->nobukti.' akan dihitung ulang. Kartu piutang, buku besar, neraca saldo, dan laporan ikut berubah.' : 'Cicilan akan langsung dicatat sebagai jurnal angsuran dan masuk kartu piutang. Pastikan kontrak, tanggal, dan jumlah sudah benar.' }}"
                  x-on:submit="kirim = true" class="space-y-5">
                @csrf
                @if ($ubah) @method('PUT') @else <input type="hidden" name="token" value="{{ (string) \Illuminate\Support\Str::uuid() }}"> @endif
                <x-form-bagian judul="Data pembayaran"><div class="grid gap-x-5 gap-y-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="f-kontrak" class="mb-1.5 block text-sm font-medium text-slate-700">Nomor kontrak <span class="text-inti-600">*</span></label>
                        <input id="f-kontrak" name="no_kontrak" list="daftar-kontrak" x-model="kontrak" x-on:change="periksa()" required autocomplete="off" placeholder="Ketik nomor kontrak atau nama"
                               @if ($errors->has('no_kontrak')) aria-invalid="true" @endif
                               class="block min-h-11 w-full rounded-xl border-0 px-3.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-navy-600">
                        @error('no_kontrak')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                        <datalist id="daftar-kontrak">
                            @foreach ($pilihanKontrak as $k)<option value="{{ $k->no_kontrak }}">{{ $k->nama_peminjam }} · {{ $k->kabupaten }} · {{ Fungsi::rupiah($k->cicilanperbln) }}/bln</option>@endforeach
                        </datalist>
                    </div>
                    <x-field name="tanggal" label="Tanggal bayar" jenis="date" wajib :value="$awal['tanggal']" x-model="tanggal" x-on:change="periksa()" :max="now()->toDateString()" />
                    <div>
                        <label for="f-jumlah" class="mb-1.5 block text-sm font-medium text-slate-700">Jumlah dibayar <span class="text-inti-600">*</span></label>
                        <input id="f-jumlah" name="jumlah" x-model="jumlah" x-on:input.debounce.400ms="periksa()" inputmode="numeric" autocomplete="off" data-uang required placeholder="0"
                               @if ($errors->has('jumlah')) aria-invalid="true" @endif
                               class="block min-h-11 w-full rounded-xl border-0 px-3.5 text-right text-lg font-semibold tabular-nums shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-navy-600">
                        @error('jumlah')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                    </div>
                </div></x-form-bagian>
                <x-form-bagian judul="Pencatatan"><div class="grid gap-x-5 gap-y-4 md:grid-cols-2">
                    <x-field name="kode_rekening" label="Kode Rekening" jenis="select" wajib :kosong="false" :value="$rekLama" :opsi="$pilihanRekening" />
                    <div>
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">No Bukti</span>
                        <p class="rp-tetap font-mono" @unless ($ubah) x-text="info?.no_bukti ?? 'Otomatis'" @endunless>{{ $ubah?->nobukti ?? 'Otomatis' }}</p>
                        @unless ($ubah)<p class="hint-isian mt-1.5 text-xs text-slate-500">Dibuat otomatis. Nomor final ditetapkan saat disimpan.</p>@endunless
                    </div>
                    <x-field name="keterangan" label="Keterangan" :value="$ubah?->keterangan" placeholder="Opsional" class="md:col-span-2" />
                </div></x-form-bagian>

                <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200">
                    <label class="flex min-h-9 items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="checkbox" name="manual" value="1" x-model="manual" @checked(old('manual')) class="h-5 w-5 rounded border-slate-300"> Atur pokok dan jasa sendiri
                    </label>
                    <div x-show="manual" x-cloak class="mt-3 grid gap-4 md:grid-cols-2">
                        <x-field name="pokok" label="Pokok" jenis="uang" :value="$ubah ? $bagianLama['pokok'] : null" />
                        <x-field name="jasa" label="Jasa" jenis="uang" :value="$ubah ? $bagianLama['jasa'] : null" hint="Sisa dari jumlah dicatat sebagai kelebihan bayar" />
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 pt-5">
                    <x-tombol :href="route('cicilan')" varian="sekunder">Batal</x-tombol>
                    <x-tombol type="submit" ikon="centang" x-bind:disabled="kirim || (info && !info.disalurkan)">{{ $ubah ? 'Simpan perubahan' : 'Simpan cicilan & buat jurnal' }}</x-tombol>
                </div>
            </form>
        </x-kartu>

        {{-- Ringkasan kontrak dan pratinjau pembagian, mengikuti isian di kiri --}}
        <div class="space-y-6">
            <x-kartu judul="Ringkasan kontrak" keterangan="Posisi pada tanggal bayar">
                <div x-show="!info" class="flex flex-col items-center py-6 text-center text-sm text-slate-500">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-navy-50 text-navy-700"><x-ikon nama="kontrak" class="h-6 w-6" /></span>
                    <p class="mt-3">Pilih nomor kontrak untuk melihat saldo, tunggakan, dan pembagian cicilan.</p>
                </div>
                <div x-show="info" x-cloak class="space-y-4 text-sm">
                    <div>
                        <p class="text-base font-semibold text-navy-800" x-text="info?.nama"></p>
                        <p class="text-slate-500" x-text="info?.wilayah"></p>
                        <span class="mt-2 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200" x-text="info?.kolektibilitas + (info?.telat ? ' · telat ' + info.telat + ' hari' : '')"></span>
                    </div>
                    <p x-show="info && !info.disalurkan" class="rounded-xl bg-inti-50 p-3 text-inti-700">Kontrak ini belum disalurkan, cicilan belum bisa dicatat.</p>
                    <dl class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                        <div class="flex justify-between px-3 py-2"><dt class="text-slate-500">Angsuran/bln</dt><dd class="font-semibold tabular-nums" x-text="info?.angsuran_bulanan"></dd></div>
                        <div class="flex justify-between px-3 py-2"><dt class="text-slate-500">Saldo pokok</dt><dd class="font-semibold tabular-nums" x-text="info?.saldo_pokok"></dd></div>
                        <div class="flex justify-between px-3 py-2"><dt class="text-slate-500">Saldo jasa</dt><dd class="font-semibold tabular-nums" x-text="info?.saldo_jasa"></dd></div>
                        <div class="flex justify-between px-3 py-2"><dt class="text-slate-500">Tunggakan</dt><dd class="font-semibold tabular-nums" :class="info?.tunggakan !== 'Rp0' && 'text-inti-700'" x-text="info?.tunggakan"></dd></div>
                    </dl>
                </div>
            </x-kartu>

            <x-kartu judul="Pembagian cicilan" keterangan="Dihitung otomatis dari jumlah dibayar" x-show="info?.bagian && !manual" x-cloak>
                <p class="tj-bagi">Jasa <b x-text="info?.bagian?.jasa"></b></p>
                <p class="tj-bagi">Pokok <b x-text="info?.bagian?.pokok"></b></p>
                <p class="tj-bagi">Lebih bayar <b x-text="info?.bagian?.lebih"></b></p>
            </x-kartu>

            @if ($ubah)
                <x-kartu judul="Data sebelum diubah" :keterangan="$ubah->nobukti.' · '.Fungsi::tanggal($ubah->tanggal)">
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Kontrak</dt><dd class="font-semibold">{{ $ubah->no_kontrak }} · {{ $ubah->kontrak?->nama_peminjam }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Jumlah</dt><dd class="font-semibold tabular-nums">{{ Fungsi::rupiah($bagianLama['jumlah']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Pokok / jasa</dt><dd class="tabular-nums">{{ Fungsi::angka($bagianLama['pokok']) }} / {{ Fungsi::angka($bagianLama['jasa']) }}</dd></div>
                        @if ($bagianLama['lebih'])<div class="flex justify-between"><dt class="text-slate-500">Lebih bayar</dt><dd class="tabular-nums">{{ Fungsi::angka($bagianLama['lebih']) }}</dd></div>@endif
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Kode Rekening</dt><dd class="text-right">{{ \App\Models\Akun::rekening(Fungsi::rekeningJurnal($ubah)) ?: '–' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Waktu entry</dt><dd class="text-right">{{ Fungsi::dientry($ubah->tglUpdate, $ubah->updated) }}</dd></div>
                    </dl>
                </x-kartu>
            @endif
        </div>
    </div>
    @else
    <x-kartu rapat judul="Daftar cicilan" :keterangan="Fungsi::tanggal($dari).' s.d. '.Fungsi::tanggal($sampai)">
        <form method="GET" class="tj-filter print:hidden">
            <x-field name="dari" label="Dari" jenis="date" :value="$dari" class="tj-separuh w-44" />
            <x-field name="sampai" label="Sampai" jenis="date" :value="$sampai" class="tj-separuh w-44" />
            <x-field name="cari" label="Kontrak / nama" :value="$cari" class="w-56" placeholder="Nomor atau nama" />
            <x-tombol-filter />
        </form>
        <style>.cic-daftar th, .cic-daftar td { padding-left: 9px; padding-right: 9px; } .cic-daftar th { white-space: normal; } @media screen { .cic-daftar tbody td { padding-top: 6px !important; padding-bottom: 6px !important; line-height: 1.35; } }</style>
        <div class="cic-daftar overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>Tanggal</th><th>No Bukti</th><th>No Kontrak</th><th>Nama</th><th class="angka">Pokok</th><th class="angka">Jasa</th><th class="angka">Jumlah</th><th>Kode Rekening</th><th>Keterangan</th><th>Waktu entry /<br>diperbarui oleh</th>@if ($bolehUbah)<th class="text-right">Aksi</th>@endif</tr></thead>
                <tbody>
                    @forelse ($daftarCicilan as $c)
                        <tr>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($c['tanggal']) }}</td>
                            <td class="whitespace-nowrap font-mono text-xs">{{ $c['no_bukti'] ?? '–' }}</td>
                            <td>@if ($c['nama'])<a href="{{ route('kartu-piutang', ['kontrak' => $c['no_kontrak']]) }}" class="tautan">{{ $c['no_kontrak'] }}</a>@else{{ $c['no_kontrak'] ?: '–' }}@endif</td>
                            <td style="min-width: 150px">{{ $c['nama'] ?? 'Tidak ada di data mitra' }}</td>
                            <td class="angka">{{ Fungsi::angka($c['pokok']) }}</td>
                            <td class="angka">{{ Fungsi::angka($c['jasa']) }}</td>
                            <td class="angka font-semibold">{{ Fungsi::angka($c['pokok'] + $c['jasa']) }}@if ($c['lebih'])<p class="text-xs font-normal text-slate-500">kelebihan {{ Fungsi::angka($c['lebih']) }}</p>@endif</td>
                            <td class="text-xs">{{ $c['korek'] ?: '–' }}</td>
                            <td class="text-xs text-slate-600" style="min-width: 190px">{{ $c['ket'] ?: '–' }}</td>
                            <td class="text-xs" style="white-space: nowrap">{{ Fungsi::waktuEntry($c['waktu']) }}<br>oleh {{ $c['dicatat'] ?? '–' }}</td>
                            @if ($bolehUbah)
                                <td class="text-right">@if ($c['jurnal']?->bolehDiubah())<x-tombol :href="route('cicilan.edit', $c['jurnal'])" varian="sekunder" kecil ikon="ubah" title="Ubah cicilan {{ $c['jurnal']->nobukti }}">Edit</x-tombol>@else<span class="text-xs text-slate-400">data lama</span>@endif</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $bolehUbah ? 11 : 10 }}"><x-kosong ikon="uang">
                            Belum ada cicilan pada periode ini.
                            @if ($bolehUbah)
                                <x-slot:aksi><x-tombol :href="route('cicilan.tambah')" varian="sekunder" ikon="tambah">Entry cicilan</x-tombol></x-slot:aksi>
                            @endif
                        </x-kosong></td></tr>
                    @endforelse
                </tbody>
                @if ($daftarCicilan->isNotEmpty())
                    <tfoot class="bg-slate-50 font-semibold">
                        <tr><td colspan="4" class="px-3 py-2.5">Jumlah ({{ $daftarCicilan->count() }} transaksi)</td>
                            <td class="angka px-3">{{ Fungsi::angka($daftarCicilan->sum('pokok')) }}</td>
                            <td class="angka px-3">{{ Fungsi::angka($daftarCicilan->sum('jasa')) }}</td>
                            <td class="angka px-3">{{ Fungsi::angka($daftarCicilan->sum('pokok') + $daftarCicilan->sum('jasa')) }}@if ($daftarCicilan->sum('lebih'))<p class="text-xs font-normal text-slate-500">kelebihan {{ Fungsi::angka($daftarCicilan->sum('lebih')) }}</p>@endif</td><td colspan="3"></td>@if ($bolehUbah)<td></td>@endif</tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-kartu>

    @endif

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('entryCicilan', (alamat, kontrak, jumlah, tanggal, kecuali) => ({
                kontrak: kontrak ?? '', jumlah: jumlah ?? '', tanggal, info: null, manual: {{ old('manual') ? 'true' : 'false' }}, kirim: false,
                periksa() {
                    if (!this.kontrak) { this.info = null; return; }
                    const q = new URLSearchParams({ no_kontrak: this.kontrak, tanggal: this.tanggal, jumlah: this.jumlah || '0' });
                    if (kecuali) q.set('kecuali', kecuali); // saat mengubah, cicilan ini tidak ikut dihitung
                    fetch(alamat + '?' + q, { headers: { Accept: 'application/json' } })
                        .then((r) => (r.ok ? r.json() : null)).then((d) => { this.info = d; }).catch(() => { this.info = null; });
                },
            }));
        });
    </script>
</x-layouts.app>
