@php use App\Support\Fungsi; $ops = auth()->user()->punyaPeran('Unit TJSL'); @endphp
<x-layouts.app judul="Verifikasi Konfirmasi" subjudul="Konfirmasi pembayaran dari Portal Mitra · diterima langsung menjadi jurnal angsuran">
    <div class="mb-6 flex flex-wrap gap-2">
        @foreach (['Menunggu', 'Diterima', 'Ditolak'] as $s)
            <a href="{{ route('verifikasi', ['status' => $s]) }}" @class(['inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-semibold ring-1', 'bg-navy-800 text-white ring-navy-800' => $status === $s, 'bg-kertas text-navy-800 ring-slate-300 hover:bg-slate-50' => $status !== $s])>{{ $s }}</a>
        @endforeach
    </div>

    @if ($lihat)
        @php $kontrak = $lihat->pengguna?->kontrak; @endphp
        <x-kartu :judul="'Konfirmasi #'.$lihat->id.' · '.($kontrak?->no_kontrak ?? '-').' '.($kontrak?->nama_peminjam ?? '')" :keterangan="'Dikirim '.Fungsi::tanggal($lihat->created_at, 'd M Y H:i')" class="mb-6">
            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-500">Tanggal bayar</dt><dd class="font-semibold">{{ Fungsi::tanggal($lihat->tanggal_bayar) }}</dd></div>
                        <div><dt class="text-slate-500">Jumlah</dt><dd class="text-lg font-bold tabular-nums text-navy-800">{{ Fungsi::rupiah($lihat->jumlah) }}</dd></div>
                        @if ($lihat->nama_pengirim)
                            <div><dt class="text-slate-500">Nama pengirim</dt><dd>{{ $lihat->nama_pengirim }}</dd></div>
                        @endif
                        @if ($lihat->catatan)
                            <div><dt class="text-slate-500">Catatan mitra</dt><dd>{{ $lihat->catatan }}</dd></div>
                        @endif
                        <div><dt class="text-slate-500">Status</dt><dd><x-status :nilai="$lihat->status" /></dd></div>
                        @if ($posisi)
                            <div><dt class="text-slate-500">Saldo pinjaman</dt><dd class="tabular-nums">{{ Fungsi::rupiah($posisi['saldo_jumlah']) }}</dd></div>
                            <div><dt class="text-slate-500">Tunggakan</dt><dd class="tabular-nums text-inti-700">{{ Fungsi::rupiah($posisi['tunggakan']) }}</dd></div>
                        @endif
                    </dl>
                    @if ($rincian)
                        @php
                            // Hanya bagian yang ada nilainya yang ditulis
                            $bagian = collect(['jasa' => $rincian['jasa'], 'pokok' => $rincian['pokok'], 'kelebihan' => $rincian['lebih']])->filter();
                            $jasaLunas = ! $rincian['jasa'] && $posisi && $posisi['pinjaman_jasa'] > 0 && $posisi['saldo_jasa'] <= 0;
                        @endphp
                        <p class="mt-4 rounded-xl bg-slate-50 p-3 text-sm">Bila diterima: @foreach ($bagian as $nama => $nilai){{ $loop->first ? '' : ', ' }}{{ $nama }} <strong>{{ Fungsi::rupiah($nilai) }}</strong>@endforeach{{ $jasaLunas ? ' (jasa sudah lunas)' : '' }}.</p>
                    @endif
                    @if ($lihat->status === 'Ditolak')<p class="mt-4 rounded-xl bg-inti-50 p-3 text-sm text-inti-700">Alasan: {{ $lihat->alasan_tolak }}</p>@endif
                    @if ($lihat->jurnal)
                        <dl class="mt-4 grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3 text-sm">
                            <div><dt class="text-slate-500">No Bukti</dt><dd class="font-mono">{{ $lihat->jurnal->nobukti }}</dd></div>
                            <div><dt class="text-slate-500">Kode Rekening</dt><dd>{{ \App\Models\Akun::rekening(Fungsi::rekeningJurnal($lihat->jurnal)) ?: '–' }}</dd></div>
                            <div class="col-span-2"><dt class="text-slate-500">Waktu entry</dt><dd>{{ Fungsi::dientry($lihat->jurnal->tglUpdate, $lihat->jurnal->updated) }}</dd></div>
                        </dl>
                    @endif

                    @if ($ops && $lihat->status === 'Menunggu')
                        <div class="mt-6 space-y-4">
                            <form method="POST" action="{{ route('verifikasi.terima', $lihat) }}" data-judul="Terima konfirmasi ini?" data-konfirmasi="Pembayaran akan langsung dicatat sebagai jurnal angsuran. Pastikan dana sudah masuk di mutasi rekening." class="flex flex-wrap items-end gap-3" x-data="{ kirim: false }" x-on:submit="kirim = true">
                                @csrf
                                <x-field name="kode_rekening" label="Kode Rekening" jenis="select" wajib :kosong="false" :value="config('tjsl.bank_utama')" :opsi="$pilihanRekening" class="min-w-64 flex-1" />
                                <x-tombol type="submit" varian="sukses" ikon="centang" class="tj-terima" x-bind:disabled="kirim">Terima & catat cicilan</x-tombol>
                            </form>
                            <form method="POST" action="{{ route('verifikasi.tolak', $lihat) }}" data-bahaya data-judul="Tolak konfirmasi ini?" data-konfirmasi="Mitra akan melihat alasan penolakan di portal." class="flex flex-wrap items-end gap-3">
                                @csrf
                                <x-field name="alasan_tolak" label="Alasan penolakan" class="min-w-64 flex-1" placeholder="Mis. dana belum masuk rekening" />
                                <x-tombol type="submit" varian="bahaya">Tolak</x-tombol>
                            </form>
                        </div>
                    @endif
                </div>
                <div>
                    @php $ekstensi = strtolower(pathinfo($lihat->file_bukti, PATHINFO_EXTENSION)); @endphp
                    @if ($ekstensi === 'pdf')
                        <iframe src="{{ route('verifikasi.bukti', $lihat) }}" class="h-96 w-full rounded-2xl ring-1 ring-slate-200" title="Bukti pembayaran"></iframe>
                    @else
                        <img src="{{ route('verifikasi.bukti', $lihat) }}" alt="Bukti pembayaran" class="max-h-96 w-full rounded-2xl bg-slate-50 object-contain ring-1 ring-slate-200">
                    @endif
                    <a href="{{ route('verifikasi.bukti', $lihat) }}" target="_blank" class="tautan mt-2 inline-block text-sm">Buka bukti di tab baru</a>
                </div>
            </div>
        </x-kartu>
    @endif

    <x-kartu rapat>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>Dikirim</th><th>NK</th><th>Mitra</th><th>Tgl bayar</th><th class="angka">Jumlah</th><th>Status</th><th class="aksi">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftarKonfirmasi as $k)
                        <tr @class(['bg-navy-50/60' => $lihat?->id === $k->id])>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($k->created_at, 'd M Y H:i') }}</td>
                            <td class="font-semibold">{{ $k->pengguna?->no_kontrak }}</td>
                            <td>{{ $k->pengguna?->kontrak?->nama_peminjam }}</td>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($k->tanggal_bayar) }}</td>
                            <td class="angka font-semibold">{{ Fungsi::angka($k->jumlah) }}</td>
                            <td><x-status :nilai="$k->status" /></td>
                            <td class="aksi"><x-tombol :href="route('verifikasi', ['status' => $status, 'lihat' => $k->id])" varian="sekunder" kecil>{{ $k->status === 'Menunggu' && $ops ? 'Periksa' : 'Lihat' }}</x-tombol></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-500"><x-kosong ikon="cari">Tidak ada konfirmasi berstatus {{ $status }}.</x-kosong></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4">{{ $daftarKonfirmasi->links() }}</div>
    </x-kartu>
</x-layouts.app>
