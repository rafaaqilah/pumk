@php use App\Support\Fungsi; $ops = auth()->user()->punyaPeran('Unit TJSL'); @endphp
<x-layouts.app judul="Kontrak" subjudul="Pembuatan kontrak dari proposal yang Diterima, ketentuan pinjaman, dan status penyaluran dana">
    @if (($halaman ?? 'daftar') === 'tambah' && $ops)
        @php
            $isiProposal = fn ($p) => [
                'nama_mitra' => $p->nama, 'nama_usaha' => $p->nama_usaha, 'sektor' => $p->sektor,
                'provinsi' => $p->provinsi, 'kabupaten' => $p->kabupaten, 'no_telp' => $p->no_telp,
                'no_ktp' => $p->no_ktp, 'alamat' => $p->alamat, 'alamat_usaha' => $p->alamat_usaha,
                'mulai_usaha' => ($p->mulai_usaha ?? $p->survei->first()?->mulai_usaha)?->toDateString(),
                'pinjaman' => Fungsi::angka($p->nilai_disetujui ?? $p->nilai_pengajuan),
            ];
            $ringkasProposal = fn ($p) => ['ubah' => route('proposal.edit', $p), 'nomor' => $p->nomor, 'nama' => $p->nama, 'usaha' => $p->nama_usaha ?: '–', 'wilayah' => $p->kabupaten.', '.$p->provinsi, 'sektor' => $p->sektor,
                'pengajuan' => Fungsi::rupiah($p->nilai_pengajuan), 'disetujui' => Fungsi::rupiah($p->nilai_disetujui ?? $p->nilai_pengajuan), 'putus' => $p->tanggal_keputusan ? Fungsi::tanggal($p->tanggal_keputusan) : '–'];
            $tanggalSurvei = fn ($p) => \Illuminate\Support\Carbon::parse($p->tanggal_keputusan ?? $p->survei_max_tanggal ?? $p->tanggal)->toDateString();
        @endphp
        <x-slot:aksi><x-tombol :href="route('kontrak')" varian="sekunder" ikon="kembali">Kembali ke daftar kontrak</x-tombol></x-slot:aksi>
        <section class="mb-6 rounded-3xl bg-kertas shadow-sm ring-1 ring-slate-200/70">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-base font-semibold text-navy-800">Tambah kontrak</h2>
            </div>
            <form method="POST" action="{{ route('kontrak.simpan') }}" data-judul="Simpan kontrak?" data-konfirmasi="Nomor kontrak tidak bisa diubah setelah disimpan. Pastikan data mitra dan ketentuan pinjaman sudah benar."
                  x-data="{
                      kirim: false,
                      pinjaman: {{ Js::from(old('pinjaman', $dariProposal ? Fungsi::angka($dariProposal->nilai_disetujui ?? $dariProposal->nilai_pengajuan) : '')) }},
                      persen: {{ Js::from(old('persen_jasa', '3')) }}, lama: {{ Js::from(old('lama_bulan', '24')) }},
                      pilihan: null,
                      jasa() { const p = keAngka(this.pinjaman), n = Math.max(1, +this.lama || 1), r = (+this.persen || 0) / 1200; if (!p || r <= 0) return 0; return Math.round((p * r / (1 - Math.pow(1 + r, -n))) * n - p); },
                      bacaPilihan() { const s = document.getElementById('f-id_proposal'); const o = s?.selectedOptions[0]; this.pilihan = o && o.dataset.ringkas ? JSON.parse(o.dataset.ringkas) : null; },
                  }"
                  x-init="bacaPilihan(); document.getElementById('f-id_proposal')?.addEventListener('change', () => bacaPilihan())"
                  x-on:submit="kirim = true">
                @csrf

                <div class="p-6">
                    <x-form-bagian judul="Proposal dan nomor kontrak">
                        <div class="rp-grid"><div>
                            <label for="f-id_proposal" class="mb-1.5 block text-sm font-medium text-slate-700">Proposal</label>
                            <select id="f-id_proposal" name="id_proposal" data-cari="Cari nomor, nama, wilayah…" data-isi-otomatis="#info-isi-proposal"
                                    data-hampa="Belum ada proposal berstatus Diterima. Catat keputusan dulu di menu Proposal."
                                    @if ($errors->has('id_proposal')) aria-invalid="true" @endif
                                    class="block min-h-11 w-full rounded-xl border-0 bg-isian px-3.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300">
                                <option value="">— Tanpa proposal (data lama) —</option>
                                @foreach ($proposalLayak as $p)
                                    <option value="{{ $p->id }}" data-tanggal="{{ $tanggalSurvei($p) }}" data-isi='@json($isiProposal($p), JSON_HEX_APOS | JSON_HEX_QUOT)'
                                            data-ringkas='@json($ringkasProposal($p), JSON_HEX_APOS | JSON_HEX_QUOT)'
                                            @selected((string) old('id_proposal', $dariProposal?->id) === (string) $p->id)>{{ $p->nomor }} · {{ $p->nama }} · {{ $p->kabupaten }} · disetujui {{ Fungsi::rupiah($p->nilai_disetujui ?? $p->nilai_pengajuan) }}</option>
                                @endforeach
                            </select>
                            @error('id_proposal')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                            <p id="info-isi-proposal" hidden></p>
                            @if ($proposalLayak->isEmpty())
                                <p class="mt-2 text-sm text-slate-500">Belum ada proposal berstatus Diterima. <a href="{{ route('survei', ['tab' => 'keputusan']) }}" class="tautan">Catat keputusan proposal</a> terlebih dahulu.</p>
                            @endif
                        </div>
                        <x-field name="no_kontrak" label="Nomor kontrak" wajib /></div>

                            <template x-if="pilihan">
                                <dl class="rp-hitung" style="margin-top: 18px">
                                    <div><dt class="rp-hitung-label">Pemohon</dt><dd class="rp-hitung-nilai" style="font-size: 1rem" x-text="pilihan.nama"></dd><dd class="rp-sub" x-text="pilihan.usaha + ' · ' + pilihan.sektor"></dd></div>
                                    <div><dt class="rp-hitung-label">Wilayah</dt><dd class="rp-hitung-nilai" style="font-size: 1rem" x-text="pilihan.wilayah"></dd><dd class="rp-sub" x-text="'Proposal ' + pilihan.nomor"></dd></div>
                                    <div><dt class="rp-hitung-label">Nilai disetujui</dt><dd class="rp-hitung-nilai" x-text="pilihan.disetujui"></dd><dd class="rp-sub" x-text="'Diputuskan ' + pilihan.putus + ' · diajukan ' + pilihan.pengajuan"></dd></div>
                                </dl>
                            </template>
                    </x-form-bagian>

                    <x-form-bagian judul="Data Mitra Binaan">
                        <p x-show="pilihan" class="mb-4 rounded-xl px-4 py-2.5 text-sm" style="background:#ECFDF5; color:#065F46; box-shadow: inset 0 0 0 1px #A7F3D0">
                            Data ini diambil dari proposal <strong x-text="pilihan?.nomor"></strong> dan dikunci. Kalau ada yang salah, ubah di <a :href="pilihan?.ubah" class="tautan font-semibold">menu Proposal</a>.
                        </p>
                            <div class="rp-grid" data-kunci-oleh="#f-id_proposal">
                                <x-field name="nama_mitra" label="Nama pemilik" wajib :value="$dariProposal?->nama" />
                                <x-field name="nama_usaha" label="Nama usaha" :value="$dariProposal?->nama_usaha" />
                                <x-field name="no_ktp" label="No. KTP" :value="$dariProposal?->no_ktp" inputmode="numeric" />
                                <x-field name="no_telp" label="No. telepon / WhatsApp" :value="$dariProposal?->no_telp" />
                                <x-field name="sektor" label="Sektor usaha" jenis="select" wajib :value="$dariProposal?->sektor" :opsi="array_combine(config('tjsl.sektor'), config('tjsl.sektor'))" />
                                <x-field name="mulai_usaha" label="Mulai usaha" jenis="date" :max="now()->toDateString()" :value="($dariProposal?->mulai_usaha ?? $dariProposal?->survei?->first()?->mulai_usaha)?->toDateString()" />
                                <x-pilih-wilayah :provinsi="$dariProposal?->provinsi" :kabupaten="$dariProposal?->kabupaten" />
                                <x-field name="alamat" label="Alamat rumah" :value="$dariProposal?->alamat" />
                                <x-field name="alamat_usaha" label="Alamat usaha" :value="$dariProposal?->alamat_usaha" />
                            </div>
                    </x-form-bagian>

                    <x-form-bagian judul="Ketentuan pinjaman">
                            <div class="rp-grid rp-3">
                                <x-field name="tanggal_kontrak" label="Tanggal kontrak" jenis="date" wajib :value="now()->toDateString()" data-min-dari="#f-id_proposal" />
                                <x-field name="mulai_cicil" label="Mulai cicil" jenis="date" wajib :value="now()->addMonth()->toDateString()" data-min-dari="#f-tanggal_kontrak" />
                                <x-field name="no_briva" label="No. BRIVA" />
                                <div data-kunci-oleh="#f-id_proposal">
                                    <label for="f-pinjaman" class="mb-1.5 block text-sm font-medium text-slate-700">Pinjaman pokok <span class="text-inti-600">*</span></label>
                                    <div class="uang-bungkus relative">
                                        <span class="uang-rp">Rp</span>
                                        <input id="f-pinjaman" name="pinjaman" x-model="pinjaman" inputmode="numeric" autocomplete="off" data-uang required @if ($errors->has('pinjaman')) aria-invalid="true" @endif
                                               class="block min-h-11 w-full rounded-xl border-0 bg-isian px-3.5 text-right text-sm tabular-nums shadow-sm ring-1 ring-inset ring-slate-300">
                                    </div>
                                    @error('pinjaman')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="f-persen" class="mb-1.5 block text-sm font-medium text-slate-700">Jasa (% per tahun) <span class="text-inti-600">*</span></label>
                                    <input id="f-persen" name="persen_jasa" x-model="persen" type="number" step="1" min="0" max="100" required @if ($errors->has('persen_jasa')) aria-invalid="true" @endif class="block min-h-11 w-full rounded-xl border-0 bg-isian px-3.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300">
                                    @error('persen_jasa')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="f-lama" class="mb-1.5 block text-sm font-medium text-slate-700">Lama pinjaman (bulan) <span class="text-inti-600">*</span></label>
                                    <input id="f-lama" name="lama_bulan" x-model="lama" type="number" min="1" max="36" required @if ($errors->has('lama_bulan')) aria-invalid="true" @endif class="block min-h-11 w-full rounded-xl border-0 bg-isian px-3.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300">
                                    @error('lama_bulan')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="rp-hitung" style="margin-top: 18px">
                                <div><p class="rp-hitung-label">Cicilan per bulan</p>
                                    <p class="rp-hitung-nilai" x-text="rupiah(Math.floor(keAngka(pinjaman) / Math.max(1, lama)) + Math.floor(jasa() / Math.max(1, lama)))"></p></div>
                                <div><p class="rp-hitung-label">Total jasa</p>
                                    <p class="rp-hitung-nilai" x-text="rupiah(jasa())"></p></div>
                                <div x-data="{ mc: '' }" x-init="const el = document.getElementById('f-mulai_cicil'); mc = el.value; el.addEventListener('change', () => mc = el.value); el.addEventListener('input', () => mc = el.value)">
                                    <p class="rp-hitung-label">Jatuh tempo</p>
                                    <p class="rp-hitung-nilai" x-text="(() => { if (!mc) return '–'; const d = new Date(mc + 'T00:00:00'); const n = Math.max(1, +lama || 1); const t = new Date(d.getFullYear(), d.getMonth() + n - 1, 1); const akhir = new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate(); t.setDate(Math.min(d.getDate(), akhir)); return t.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' }); })()"></p></div>
                            </div>
                    </x-form-bagian>
                </div>

                <div class="rp-kaki-step">
                    <x-tombol :href="route('kontrak')" varian="sekunder">Batal</x-tombol>
                    <x-tombol type="submit" ikon="centang" x-bind:disabled="kirim">Simpan kontrak</x-tombol>
                </div>
            </form>
        </section>
    @elseif (($halaman ?? 'daftar') === 'form' && $ubah && $ops)
        <x-slot:aksi><x-tombol :href="route('kontrak')" varian="sekunder" ikon="kembali">Kembali ke daftar kontrak</x-tombol></x-slot:aksi>
        @php $sudahDisalurkan = in_array($ubah->no_kontrak, $disalurkan, true) || \App\Support\Fungsi::posisi($ubah, now()->toDateString())['disalurkan']; @endphp
        <x-kartu :judul="'Ubah kontrak '.$ubah->no_kontrak.' · '.$ubah->nama_peminjam" :keterangan="$sudahDisalurkan ? 'Dana sudah disalurkan: nilai pinjaman dikunci. Mulai cicil dan lama dapat diubah untuk restrukturisasi.' : 'Jasa dan angsuran per bulan dihitung ulang otomatis.'" class="mb-6">
            <form method="POST" action="{{ route('kontrak.ubah', $ubah) }}">
                @csrf @method('PUT')
                @php $realisasiOtomatis = $ubah->penyaluran?->tanggal; @endphp
                <x-form-bagian judul="Tanggal dan jangka waktu">
                    <div class="rp-grid rp-3">
                        <x-field name="tanggal_kontrak" label="Tanggal kontrak" jenis="date" wajib :value="$ubah->tglkontrak->toDateString()" />
                        <x-field name="mulai_cicil" label="Mulai cicil" jenis="date" wajib :value="$ubah->startcicil->toDateString()" data-min-dari="#f-tanggal_kontrak" />
                        <x-field name="lama_bulan" label="Lama (bulan)" jenis="number" wajib :value="$ubah->lama_pinjam" />
                        <x-field name="tanggal_realisasi" label="Tanggal realisasi" jenis="date" :max="now()->toDateString()" :value="$ubah->tanggal_realisasi?->toDateString()"
                                 hint="{{ $realisasiOtomatis ? 'Kosongkan = otomatis '.Fungsi::tanggal($realisasiOtomatis).' (tanggal penyaluran)' : 'Kosongkan = otomatis dari tanggal penyaluran dana' }}" />
                    </div>
                </x-form-bagian>
                <x-form-bagian judul="Ketentuan pinjaman">
                    <div class="rp-grid rp-3">
                        <x-field name="pinjaman" label="Pinjaman pokok" jenis="uang" wajib :value="$ubah->pinjpokok" :readonly="$sudahDisalurkan" />
                        <x-field name="persen_jasa" label="Jasa (%/thn)" jenis="number" step="1" wajib :value="$ubah->jasa" />
                        <div><span class="mb-1.5 block text-sm font-medium text-slate-700">Jasa sudah dibayar</span><p class="rp-tetap">{{ Fungsi::rupiah($ubah->angjasa) }}</p></div>
                        <x-field name="no_briva" label="No. BRIVA" :value="$ubah->VA" />
                    </div>
                </x-form-bagian>
                <x-form-bagian judul="Status dan catatan">
                    <div class="rp-grid rp-3">
                        <x-field name="status" label="Status" jenis="select" wajib :kosong="false" :value="$ubah->status" :opsi="array_combine(\App\Http\Controllers\KontrakController::STATUS, \App\Http\Controllers\KontrakController::STATUS)" />
                        <x-field name="catatan" label="Catatan" jenis="textarea" baris="1" :value="$ubah->catatan" />
                    </div>
                </x-form-bagian>
                <div class="mt-6 flex justify-end gap-3">
                    <x-tombol :href="route('kontrak')" varian="sekunder">Batal</x-tombol>
                    <x-tombol type="submit" ikon="centang">Simpan kontrak</x-tombol>
                </div>
            </form>
        </x-kartu>
    @else

    @if ($ops)
        <x-slot:aksi><x-tombol :href="route('kontrak.tambah')" ikon="tambah">Tambah kontrak</x-tombol></x-slot:aksi>
            @if ($proposalLayak->isNotEmpty())
        <div class="mb-6 flex flex-wrap items-center gap-3">
                <span class="text-sm text-slate-500">Proposal Diterima belum dibuat kontrak:</span>
                @foreach ($proposalLayak as $p)
                    <a href="{{ route('kontrak.tambah', ['proposal' => $p->id]) }}" class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100">{{ $p->nomor }} · {{ $p->nama }}</a>
                @endforeach
        </div>
            @endif
    @endif

    <x-kartu rapat>
        <form method="GET" class="tj-filter">
            <x-field name="cari" label="Cari" :value="$filter['cari'] ?? null" placeholder="No kontrak atau nama" class="w-60" />
            <x-field name="status" label="Status" jenis="select" kosong="Semua" :value="$filter['status'] ?? null" :opsi="array_combine(\App\Http\Controllers\KontrakController::STATUS, \App\Http\Controllers\KontrakController::STATUS)" class="w-40" />
            <x-field name="tahun" label="Tahun kontrak" jenis="number" :value="$filter['tahun'] ?? null" class="w-32" />
            <x-tombol-filter />
        </form>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead><tr><th>NK</th><th>Mitra</th><th>Tgl kontrak</th><th class="angka">Pinjaman</th><th class="angka">Cicilan/bln</th><th>Penyaluran</th><th>Status</th><th class="aksi">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftarKontrak as $k)
                        <tr>
                            <td class="font-semibold"><a href="{{ route('kontrak.lihat', $k) }}" class="tautan">{{ $k->no_kontrak }}</a></td>
                            <td style="min-width: 160px"><a href="{{ route('kontrak.lihat', $k) }}" class="rp-utama hover:underline">{{ $k->nama_peminjam }}</a><p class="rp-sub">{{ $k->kabupaten }}</p></td>
                            <td class="whitespace-nowrap">{{ Fungsi::tanggal($k->tglkontrak) }}</td>
                            <td class="angka">{{ Fungsi::angka($k->pinjpokok) }}<p class="rp-sub">{{ $k->lama_pinjam }} bulan</p></td>
                            <td class="angka font-semibold">{{ Fungsi::angka($k->cicilanperbln) }}</td>
                            <td class="whitespace-nowrap">
                                @if ($k->penyaluran && ! $k->penyaluran->tanggal)
                                    <x-status nilai="Tidak tercatat" />
                                @elseif ($k->penyaluran)
                                    <x-status nilai="Diterima">Disalurkan {{ Fungsi::tanggal($k->penyaluran->tanggal) }}</x-status>
                                @elseif (in_array($k->no_kontrak, $disalurkan, true))
                                    <x-status nilai="Diterima">Disalurkan</x-status>
                                @else
                                    <x-status nilai="Belum">Belum disalurkan</x-status>
                                @endif
                            </td>
                            <td><x-status :nilai="$k->status" /></td>
                            <td class="aksi">
                                <div class="rp-aksi">
                                    <a href="{{ route('kontrak.lihat', $k) }}" class="tautan text-xs font-semibold">Lihat</a>
                                    <span class="rp-pemisah">|</span>
                                    <a href="{{ route('kartu-piutang', ['kontrak' => $k->no_kontrak]) }}" class="tautan text-xs">Kartu</a>
                                    @if ($ops)<span class="rp-pemisah">|</span><a href="{{ route('kontrak.edit', $k) }}" class="tautan text-xs">Ubah</a>@endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-500"><x-kosong ikon="cari">Belum ada kontrak.</x-kosong></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4">{{ $daftarKontrak->links() }}</div>
    </x-kartu>
    @endif
</x-layouts.app>
