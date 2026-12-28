@php
    use App\Support\Fungsi;
    $ops = auth()->user()->punyaPeran('Staf Operasional');
    $lokasi = trim(($m->kabupaten ?? '').', '.($m->provinsi ?? ''), ', ');
    $identitas = [
        ['ID Mitra (No. Kontrak)', $m->no_kontrak],
        ['Nama pemilik', $m->nama_peminjam],
        ['Nama perusahaan / usaha', $m->namaPerusahaan ?: '–'],
        ['No. KTP', $m->ktp ?: '–'],
        ['No. telepon', $m->hp ?: '–'],
        ['Sektor usaha', $m->sektor ?: '–'],
        ['Status binaan', $m->proposal?->jenis ?: ($pkbl['jenis'] ?: '–')],
        ['Mulai usaha', $m->mulai_usaha ? Fungsi::tanggal($m->mulai_usaha) : '–'],
        ['Lokasi', $lokasi ?: '–'],
        ['Alamat rumah', $m->alamat_rumah ?: '–'],
        ['Alamat usaha', $m->alamat_usaha ?: '–'],
    ];
    $ket = $posisi['dari_pkbl'] ? ' (PKBL, Juni 2024)' : '';
    $pinjaman = [
        ['Tanggal kontrak', Fungsi::tanggal($m->tglkontrak)],
        ['Tanggal realisasi', $realisasi ? Fungsi::tanggal($realisasi) : ($m->penyaluran ? 'Tidak tercatat' : 'Belum disalurkan')],
        ['Mulai cicil', Fungsi::tanggal($m->startcicil)],
        ['Tanggal jatuh tempo', Fungsi::tanggal($jatuhTempo)],
        ['Pinjaman pokok', Fungsi::rupiah($m->pinjpokok)],
        ['Jasa', Fungsi::rupiah($m->pinjjasa)],
        ['Besaran cicilan per bulan', Fungsi::rupiah($m->cicilanperbln)],
        ['Lama pinjaman', $m->lama_pinjam.' bulan'],
        ['Status kontrak', $m->status],
        ['Kolektibilitas', $posisi['kolektibilitas'].$ket],
        ['Sisa piutang', Fungsi::rupiah($posisi['saldo_jumlah']).$ket],
        ['Tunggakan', $posisi['tunggakan'] > 0 ? Fungsi::rupiah($posisi['tunggakan']).' ('.$posisi['telat'].' hari'.($posisi['dari_pkbl'] ? ', dihitung s.d. 30 Jun 2024' : '').')' : 'Tidak ada'],
        ['Tanggal mutasi bermasalah', $bermasalah ? Fungsi::tanggal($bermasalah) : (in_array($posisi['kolektibilitas'], ['Lancar', 'Lunas', 'Belum Disalurkan'], true) ? 'Tidak bermasalah' : 'Tidak tercatat')],
        ['Akun Portal Mitra', $m->pengguna ? ($m->pengguna->aktif ? 'Aktif' : 'Nonaktif') : 'Belum ada akun'],
    ];
@endphp
<x-layouts.app :judul="'Mitra Binaan '.$m->no_kontrak" :subjudul="$m->nama_peminjam.' · '.($m->namaPerusahaan ?: 'Mitra Binaan')">
    <style>
        @media print {
            @page { size: A4; margin: 14mm 14mm 16mm; }
            .ml-cetak-kartu { box-shadow: none !important; border: 0 !important; }
            .ml-kolom { break-inside: avoid; }
        }
    </style>

    <div class="mb-6 flex flex-wrap items-center gap-3 print:hidden">
        <x-tombol :href="route('mitra')" varian="sekunder" ikon="kembali">Kembali ke daftar Mitra Binaan</x-tombol>
        <x-tombol type="button" ikon="cetak" onclick="window.print()">Cetak data mitra</x-tombol>
        @if ($ops)<x-tombol :href="route('mitra.edit', $m)" varian="sekunder">Ubah data mitra</x-tombol>@endif
        <x-tombol :href="route('kontrak.lihat', $m)" varian="sekunder">Detail kontrak</x-tombol>
        <x-tombol :href="route('kartu-piutang', ['kontrak' => $m->no_kontrak])" varian="sekunder">Kartu piutang</x-tombol>
    </div>

    <div class="ml-cetak-kartu overflow-hidden rounded-3xl bg-white shadow-sm" style="box-shadow: inset 0 0 0 1px #E2E8F0">
        <x-laporan.kop judul="Data Mitra Binaan" :periode="'Dicetak '.Fungsi::tanggal(now()).' · '.$m->no_kontrak" />

        <div class="grid gap-6 p-6 lg:grid-cols-2">
            <section class="ml-kolom">
                <p class="mb-3 border-b-2 border-navy-800 pb-1 text-sm font-bold uppercase tracking-wide text-navy-800">Identitas Mitra Binaan</p>
                <dl class="text-sm">
                    @foreach ($identitas as [$label, $isi])
                        <div class="flex gap-3 border-b border-slate-100 py-2">
                            <dt class="w-44 shrink-0 text-slate-500">{{ $label }}</dt>
                            <dd class="font-medium text-slate-800">{{ $isi }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            <section class="ml-kolom">
                <p class="mb-3 border-b-2 border-navy-800 pb-1 text-sm font-bold uppercase tracking-wide text-navy-800">Pinjaman</p>
                <dl class="text-sm">
                    @foreach ($pinjaman as [$label, $isi])
                        <div class="flex gap-3 border-b border-slate-100 py-2">
                            <dt class="w-48 shrink-0 text-slate-500">{{ $label }}</dt>
                            <dd class="font-medium tabular-nums text-slate-800">{{ $isi }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>

        @if ($pkbl['isi'])
            <section class="ml-kolom px-6 pb-6">
                <p class="mb-3 border-b-2 border-navy-800 pb-1 text-sm font-bold uppercase tracking-wide text-navy-800">Profil Usaha dan Pembinaan</p>
                <dl class="grid text-sm lg:grid-cols-2" style="column-gap: 1.5rem">
                    @foreach ($pkbl['isi'] as [$label, $isi])
                        <div class="flex gap-3 border-b border-slate-100 py-2">
                            <dt class="w-44 shrink-0 text-slate-500">{{ $label }}</dt>
                            <dd class="font-medium text-slate-800">{{ $isi }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($pkbl['triwulan']->isNotEmpty())
            <section class="ml-kolom px-6 pb-6">
                <p class="mb-3 border-b-2 border-navy-800 pb-1 text-sm font-bold uppercase tracking-wide text-navy-800">Laporan Triwulan</p>
                <table class="tabel">
                    <thead><tr><th>Tanggal</th><th class="angka">Omzet</th><th class="angka">Laba kotor</th><th class="angka">Laba bersih</th><th>Masalah</th><th>Solusi</th><th>Dukungan</th></tr></thead>
                    <tbody>
                        @foreach ($pkbl['triwulan'] as $t)
                            <tr>
                                <td>{{ Fungsi::tanggal($t->tgl) }}</td>
                                <td class="angka">{{ Fungsi::angka((int) $t->omset * 100) }}</td>
                                <td class="angka">{{ Fungsi::angka((int) $t->labakotor * 100) }}</td>
                                <td class="angka">{{ Fungsi::angka((int) $t->lababersih * 100) }}</td>
                                <td>{{ $t->masalah ?: '–' }}</td><td>{{ $t->solusi ?: '–' }}</td><td>{{ $t->support ?: '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        <section class="ml-kolom px-6 pb-6">
            <p class="mb-3 border-b-2 border-navy-800 pb-1 text-sm font-bold uppercase tracking-wide text-navy-800">Jaminan</p>
            <table class="tabel">
                <thead><tr><th>Jenis</th><th>Keterangan</th><th>Tempat simpan</th><th>Alamat jaminan</th><th>Tanggal masuk</th><th>Tanggal pengambilan</th></tr></thead>
                <tbody>
                    @forelse ($m->daftarJaminan as $j)
                        <tr>
                            <td>{{ $j->jenis }}</td>
                            <td>{{ collect([$j->nomor_dokumen ? 'No. '.$j->nomor_dokumen : null, $j->atas_nama ? 'a.n. '.$j->atas_nama : null, $j->keterangan])->filter()->join(' · ') ?: '–' }}</td>
                            <td>{{ $j->tempat_simpan ?: '–' }}</td>
                            <td>{{ $j->alamat_jaminan ?: '–' }}</td>
                            <td>{{ Fungsi::tanggal($j->tanggal_terima) }}</td>
                            <td>{{ $j->tanggal_kembali ? Fungsi::tanggal($j->tanggal_kembali) : ($j->status === 'Disimpan' ? 'Masih disimpan' : 'Tidak tercatat') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-slate-500">Belum ada jaminan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <p class="px-6 pb-6 text-xs text-slate-400">Dicetak dari SI TJSL oleh {{ auth()->user()->nama }} · {{ now()->format('d/m/Y H:i') }}</p>
    </div>
</x-layouts.app>
