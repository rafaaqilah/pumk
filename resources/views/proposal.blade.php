@php
    use App\Support\Fungsi;
    $ops = auth()->user()->punyaPeran('Staf Operasional');
    $PC = \App\Http\Controllers\ProposalController::class;
    $warnaKelompok = [
        'menunggu' => ['#FFF7E6', '#B45309', '#FDE7B0'],
        'diterima' => ['#E8F8EF', '#047857', '#BBE9CF'],
        'ditolak' => ['#FDECEE', '#BE123C', '#F8C9D0'],
    ];
    $ubah = $ubah ?? null;
@endphp
<x-layouts.app judul="Proposal">
    <div>
        @if (($halaman ?? 'daftar') === 'form')
            <div class="mb-6"><x-tombol :href="route('proposal')" varian="sekunder" ikon="kembali">Kembali ke daftar proposal</x-tombol></div>
            <x-wizard :action="$ubah ? route('proposal.ubah', $ubah) : route('proposal.simpan')" :judul="$ubah ? 'Ubah proposal '.$ubah->nomor : 'Entry proposal'"
                      :langkah="['Pengajuan', 'Identitas pemohon', 'Usaha & lokasi']" :batal="route('proposal')" :simpan="$ubah ? 'Simpan perubahan' : 'Simpan proposal'"
                      :kolom="[1 => ['tanggal', 'jenis', 'nilai_pengajuan'], 2 => ['nama', 'no_ktp', 'no_telp', 'alamat'], 3 => ['nama_usaha', 'sektor', 'provinsi', 'kabupaten', 'alamat_usaha']]">
                <div x-ref="l1" x-show="langkah === 1">
                    <div class="rp-grid rp-3">
                        <x-field name="tanggal" label="Tanggal terima" jenis="date" wajib :value="$ubah?->tanggal?->toDateString() ?? now()->toDateString()" :max="now()->toDateString()" />
                        <x-field name="jenis" label="Jenis" jenis="select" wajib :kosong="false" :value="$ubah?->jenis" :opsi="['Baru' => 'Baru', 'Lanjutan' => 'Lanjutan']" />
                        <x-field name="nilai_pengajuan" label="Jumlah pengajuan" jenis="uang" wajib :value="$ubah?->nilai_pengajuan" />
                    </div>
                </div>
                <div x-ref="l2" x-show="langkah === 2" x-cloak>
                    <div class="rp-grid rp-3">
                        <x-field name="nama" label="Nama pemohon" wajib :value="$ubah?->nama" />
                        <x-field name="no_ktp" label="No. KTP" inputmode="numeric" :value="$ubah?->no_ktp" />
                        <x-field name="no_telp" label="No. telepon / WhatsApp" :value="$ubah?->no_telp" />
                        <x-field name="alamat" label="Alamat rumah" class="rp-penuh" :value="$ubah?->alamat" />
                    </div>
                </div>
                <div x-ref="l3" x-show="langkah === 3" x-cloak>
                    <div class="rp-grid">
                        <x-field name="nama_usaha" label="Nama usaha" :value="$ubah?->nama_usaha" />
                        <x-field name="sektor" label="Sektor usaha" jenis="select" wajib :value="$ubah?->sektor" :opsi="array_combine(config('tjsl.sektor'), config('tjsl.sektor'))" />
                        <x-pilih-wilayah :provinsi="$ubah?->provinsi" :kabupaten="$ubah?->kabupaten" />
                        <x-field name="alamat_usaha" label="Alamat usaha" class="rp-penuh" :value="$ubah?->alamat_usaha" />
                    </div>
                </div>
            </x-wizard>
        @elseif (($halaman ?? 'daftar') === 'keputusan' && $ops)
            @php
                $survei = $putus->survei->first();
                $nilaiAwal = $putus->nilai_disetujui ?? $survei?->nilai_rekomendasi ?? $putus->nilai_pengajuan;
                $keputusanAwal = old('keputusan', in_array($putus->status, ['Diterima', 'Ditolak'], true) ? $putus->status : '');
            @endphp
            <div class="mb-6"><x-tombol :href="route('proposal')" varian="sekunder" ikon="kembali">Kembali ke daftar proposal</x-tombol></div>
            <div class="grid gap-6 xl:grid-cols-3">
                <x-kartu judul="Data proposal" keterangan="{{ $putus->nomor }} · diterima {{ Fungsi::tanggal($putus->tanggal) }}">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Pemohon</dt><dd class="text-right font-semibold text-navy-800">{{ $putus->nama }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Usaha</dt><dd class="text-right">{{ $putus->nama_usaha ?? '–' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Wilayah</dt><dd class="text-right">{{ $putus->kabupaten }}, {{ $putus->provinsi }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Sektor · jenis</dt><dd class="text-right">{{ $putus->sektor }} · {{ $putus->jenis }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-slate-100 pt-2"><dt class="text-slate-500">Jumlah pengajuan</dt><dd class="text-right font-semibold tabular-nums text-navy-800">{{ Fungsi::rupiah($putus->nilai_pengajuan) }}</dd></div>
                    </dl>
                </x-kartu>
                <x-kartu judul="Hasil survei terakhir" keterangan="Bahan pertimbangan, keputusan akhir oleh Manager">
                    @if ($survei)
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Tanggal · petugas</dt><dd class="text-right">{{ Fungsi::tanggal($survei->tanggal) }} · {{ $survei->nama_petugas }}</dd></div>
                            <div class="flex justify-between gap-4 border-t border-slate-100 pt-2"><dt class="text-slate-500">Usulan pinjaman</dt><dd class="text-right font-semibold tabular-nums text-navy-800">{{ $survei->nilai_rekomendasi ? Fungsi::rupiah($survei->nilai_rekomendasi) : '–' }}</dd></div>
                        </dl>
                        @if ($survei->catatan)<p class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ $survei->catatan }}</p>@endif
                    @endif
                </x-kartu>
                <x-kartu judul="Catat keputusan" keterangan="Keputusan akhir dari Manager, dicatat oleh Staf Operasional">
                    <form method="POST" action="{{ route('proposal.keputusan.simpan', $putus) }}" class="space-y-4" x-data="{ kirim: false, keputusan: {{ Js::from($keputusanAwal) }} }" x-on:submit="kirim = true"
                          data-judul="Simpan keputusan?" data-konfirmasi="Pastikan keputusan ini sesuai keputusan Manager.">
                        @csrf
                        <div>
                            <span class="mb-1.5 block text-sm font-medium text-slate-700">Keputusan <span class="text-inti-600">*</span></span>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold transition"
                                       :style="keputusan === 'Diterima' ? 'background:#E8F8EF;color:#047857;box-shadow:inset 0 0 0 2px #047857' : 'background:#F8FAFC;color:#334155;box-shadow:inset 0 0 0 1px #CBD5E1'">
                                    <input type="radio" name="keputusan" value="Diterima" x-model="keputusan" required class="sr-only"> Diterima
                                </label>
                                <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold transition"
                                       :style="keputusan === 'Ditolak' ? 'background:#FDECEE;color:#BE123C;box-shadow:inset 0 0 0 2px #BE123C' : 'background:#F8FAFC;color:#334155;box-shadow:inset 0 0 0 1px #CBD5E1'">
                                    <input type="radio" name="keputusan" value="Ditolak" x-model="keputusan" class="sr-only"> Ditolak
                                </label>
                            </div>
                            @error('keputusan')<p class="pesan-galat" data-galat-server>{{ $message }}</p>@enderror
                        </div>
                        <x-field name="tanggal_keputusan" label="Tanggal keputusan" jenis="date" wajib :value="$putus->tanggal_keputusan?->toDateString() ?? now()->toDateString()"
                                 :max="now()->toDateString()" :min="$survei?->tanggal?->toDateString()" hint="Tidak boleh sebelum tanggal survei" />
                        <div x-show="keputusan === 'Diterima'" x-cloak>
                            <x-field name="nilai_disetujui" label="Nilai yang disetujui" jenis="uang" :value="$nilaiAwal" x-bind:required="keputusan === 'Diterima'"
                                     hint="Maksimal {{ Fungsi::rupiah((string) config('tjsl.maks_pinjaman')) }}. Terisi dari usulan pinjaman survei / jumlah pengajuan, ubah sesuai keputusan." />
                        </div>
                        <x-field name="catatan_kelayakan" label="Catatan / alasan" jenis="textarea" :value="$putus->catatan_kelayakan" x-bind:required="keputusan === 'Ditolak'"
                                 hint="Wajib diisi bila ditolak" />
                        <div class="flex justify-end gap-3 pt-2">
                            <x-tombol :href="route('proposal')" varian="sekunder">Batal</x-tombol>
                            <x-tombol type="submit" ikon="centang" x-bind:disabled="kirim || ! keputusan">Simpan keputusan</x-tombol>
                        </div>
                    </form>
                </x-kartu>
            </div>
        @else
        @php
            $kelompokAktif = $filter['kelompok'] ?? null;
            $saring = fn (array $q) => route('proposal', array_filter(array_merge(['tahun' => $filter['tahun'] ?? null, 'cari' => $filter['cari'] ?? null, 'lokasi' => $filter['lokasi'] ?? null], $q)));
            $kartu = [
                [null, 'Semua proposal', $jumlahSemua, 'Seluruh calon Mitra Binaan', ['#FFFFFF', '#1B2A6B', '#E2E8F0'], []],
                ['menunggu', 'Menunggu Survei', $jumlahKelompok['menunggu'], 'Belum diputuskan', $warnaKelompok['menunggu'], ['kelompok' => 'menunggu']],
                ['diterima', 'Diterima', $jumlahKelompok['diterima'], 'Disetujui untuk dibuatkan kontrak', $warnaKelompok['diterima'], ['kelompok' => 'diterima']],
                ['ditolak', 'Ditolak', $jumlahKelompok['ditolak'], 'Tidak disetujui', $warnaKelompok['ditolak'], ['kelompok' => 'ditolak']],
            ];
        @endphp
        @if ($ops)<x-tombol :href="route('proposal.tambah')" ikon="tambah" class="mb-6">Entry proposal</x-tombol>@endif

        <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($kartu as [$kunci, $label, $jumlah, $ket, [$latar, $teks, $garis], $q])
                @php $dipilih = $kunci === $kelompokAktif; @endphp
                <a href="{{ $saring($q) }}" class="rp-kartu-ringkas" style="background: {{ $latar }}; box-shadow: inset 0 0 0 {{ $dipilih ? '2px '.$teks : '1px '.$garis }}">
                    <p class="rp-kr-label" style="color: {{ $teks }}">{{ $label }}</p>
                    <p class="rp-kr-nilai" style="color: {{ $teks }}">{{ $jumlah }}</p>
                    <p class="rp-kr-ket">{{ $ket }}</p>
                </a>
            @endforeach
        </div>

        <style>
            .pp-filter { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
            .pp-filter input[type=search], .pp-filter select { height: 40px; border: 1px solid #CBD5E1; border-radius: 8px; background-color: #fff; font-size: 13px; color: #1E293B; padding-left: 12px; }
            .pp-filter input[type=search] { flex: 1 1 260px; min-width: 0; padding-right: 12px; }
            .pp-filter select { flex: 0 0 auto; min-width: 150px; padding-right: 32px; }
            .pp-filter input[type=search]:focus, .pp-filter select:focus { outline: none; border-color: #1B2A6B; box-shadow: 0 0 0 1px #1B2A6B; }
            .pp-cari, .pp-reset { display: inline-flex; align-items: center; height: 40px; padding: 0 18px; border-radius: 8px; font-size: 13px; font-weight: 600; color: #1B2A6B; }
            .pp-cari { border: 1px solid #1B2A6B; background: #fff; cursor: pointer; }
            .pp-cari:hover { background: #F1F4FB; }
            .pp-reset { padding: 0 6px; text-decoration: underline; }
            .pp-bungkus { overflow-x: auto; border: 1px solid #DCE3EE; border-radius: 10px; background: #fff; }
            .pp-tabel { width: 100%; min-width: 720px; border-collapse: collapse; font-size: 13px; color: #334155; }
            .pp-tabel th { padding: 11px 14px; text-align: left; font-size: 12px; font-weight: 600; color: #1B2A6B; background: #F3F5FA; white-space: nowrap; }
            .pp-tabel td { padding: 11px 14px; border-top: 1px solid #EDF1F6; vertical-align: middle; }
            .pp-tabel tbody tr:hover { background: #F8FAFD; }
            .pp-tabel .pp-kanan { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
            .pp-tabel td.pp-kanan, .pp-nama { font-weight: 600; color: #0F172A; }
            .pp-nomor { color: #1B2A6B; text-decoration: underline; text-underline-offset: 2px; white-space: nowrap; }
            .pp-usaha { margin-top: 2px; font-size: 11.5px; color: #64748B; }
        </style>

        <form method="GET" action="{{ route('proposal') }}" class="pp-filter">
            <input type="search" name="cari" value="{{ $filter['cari'] ?? '' }}" placeholder="Cari nomor atau nama" aria-label="Cari nomor atau nama">
            <select name="kelompok" aria-label="Status">
                <option value="">Semua status</option>
                @foreach (['menunggu' => 'Menunggu Survei', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'] as $nilai => $teksOpsi)
                    <option value="{{ $nilai }}" @selected($kelompokAktif === $nilai)>{{ $teksOpsi }}</option>
                @endforeach
            </select>
            <select name="tahun" aria-label="Tahun proposal">
                <option value="">Semua tahun</option>
                @foreach ($daftarTahun as $th)
                    <option value="{{ $th }}" @selected((int) ($filter['tahun'] ?? 0) === $th)>{{ $th }}</option>
                @endforeach
            </select>
            @if ($filter['lokasi'] ?? null)<input type="hidden" name="lokasi" value="{{ $filter['lokasi'] }}">@endif
            <button type="submit" class="pp-cari">Cari</button>
            @if (array_filter($filter))<a href="{{ route('proposal') }}" class="pp-reset">Reset</a>@endif
        </form>
        @if ($filter['lokasi'] ?? null)
            <p class="mb-3 text-sm text-slate-600">Lokasi: <span class="font-semibold text-slate-800">{{ $filter['lokasi'] }}</span></p>
        @endif

        {{-- ================= DATA PROPOSAL (proposal aplikasi + mitra lama PKBL) ================= --}}
        <div class="pp-bungkus">
            <table class="pp-tabel">
                <thead><tr><th>Kontrak</th><th>Pemohon</th><th>Wilayah</th><th>Tanggal</th><th class="pp-kanan">Disetujui (Rp)</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($daftarProposal as $p)
                        @php
                            // Mitra lama PKBL: selalu sudah berkontrak. Proposal aplikasi: nomor proposal dipakai sampai kontraknya ada.
                            [$tautan, $nomor, $nama, $usaha, $tanggal, $disetujui, $status] = $p instanceof \App\Models\Mitra
                                ? [route('mitra.lihat', $p), $p->no_kontrak, $p->nama_peminjam, trim((string) $p->namaPerusahaan, ' -0') !== '' ? $p->namaPerusahaan : '', $p->tanggal_proposal, $p->pinjpokok, 'Diterima']
                                : [route('proposal.lihat', $p), $p->kontrak?->no_kontrak ?? $p->nomor, $p->nama, $p->nama_usaha, $p->tanggal, $p->nilai_disetujui, $PC::label($p->status)];
                        @endphp
                        <tr>
                            <td><a href="{{ $tautan }}" class="pp-nomor">{{ $nomor }}</a></td>
                            <td><p class="pp-nama">{{ $nama }}</p>@if ($usaha)<p class="pp-usaha">{{ $usaha }}</p>@endif</td>
                            <td>{{ $p->kabupaten }}</td>
                            <td class="whitespace-nowrap">{{ $tanggal ? Fungsi::tanggal($tanggal) : '–' }}</td>
                            <td class="pp-kanan">{{ $disetujui ? Fungsi::angka($disetujui) : '–' }}</td>
                            <td class="whitespace-nowrap">{{ $status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ array_filter($filter) ? 'Tidak ada proposal yang cocok.' : 'Belum ada proposal.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($jumlahLama)<p class="mt-2 text-xs text-slate-500">Tanda "–" pada tanggal berarti tanggal proposalnya tidak tercatat dengan benar di PKBL.</p>@endif
        <div class="mt-4">{{ $daftarProposal->links() }}</div>

        {{-- ================= REKAP PER LOKASI (tabel proposal PKBL + data aplikasi) ================= --}}
        @if ($rekapLokasi)
            <x-kartu rapat class="mt-6">
                <div class="border-b border-slate-100 px-6 py-4">
                    <p class="text-sm font-semibold text-slate-800">Rekap proposal per lokasi</p>
                    <p class="mt-1 text-sm text-slate-600">Gabungan data lama PKBL dan data yang dimasukkan di aplikasi, semua tahun. Klik lokasi untuk melihat daftar proposalnya. Rekap lama PKBL hanya berupa jumlah. Mitra lama di daftar atas tidak ikut dihitung di sini, supaya tidak dobel.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead><tr><th>Lokasi</th><th class="angka">Proposal baru</th><th class="angka">Proposal lanjutan</th><th class="angka">Total proposal</th><th class="angka">Dari rekap lama</th><th class="angka">Survei</th><th class="angka">Monitoring</th><th class="angka">Penagihan</th></tr></thead>
                        <tbody>
                            @foreach ($rekapLokasi as $r)
                                <tr>
                                    <td><a href="{{ route('proposal', ['lokasi' => $r['lokasi']]) }}" class="tautan">{{ $r['lokasi'] }}</a></td>
                                    <td class="angka">{{ $r['baru'] }}</td>
                                    <td class="angka">{{ $r['lanjutan'] }}</td>
                                    <td class="angka font-semibold">{{ $r['baru'] + $r['lanjutan'] }}</td>
                                    <td class="angka">{{ $r['lama'] }}</td>
                                    <td class="angka">{{ $r['survei'] }}</td>
                                    <td class="angka">{{ $r['monitoring'] }}</td>
                                    <td class="angka">{{ $r['penagihan'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-kartu>
        @endif
        @endif
    </div>
</x-layouts.app>
