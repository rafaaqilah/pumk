<?php

namespace Tests\Feature;

use App\Models\Angsuran;
use App\Models\Jaminan;
use App\Models\Jurnal;
use App\Models\Konfirmasi;
use App\Models\Mitra;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Fungsi;
use App\Support\LaporanSistem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pengujian alur utama SI TJSL memakai data contoh ILUSTRASI dari DatabaseSeeder.
 */
class AlurTjslTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('tjsl.bukti.disk'));
        $this->seed();
        User::query()->update(['harus_ganti_password' => false]);
    }

    private function pengguna(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    private function jumlahJurnalAngsuran(string $noKontrak): int
    {
        return Jurnal::query()->where('nokontrak', $noKontrak)->where('jenis', 'Angsuran')->count();
    }

    public function test_login_dengan_username_dan_wajib_ganti_sandi_sementara(): void
    {
        $this->pengguna('ops01')->update(['harus_ganti_password' => true]);

        $this->post('/masuk', ['username' => 'ops01', 'password' => 'Ilustrasi#2026'])->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/ganti-sandi');
        $this->put('/ganti-sandi', ['password_lama' => 'Ilustrasi#2026', 'password' => 'SandiBaru2026', 'password_confirmation' => 'SandiBaru2026'])
            ->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertOk()->assertSee('Dashboard Unit TJSL');
    }

    public function test_login_dikunci_setelah_lima_kali_salah(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['username' => 'ops01', 'password' => 'salah']);
        }
        $this->post('/masuk', ['username' => 'ops01', 'password' => 'Ilustrasi#2026'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_akses_menu_sesuai_peran(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        foreach (['/dashboard', '/mitra-binaan', '/proposal', '/survei', '/kontrak', '/jaminan', '/cicilan', '/verifikasi', '/kolektibilitas', '/kritik-saran', '/kartu-piutang'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/jurnal', '/penyaluran', '/buku-besar', '/neraca-saldo', '/akun', '/akun-mitra', '/tagihan', '/laporan/posisi-keuangan', '/laporan/calk'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/pengguna')->assertForbidden();
        $this->get('/jurnal')->assertSee('Input jurnal');
        $this->actingAs($this->pengguna('manager01'))->post('/jurnal', [])->assertForbidden();
        $this->actingAs($this->pengguna('ops01'));

        $this->actingAs($this->pengguna('akt01'));
        foreach (['/jurnal', '/penyaluran', '/buku-besar', '/neraca-saldo', '/akun', '/cicilan', '/kartu-piutang?kontrak=6004'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/verifikasi')->assertOk();
        // Tim akuntansi yang lama sekarang juga bisa entry master data dan verifikasi
        foreach (['/proposal/tambah', '/survei/tambah', '/kontrak/tambah', '/jaminan/tambah', '/cicilan/tambah', '/penyaluran/tambah', '/jurnal/tambah', '/akun/tambah'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/verifikasi/'.Konfirmasi::query()->where('status', 'Menunggu')->value('id').'/terima', ['kode_rekening' => '101010204'])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($this->pengguna('6002'));
        foreach (['/mitra/beranda', '/mitra/konfirmasi', '/mitra/kartu-piutang', '/mitra/kritik-saran'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/dashboard')->assertForbidden();
    }

    public function test_peran_staf_lama_digabung_menjadi_unit_tjsl(): void
    {
        $sebelum = [];
        foreach (['ops01' => 'Staf Operasional', 'akt01' => 'Staf Akuntansi'] as $u => $lama) {
            User::query()->where('username', $u)->toBase()->update(['peran' => $lama]);
            $sebelum[$u] = (array) User::query()->where('username', $u)->toBase()->first();
        }
        $lain = User::query()->whereNotIn('username', ['ops01', 'akt01'])->pluck('peran', 'username')->all();

        (require database_path('migrations/2026_12_29_000001_gabungkan_peran_unit_tjsl.php'))->up();

        foreach ($sebelum as $u => $baris) {
            $this->assertSame(['peran' => 'Unit TJSL'] + $baris, ['peran' => 'Unit TJSL'] + (array) User::query()->where('username', $u)->toBase()->first(), 'Hanya kolom peran yang berubah');
            $this->assertSame(User::UNIT, $this->pengguna($u)->peran);
        }
        $this->assertSame($lain, User::query()->whereNotIn('username', ['ops01', 'akt01'])->pluck('peran', 'username')->all());

        $this->post('/masuk', ['username' => 'akt01', 'password' => 'Ilustrasi#2026'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->pengguna('akt01'));
        $this->post('/keluar');
        $this->actingAs($this->pengguna('admin01'))->get('/pengguna/tambah')->assertSee('Unit TJSL')->assertDontSee('Staf Operasional')->assertDontSee('Staf Akuntansi');
        $this->post('/pengguna', ['nama' => 'Lama', 'username' => 'lama1', 'peran' => 'Staf Akuntansi'])->assertSessionHasErrors('peran');
    }

    public function test_menu_dikelompokkan_master_data_transaksi_kritik_laporan(): void
    {
        $this->actingAs($this->pengguna('ops01'))->get('/dashboard')
            ->assertSeeInOrder(['Master Data', 'Proposal', 'Survei', 'Kontrak', 'Jaminan', 'Mitra Binaan', 'Daftar Akun (COA)',
                'Transaksi', 'Penyaluran Dana', 'Entry Cicilan', 'Verifikasi Konfirmasi', 'Kolektibilitas', 'Tunggakan &amp; Surat Tagih',
                'Laporan', 'Jurnal Umum', 'Buku Besar', 'Neraca Saldo', 'Posisi Keuangan', 'Aktivitas', 'Arus Kas', 'Kinerja', 'CALK', 'Laporan Kolektibilitas', 'Kartu Piutang', 'Rekap Penerimaan',
                'Akun Mitra Binaan', 'Kritik &amp; Saran'], false)
            ->assertDontSee('Penyisihan Piutang');
        $this->get('/penyisihan')->assertNotFound();
    }

    public function test_entry_mitra_penyaluran_dan_cicilan_langsung_masuk_kartu_piutang(): void
    {
        $this->actingAs($this->pengguna('ops01'))->post('/mitra-binaan', [
            'no_kontrak' => '7001', 'nama_mitra' => 'Mitra Uji', 'provinsi' => 'Jawa Tengah', 'kabupaten' => 'Kab. Tegal',
            'sektor' => 'Jasa', 'tanggal_kontrak' => now()->subMonths(2)->toDateString(), 'mulai_cicil' => now()->toDateString(),
            'lama_bulan' => 12, 'pinjaman' => '12.000.000', 'persen_jasa' => '6',
        ])->assertSessionHasNoErrors();

        $kontrak = Mitra::nomorAtauGagal('7001');
        $jasa = Fungsi::hitungJasa(Fungsi::sen('12.000.000'), 6, 12);
        $this->assertSame($jasa, Fungsi::sen($kontrak->pinjjasa));
        $angsuran = Fungsi::sen($kontrak->cicilanperbln);
        $this->assertSame(Fungsi::sen('1.000.000') + intdiv(intdiv($jasa, 12), 100) * 100, $angsuran);

        $this->actingAs($this->pengguna('ops01'))->post('/penyaluran', ['no_kontrak' => '7001', 'tanggal' => now()->subMonths(2)->toDateString(),
            'rekening_sumber' => '101010204', 'bank_tujuan' => 'BRI', 'no_rekening_tujuan' => '0123', 'atas_nama' => 'Mitra Uji'])
            ->assertSessionHasNoErrors();
        $this->post('/penyaluran', ['no_kontrak' => '7001', 'tanggal' => now()->toDateString(), 'rekening_sumber' => '101010204', 'bank_tujuan' => 'BRI'])
            ->assertSessionHasErrors('no_kontrak');
        $this->assertNotNull(Mitra::nomor('7001')->penyaluran->id_transaksi, 'Penyaluran otomatis dijurnal');
        $this->assertSame(1, Jurnal::query()->where('nokontrak', '7001')->where('jenis', 'Penyaluran')->count(), 'Penyaluran tidak boleh dobel');

        $token = (string) Str::uuid();
        $data = ['no_kontrak' => '7001', 'tanggal' => now()->toDateString(), 'jumlah' => Fungsi::angka($angsuran), 'kode_rekening' => '101010204', 'token' => $token];
        $this->actingAs($this->pengguna('ops01'))->post('/cicilan', $data)->assertSessionHasNoErrors();
        $this->post('/cicilan', $data);
        $this->assertSame(1, $this->jumlahJurnalAngsuran('7001'), 'Tombol simpan ditekan dua kali tetap satu jurnal');

        $posisi = Fungsi::posisi($kontrak, now()->toDateString());
        $this->assertSame(Fungsi::sen('1000000'), $posisi['angsuran_pokok']);
        $this->assertSame($angsuran - Fungsi::sen('1.000.000'), $posisi['angsuran_jasa']);
        $this->assertSame(Fungsi::sen('11000000'), $posisi['saldo_pokok']);

        $this->get('/kartu-piutang?kontrak=7001')->assertOk()->assertSee('11.000.000');
        $this->get('/dashboard')->assertSee(Fungsi::angka($angsuran));
    }

    /** Cicilan lewat Kas, BRI, dan Mandiri masuk ke akun yang dipilih; akun lain ditolak server. */
    public function test_kode_rekening_cicilan_kas_bri_mandiri(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $data = ['no_kontrak' => '6003', 'tanggal' => now()->toDateString(), 'jumlah' => '10.000'];
        foreach (['101010101', '101010204', '101010201'] as $rekening) {
            $sebelum = Fungsi::saldoSemuaAkun(now()->toDateString())[$rekening] ?? 0;
            $this->post('/cicilan', $data + ['kode_rekening' => $rekening, 'token' => (string) Str::uuid()])->assertSessionHasNoErrors();
            $this->assertSame($sebelum + Fungsi::sen('10.000'), Fungsi::saldoSemuaAkun(now()->toDateString())[$rekening]);
            $this->assertSame($rekening, (string) Angsuran::query()->latest('id')->value('korek'));
        }
        foreach (['101010202', '403010100', ''] as $salah) {
            $this->post('/cicilan', $data + ['kode_rekening' => $salah, 'token' => (string) Str::uuid()])->assertSessionHasErrors('kode_rekening');
        }

        // Diubah dari Mandiri ke Kas: akun jurnal dan korek ikut berubah, nomor bukti dan referensi tetap
        $jurnal = Jurnal::query()->where('nokontrak', '6003')->where('jenis', 'Angsuran')->latest('id_opex')->firstOrFail();
        $this->actingAs($this->pengguna('akt01'))->put("/cicilan/{$jurnal->id_opex}", $data + ['kode_rekening' => '101010101'])->assertSessionHasNoErrors();
        $baru = Jurnal::query()->with('detail')->findOrFail($jurnal->id_opex);
        $this->assertSame('101010101', Fungsi::rekeningJurnal($baru));
        $this->assertSame('101010101', (string) Angsuran::query()->where('nobukti', $jurnal->nobukti)->value('korek'));
        $this->assertSame([$jurnal->nobukti, $jurnal->referensi, 'akt01'], [$baru->nobukti, $baru->referensi, $baru->updated]);
        $this->assertSame(Fungsi::sen((string) $baru->detail->sum('pemasukan')), Fungsi::sen((string) $baru->detail->sum('pengeluaran')));

        $this->get('/cicilan')->assertOk()->assertSee('Kode Rekening')->assertSee('WIB')->assertSee('akt01')->assertDontSee('mutasi bank');
        $this->get('/cicilan/tambah')->assertOk()->assertSee('101010204 BRI')->assertDontSee('name="referensi"', false);
    }

    public function test_form_konfirmasi_hanya_kontrak_jumlah_tanggal_bukti(): void
    {
        $kontrak = Mitra::nomorAtauGagal('6001');
        $belum = collect(Fungsi::kartuPiutang($kontrak, now()->toDateString())['jadwal'])->filter(fn ($a) => $a['status'] !== 'Lunas')->values();
        $menunggu = Konfirmasi::query()->where('id_user', $this->pengguna('6001')->id)->where('status', 'Menunggu')->pluck('angsuran_ke')->map(fn ($k) => (int) $k)->all();
        $harap = $belum->reject(fn ($a) => in_array($a['ke'], $menunggu, true))->values();
        $isi = fn () => ['tanggal_bayar' => now()->toDateString(), 'jumlah' => '1000', 'token' => (string) Str::uuid(), 'bukti' => UploadedFile::fake()->image('a.jpg')];
        $this->actingAs($this->pengguna('6001'));

        $this->get('/mitra/konfirmasi')->assertOk()->assertSeeInOrder(['Nomor Kontrak', '6001', 'Jumlah Pembayaran', 'Tanggal Transfer', 'Bukti Transfer', 'Kirim Konfirmasi', 'Riwayat Konfirmasi'])
            ->assertDontSee('name="cicilan_bulan"', false)->assertDontSee('name="nama_pengirim"', false)->assertDontSee('name="catatan"', false);

        // Bulan cicilan diisi sistem: cicilan paling awal yang belum lunas dan belum dikonfirmasi
        foreach ([0, 1] as $n) {
            $this->post('/mitra/konfirmasi', $isi())->assertSessionHasNoErrors();
            $this->assertSame($harap[$n]['ke'], (int) Konfirmasi::query()->latest('id')->value('angsuran_ke'));
        }
        // Nomor kontrak selalu dari akun yang login, tidak bisa diganti lewat isian
        $this->post('/mitra/konfirmasi', ['no_kontrak' => '6002'] + $isi())->assertSessionHasNoErrors();
        $this->assertSame('6001', Konfirmasi::query()->latest('id')->firstOrFail()->pengguna->no_kontrak);
        foreach (['jumlah', 'tanggal_bayar', 'bukti'] as $wajib) {
            $this->post('/mitra/konfirmasi', [$wajib => null] + $isi())->assertSessionHasErrors($wajib);
        }

        $this->actingAs($this->pengguna('ops01'))->get('/verifikasi')->assertOk()->assertDontSee('<th>Cicilan Bulan</th>', false);
    }

    public function test_jurnal_umum_sesuai_contoh_dan_nomor_bukti_otomatis(): void
    {
        $this->actingAs($this->pengguna('akt01'));
        $nomor = $this->getJson('/jurnal/nomor?jenis=Beban&tanggal='.now()->toDateString())->assertOk()->json('nomor');
        $this->post('/jurnal', ['tanggal' => now()->toDateString(), 'jenis' => 'Beban', 'nobukti' => 'DIKETIK', 'keterangan' => 'Biaya uji', 'token' => (string) Str::uuid(),
            'baris' => [['kode_akun' => '407010000', 'debet' => '10.000'], ['kode_akun' => '101010101', 'kredit' => '10.000']]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jurnal', ['nobukti' => $nomor, 'updated' => 'akt01']);
        $this->assertDatabaseMissing('jurnal', ['nobukti' => 'DIKETIK']);

        $this->get('/jurnal?dari='.now()->toDateString().'&sampai='.now()->toDateString())->assertOk()
            ->assertSeeInOrder(['No/idOpex', 'Korek/Deskripsi', 'Tanggal', 'Pemasukan', 'Pengeluaran', 'Saldo', 'Keterangan', 'No Bukti', 'Diperbarui oleh', '10,000.00', 'akt01', 'WIB']);
        // Akun kas/bank selain Kas, BRI, dan Mandiri disembunyikan dari pilihan, tidak dihapus
        $akun = \App\Models\Akun::create(['korek' => '101010202', 'deskripsiAkun' => 'Bank BL', 'golongan' => 'Aset Lancar', 'posisi' => 'D', 'kas' => true, 'aktif' => true]);
        $pilihan = array_map('strval', array_keys(Fungsi::pilihanAkunJurnal()));
        $this->assertNotContains($akun->korek, $pilihan);
        foreach (['101010101', '101010204', '101010201', '407010000'] as $ada) {
            $this->assertContains($ada, $pilihan);
        }
    }

    public function test_manager_dan_vp_hanya_melihat_dashboard_dan_laporan(): void
    {
        $this->actingAs($this->pengguna('admin01'))->post('/pengguna', ['nama' => 'VP Uji', 'username' => 'vpuji', 'peran' => User::VP])->assertSessionHasNoErrors();
        $this->assertSame(User::VP, $this->pengguna('vpuji')->peran);
        User::query()->where('username', 'vpuji')->update(['harus_ganti_password' => false]);

        foreach (['manager01', 'vpuji'] as $u) {
            $this->actingAs($this->pengguna($u));
            foreach (['/dashboard', '/perlu-ditagih', '/jurnal', '/buku-besar', '/neraca-saldo', '/laporan/posisi-keuangan', '/laporan/aktivitas', '/laporan/arus-kas', '/laporan/calk', '/kartu-piutang'] as $url) {
                $this->get($url)->assertOk()->assertDontSee('Entry cicilan');
            }
            foreach (['/proposal', '/survei', '/kontrak', '/jaminan', '/mitra-binaan', '/cicilan', '/cicilan/tambah', '/penyaluran', '/verifikasi', '/kolektibilitas', '/tagihan', '/jurnal/tambah', '/akun', '/akun-mitra', '/pengguna'] as $url) {
                $this->get($url)->assertForbidden();
            }
            foreach (['/cicilan', '/jurnal', '/proposal', '/kontrak', '/jaminan', '/penyaluran', '/pengguna', '/tagihan/catat'] as $url) {
                $this->post($url)->assertForbidden();
            }
        }
    }

    public function test_dashboard_kolektibilitas_per_bulan_dan_perlu_ditagih(): void
    {
        $this->actingAs($this->pengguna('ops01'))->get('/dashboard')->assertOk()->assertDontSee('Uang masuk hari ini')
            ->assertSeeInOrder(['Uang masuk bulan ini', 'Saldo piutang pokok', 'Kontrak berjalan', 'Perlu Ditagih', 'Per '.Fungsi::tanggal(now(), 'F Y'), 'Kategori', Fungsi::tanggal(now()->startOfMonth()->subMonth(), 'M Y'), Fungsi::tanggal(now(), 'M Y'), 'Kurang Lancar', 'Per provinsi']);
        $this->get('/dashboard?bulan='.now()->startOfMonth()->subMonth()->month.'&tahun='.now()->startOfMonth()->subMonth()->year)->assertOk()
            ->assertSee('Per '.Fungsi::tanggal(now()->startOfMonth()->subMonth(), 'F Y'))->assertSee(Fungsi::tanggal(now()->startOfMonth()->subMonths(2), 'M Y'));

        $menunggak = Fungsi::daftarPosisi(now()->toDateString())->filter(fn ($b) => $b['posisi']['tunggakan'] > 0);
        $halaman = $this->get('/perlu-ditagih')->assertOk()->assertSee(Fungsi::rupiah($menunggak->sum('posisi.tunggakan')));
        $menunggak->take(25)->each(fn ($b) => $halaman->assertSee($b['kontrak']->nama_peminjam));
        $this->get('/perlu-ditagih?cari=tidakada')->assertOk()->assertSee('Tidak ada mitra yang cocok');
    }

    public function test_form_master_data_satu_halaman(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        foreach (['/proposal/tambah' => ['Pengajuan', 'Identitas pemohon', 'Usaha dan lokasi'], '/survei/tambah' => ['Proposal dan petugas', 'Hasil survei'],
            '/kontrak/tambah' => ['Data Mitra Binaan', 'Ketentuan pinjaman'], '/jaminan/tambah' => ['Kontrak dan jaminan', 'Penyimpanan'], '/kontrak/6001/ubah' => ['Ketentuan pinjaman', 'Status dan catatan']] as $url => $bagian) {
            $this->get($url)->assertOk()->assertSeeInOrder($bagian)->assertDontSee('Sebelumnya')->assertDontSee('x-show="langkah', false);
        }
        $this->from('/proposal/tambah')->followingRedirects()->post('/proposal', ['nama' => ''])->assertOk()->assertSee('pesan-galat', false);
    }

    public function test_pembagian_cicilan_jasa_lalu_pokok_tertunggak_lalu_kelebihan(): void
    {
        $kontrak = Mitra::nomorAtauGagal('6002');
        $posisi = Fungsi::posisi($kontrak, now()->toDateString());
        $this->assertGreaterThan(0, $posisi['tunggakan']);

        $bagian = Fungsi::bagiCicilan($kontrak, $posisi['saldo_jumlah'] + Fungsi::sen(100000), now()->toDateString());
        $this->assertSame($posisi['saldo_pokok'], $bagian['pokok']);
        $this->assertSame($posisi['saldo_jasa'], $bagian['jasa']);
        $this->assertSame(Fungsi::sen(100000), $bagian['lebih']);

        $kecil = Fungsi::bagiCicilan($kontrak, Fungsi::sen(100000), now()->toDateString());
        $this->assertSame(Fungsi::sen(100000), $kecil['jasa'], 'Uang kecil dipakai untuk jasa tertunggak dulu');
        $this->assertSame(0, $kecil['pokok']);
    }

    public function test_jurnal_manual_dengan_nomor_kontrak_masuk_kartu_piutang(): void
    {
        $kontrak = Mitra::nomorAtauGagal('6003');
        $sebelum = Fungsi::posisi($kontrak, now()->toDateString())['saldo_pokok'];

        $this->actingAs($this->pengguna('akt01'))->post('/jurnal', [
            'tanggal' => now()->toDateString(), 'jenis' => 'Angsuran', 'no_kontrak' => '6003', 'keterangan' => 'Setoran tunai', 'token' => (string) Str::uuid(),
            'baris' => [
                ['kode_akun' => '101010101', 'debet' => '250.000', 'kredit' => ''],
                ['kode_akun' => '101060201', 'debet' => '', 'kredit' => '250.000'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame($sebelum - Fungsi::sen(250000), Fungsi::posisi($kontrak, now()->toDateString())['saldo_pokok']);
    }

    public function test_jurnal_tidak_seimbang_ditolak_dan_angsuran_wajib_kontrak(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $jumlah = Jurnal::count();
        $this->post('/jurnal', ['tanggal' => now()->toDateString(), 'jenis' => 'Beban', 'keterangan' => 'x', 'token' => (string) Str::uuid(),
            'baris' => [['kode_akun' => '407010000', 'debet' => '10000'], ['kode_akun' => '101010204', 'kredit' => '9000']]])->assertSessionHasErrors('baris');
        $this->post('/jurnal', ['tanggal' => now()->toDateString(), 'jenis' => 'Angsuran', 'keterangan' => 'x', 'token' => (string) Str::uuid(),
            'baris' => [['kode_akun' => '101010204', 'debet' => '10000'], ['kode_akun' => '101060201', 'kredit' => '10000']]])->assertSessionHasErrors('no_kontrak');
        $this->assertSame($jumlah, Jurnal::count());
    }

    public function test_konfirmasi_mitra_diterima_sekali_menjadi_jurnal(): void
    {
        $this->actingAs($this->pengguna('6001'))->post('/mitra/konfirmasi', [
            'tanggal_bayar' => now()->toDateString(), 'jumlah' => '2.250.000', 'token' => (string) Str::uuid(),
            'bukti' => UploadedFile::fake()->image('bukti.jpg')->size(300),
        ])->assertSessionHasNoErrors();
        $konfirmasi = Konfirmasi::query()->latest('id')->firstOrFail();
        $this->actingAs($this->pengguna('akt01'))->get('/verifikasi')->assertSee('Ani Lestari');
        $this->actingAs($this->pengguna('6001'));
        Storage::disk(config('tjsl.bukti.disk'))->assertExists($konfirmasi->file_bukti);

        $sebelum = $this->jumlahJurnalAngsuran('6001');
        $this->actingAs($this->pengguna('ops01'))->post("/verifikasi/{$konfirmasi->id}/terima", ['kode_rekening' => '101010204'])->assertSessionHasNoErrors();
        $this->post("/verifikasi/{$konfirmasi->id}/terima", ['kode_rekening' => '101010204']);
        $this->assertSame($sebelum + 1, $this->jumlahJurnalAngsuran('6001'));
        $this->assertSame('Diterima', $konfirmasi->fresh()->status);

        $this->post("/verifikasi/{$konfirmasi->id}/tolak", ['alasan_tolak' => 'Coba tolak'])->assertSessionHas('galat');
    }

    public function test_bukti_hanya_jpg_png_pdf_maks_2mb_dan_tidak_publik(): void
    {
        $this->actingAs($this->pengguna('6001'));
        $this->post('/mitra/konfirmasi', ['tanggal_bayar' => now()->toDateString(), 'jumlah' => '1000', 'token' => (string) Str::uuid(),
            'bukti' => UploadedFile::fake()->create('bukti.docx', 10)])->assertSessionHasErrors('bukti');
        $this->post('/mitra/konfirmasi', ['tanggal_bayar' => now()->toDateString(), 'jumlah' => '1000', 'token' => (string) Str::uuid(),
            'bukti' => UploadedFile::fake()->image('besar.png')->size(2100)])->assertSessionHasErrors('bukti');

        $lain = Konfirmasi::query()->firstOrFail();
        $this->get("/mitra/bukti/{$lain->id}")->assertForbidden();
        $this->assertStringNotContainsString('public', config('filesystems.disks.bukti.root'));
    }

    public function test_kolektibilitas_dari_hari_telat_sesuai_laporan_manajemen(): void
    {
        $this->assertSame('Lancar', Fungsi::kolektibilitas(30));
        $this->assertSame('Kurang Lancar', Fungsi::kolektibilitas(31));
        $this->assertSame('Kurang Lancar', Fungsi::kolektibilitas(180));
        $this->assertSame('Diragukan', Fungsi::kolektibilitas(270));
        $this->assertSame('Macet', Fungsi::kolektibilitas(271));

        $hasil = Fungsi::daftarPosisi(now()->toDateString())->mapWithKeys(fn ($b) => [$b['kontrak']->no_kontrak => $b['posisi']['kolektibilitas']]);
        $this->assertSame('Lancar', $hasil['6001']);
        $this->assertSame('Kurang Lancar', $hasil['6002']);
        $this->assertSame('Diragukan', $hasil['6004']);
        $this->assertSame('Macet', $hasil['6005']);
        $this->assertSame('Lunas', $hasil['6009']);
        $this->assertSame('Belum Disalurkan', $hasil['6011']);

        $this->actingAs($this->pengguna('ops01'))->get('/kolektibilitas?provinsi=Jawa%20Barat')->assertOk()
            ->assertSee('Dedi Kurnia')->assertDontSee('Budi Santoso');
    }

    public function test_neraca_saldo_seimbang_dan_piutang_sama_dengan_kartu(): void
    {
        $neraca = Fungsi::neracaSaldo(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        $this->assertTrue($neraca['seimbang']);
        $this->assertSame(0, LaporanSistem::neracaSaldo(now()->endOfMonth()->toDateString())['selisih']);
        $this->actingAs($this->pengguna('akt01'))->get('/neraca-saldo')->assertOk()->assertSeeInOrder(['KOREK/URAIAN', (string) (Fungsi::tanggalData()->year - 1), 'DEBET', 'KREDIT', 'SALDO', 'Kas &amp; Setara Kas', '0101010101', 'Aset Netto', 'Beban Umum'], false);

        $piutangBuku = collect($neraca['baris'])->first(fn ($b) => $b['akun']->korek === '101060000')['akhir_debet'];
        $totalKartu = Fungsi::daftarPosisi(now()->endOfMonth()->toDateString())->sum('posisi.saldo_pokok');
        $this->assertSame($piutangBuku, $totalKartu);
    }

    public function test_proposal_survei_penilaian_lalu_menjadi_mitra(): void
    {
        $this->actingAs($this->pengguna('ops01'))->post('/proposal', [
            'tanggal' => now()->toDateString(), 'nama' => 'Calon Uji', 'provinsi' => 'Banten', 'kabupaten' => 'Kab. Lebak',
            'sektor' => 'Perdagangan', 'jenis' => 'Baru', 'nilai_pengajuan' => '15.000.000',
        ])->assertSessionHasNoErrors();
        $proposal = Proposal::query()->where('nama', 'Calon Uji')->firstOrFail();

        $this->post('/proposal', ['tanggal' => now()->toDateString(), 'nama' => 'Salah Wilayah', 'provinsi' => 'Banten', 'kabupaten' => 'Kab. Garut',
            'sektor' => 'Jasa', 'jenis' => 'Baru', 'nilai_pengajuan' => '1000'])->assertSessionHasErrors('kabupaten');

        $this->post('/survei', ['id_proposal' => $proposal->id, 'tanggal' => now()->toDateString(), 'petugas' => 'Petugas'])
            ->assertSessionHasNoErrors();
        $keputusan = ['keputusan' => 'Diterima', 'tanggal_keputusan' => now()->toDateString(), 'nilai_disetujui' => '15.000.000'];
        $this->actingAs($this->pengguna('manager01'))->post("/proposal/{$proposal->id}/keputusan", $keputusan)->assertForbidden();
        $this->actingAs($this->pengguna('ops01'))->post("/proposal/{$proposal->id}/keputusan", $keputusan)->assertSessionHasNoErrors();
        $this->assertSame('Diterima', $proposal->fresh()->status);

        $this->get("/kontrak/tambah?proposal={$proposal->id}")->assertOk()->assertSee('Calon Uji');
    }

    public function test_mulai_usaha_diisi_di_proposal_dan_terbawa(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $isi = ['tanggal' => now()->toDateString(), 'nama' => 'Calon Mulai', 'provinsi' => 'Banten', 'kabupaten' => 'Kab. Lebak',
            'sektor' => 'Perdagangan', 'jenis' => 'Baru', 'nilai_pengajuan' => '15.000.000'];
        $this->get('/proposal/tambah')->assertOk()->assertSee('name="mulai_usaha"', false);
        $this->post('/proposal', $isi + ['mulai_usaha' => now()->addDay()->toDateString()])->assertSessionHasErrors('mulai_usaha');
        $this->post('/proposal', $isi + ['mulai_usaha' => '2019-03-01'])->assertSessionHasNoErrors();
        $p = Proposal::query()->where('nama', 'Calon Mulai')->firstOrFail();
        $this->assertSame('2019-03-01', $p->mulai_usaha->toDateString());

        // Terbawa ke survei dan dikunci: isian dari form survei diabaikan
        $this->get("/survei/tambah?proposal={$p->id}")->assertOk()->assertSee('value="2019-03-01"', false);
        $survei = ['id_proposal' => $p->id, 'tanggal' => now()->toDateString(), 'petugas' => 'Petugas'];
        $this->post('/survei', $survei)->assertSessionHasNoErrors();
        $this->assertSame('2019-03-01', $p->survei()->latest('id')->first()->mulai_usaha->toDateString());
        $this->post('/survei', $survei + ['mulai_usaha' => '2018-05-01'])->assertSessionHasNoErrors();
        $this->assertSame('2019-03-01', $p->survei()->latest('id')->first()->mulai_usaha->toDateString());
        $this->assertSame('2019-03-01', $p->fresh()->mulai_usaha->toDateString());

        $this->post("/proposal/{$p->id}/ubah", $isi + ['mulai_usaha' => '2017-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('2017-01-01', $p->survei()->latest('id')->first()->mulai_usaha->toDateString());
        $p->update(['status' => 'Diterima', 'nilai_disetujui' => 15000000, 'tanggal_keputusan' => now()->toDateString()]);
        $this->get("/kontrak/tambah?proposal={$p->id}")->assertOk()->assertSee('value="2017-01-01"', false);
        $this->get("/proposal/{$p->id}/lihat")->assertOk()->assertSee('Mulai usaha');

        // Kontrak dari proposal: data mitra dan pinjaman diambil dari proposal walau isian form diubah
        $kontrak = ['no_kontrak' => '7300', 'id_proposal' => $p->id, 'nama_mitra' => 'Nama Diubah', 'sektor' => 'Jasa', 'provinsi' => 'Jawa Barat', 'kabupaten' => 'Kab. Garut', 'mulai_usaha' => '2001-01-01',
            'pinjaman' => '1.000.000', 'tanggal_kontrak' => now()->toDateString(), 'mulai_cicil' => now()->addMonth()->toDateString(), 'lama_bulan' => 12, 'persen_jasa' => 3];
        $this->post('/kontrak', $kontrak)->assertSessionHasNoErrors();
        $m = Mitra::nomorAtauGagal('7300');
        $this->assertSame(['Calon Mulai', 'Perdagangan', 'Banten', 'Kab. Lebak', '2017-01-01'], [$m->nama_peminjam, $m->sektor, $m->provinsi, $m->kabupaten, $m->mulai_usaha->toDateString()]);
        $this->assertSame(Fungsi::sen('15.000.000'), Fungsi::sen($m->pinjpokok));
        // Data mitra dari proposal hanya diubah di menu Proposal, lalu ikut berubah di Mitra Binaan
        $this->get('/mitra-binaan/7300/ubah')->assertRedirect("/proposal/{$p->id}/ubah");
        $this->put('/mitra-binaan/7300', $kontrak)->assertSessionHas('galat');
        $this->assertSame('Calon Mulai', $m->fresh()->nama_peminjam);
        $this->get("/proposal/{$p->id}/ubah")->assertOk()->assertSee('sudah menjadi kontrak');
        $this->post("/proposal/{$p->id}/ubah", ['nama' => 'Calon Benar'] + $isi + ['mulai_usaha' => '2017-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('Calon Benar', $m->fresh()->nama_peminjam);

        // Boleh kosong
        $this->post('/proposal', ['nama' => 'Tanpa Mulai'] + $isi)->assertSessionHasNoErrors();
        $this->assertNull(Proposal::query()->where('nama', 'Tanpa Mulai')->firstOrFail()->mulai_usaha);
    }

    public function test_nama_jaminan_wajib_dan_form_kosong_tetap_tampil(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $isi = ['no_kontrak' => '6001', 'jenis' => 'BPKB Motor', 'tanggal_terima' => now()->toDateString()];
        $this->post('/jaminan', $isi)->assertSessionHasErrors('nama_jaminan');
        $this->post('/jaminan', $isi + ['nama_jaminan' => 'BPKB Motor Uji'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jaminan', ['nama_jaminan' => 'BPKB Motor Uji']);
        $this->get('/jaminan?cari=Motor+Uji')->assertOk()->assertSee('BPKB Motor Uji');
        // Jaminan lama yang namanya tidak tercatat tetap bisa diubah
        $lama = Mitra::nomor('6001')->daftarJaminan()->whereNull('nama_jaminan')->firstOrFail();
        $this->post("/jaminan/{$lama->id}/ubah", ['jenis' => $lama->jenis, 'tanggal_terima' => $lama->tanggal_terima?->toDateString()])->assertSessionHasNoErrors();

        // Tanpa proposal yang menunggu: isian survei tetap tampil, tombol simpan dimatikan
        Proposal::query()->whereIn('status', ['Diajukan', 'Disurvei'])->update(['status' => 'Ditolak']);
        $this->get('/survei/tambah')->assertOk()->assertSee('Belum ada proposal yang menunggu survei')->assertSee('name="catatan"', false)->assertSee('x-bind:disabled="true"', false);
        $this->get('/penyaluran/tambah')->assertOk()->assertSee('name="no_rekening_tujuan"', false);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('survei', 'nilai_rekomendasi'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumns('jaminan', ['nomor_dokumen']));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('penyaluran_dana') && ! \Illuminate\Support\Facades\Schema::hasTable('penyaluran'));
        $this->get('/mitra-binaan/6001/lihat')->assertOk()->assertSee('BPKB Motor Uji');
        $this->get('/kartu-piutang?kontrak=6001')->assertOk();
    }

    public function test_jaminan_hanya_kembali_bila_lunas(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $belumLunas = Mitra::nomor('6001')->daftarJaminan()->firstOrFail();
        $this->put("/jaminan/{$belumLunas->id}/kembali", ['tanggal_kembali' => now()->toDateString()])->assertSessionHas('galat');
        $this->assertNull($belumLunas->fresh()->tanggal_kembali);

        $lunas = Mitra::nomor('6009')->daftarJaminan()->firstOrFail();
        $this->put("/jaminan/{$lunas->id}/kembali", ['tanggal_kembali' => now()->toDateString()])->assertSessionHas('sukses');
    }

    public function test_kritik_saran_mitra_masuk_ke_panel_tim_tjsl(): void
    {
        $this->actingAs($this->pengguna('6002'))->post('/mitra/kritik-saran', ['isi' => 'Mohon jadwal pelatihan pemasaran.'])->assertSessionHasNoErrors();
        foreach (['ops01', 'akt01', 'admin01'] as $u) {
            $this->actingAs($this->pengguna($u))->get('/kritik-saran')->assertOk()->assertSee('Mohon jadwal pelatihan pemasaran.');
        }
        $this->actingAs($this->pengguna('ops01'))->getJson('/badge')->assertJsonPath('kritik-saran', 2);
    }

    public function test_surat_tagih_terbit_bernomor_dan_bisa_dicetak(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $this->post('/tagihan/surat', ['no_kontrak' => '6004', 'tanggal' => now()->toDateString()])->assertSessionHas('sukses');
        $surat = \App\Models\Penagihan::query()->where('id_mitra', Mitra::nomor('6004')->id)->where('cara', 'Surat')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('ST-'.now()->format('Y/m').'/', $surat->nomor_surat);
        $this->get('/tagihan?tab=surat')->assertSee($surat->nomor_surat);
        $this->get("/tagihan/{$surat->id}/cetak")->assertOk()->assertSee('Surat Tagihan Angsuran')->assertSee('Dedi Kurnia');

        $this->post('/tagihan/surat', ['no_kontrak' => '6003', 'tanggal' => now()->toDateString()])->assertSessionHas('galat');

        $this->post('/tagihan/catat', ['no_kontrak' => '6004', 'cara' => 'WhatsApp', 'tanggal' => now()->toDateString(), 'hasil' => 'Dibalas'])->assertSessionHas('sukses');
        $this->get('/tagihan')->assertSee('Dibalas');
    }

    public function test_akun_mitra_dibuat_dari_master_data_dan_wajib_ganti_sandi(): void
    {
        $this->actingAs($this->pengguna('ops01'))->post('/akun-mitra/6003')->assertSessionHas('akun_baru');
        $sandi = session('akun_baru.daftar')[0][2];
        $this->post('/keluar');
        $this->post('/mitra/login', ['no_kontrak' => 'PK6003', 'password' => $sandi])->assertRedirect('/mitra/beranda');
        $this->get('/mitra/beranda')->assertRedirect('/ganti-sandi');
    }

    public function test_laporan_posisi_seimbang_dan_arus_kas_cocok(): void
    {
        $akhir = now()->endOfMonth()->toDateString();
        $this->assertTrue(Fungsi::laporanPosisi($akhir)['seimbang']);
        $this->assertTrue(Fungsi::laporanArusKas(now()->startOfMonth()->toDateString(), $akhir)['cocok']);
        $aktivitas = Fungsi::laporanAktivitas(now()->startOfMonth()->toDateString(), $akhir);
        $this->assertSame($aktivitas['aset_neto_akhir'][1], Fungsi::laporanPosisi($akhir)['aset_neto']['jumlah'][0]);

        $kinerja = Fungsi::laporanKinerja($akhir);
        $this->assertSame($kinerja['total_saldo'], Fungsi::daftarPosisi($akhir)->filter(fn ($b) => $b['posisi']['disalurkan'] && ! $b['posisi']['lunas'])->sum('posisi.saldo_pokok'));
        $this->assertSame(2, Fungsi::skor(61.72, 'skor_kolektibilitas'));
        $this->assertSame(0, Fungsi::skor(28.09, 'skor_efektivitas'));

        $this->actingAs($this->pengguna('manager01'))->get('/laporan/posisi-keuangan?periode=triwulan&nomor=4')->assertOk()
            ->assertSeeInOrder(['Aset Lancar', 'Aset Tetap Bersih', 'Aset Lain-lain', 'Penyaluran Kerjasama BRI', 'JUMLAH ASET', 'JUMLAH LIABILITAS DAN ASET NETO']);
        $this->get('/laporan/aktivitas')->assertOk()->assertSeeInOrder(['Jasa Administrasi Kolaborasi BRI', 'JUMLAH 1', 'JUMLAH BEBAN', 'ASET NETO AWAL TAHUN', 'ASET NETO AKHIR TAHUN']);
        $this->get('/laporan/arus-kas')->assertOk()->assertSeeInOrder(['KAS DITERIMA DARI', 'KAS DIKELUARKAN UNTUK', 'KAS DAN SETARA KAS PADA AWAL TAHUN', 'KAS DAN SETARA KAS PADA AKHIR TAHUN']);
    }

    public function test_generate_jurnal_untuk_penyaluran_yang_belum_berjurnal(): void
    {
        $kontrak = Mitra::nomorAtauGagal('6011');
        \App\Models\Penyaluran::create(['id_mitra' => $kontrak->id, 'tanggal' => now()->toDateString(), 'rekening_sumber' => '101010204']);
        $this->assertFalse(Fungsi::posisi($kontrak, now()->toDateString())['disalurkan']);

        $this->assertSame(1, Fungsi::generateJurnal($this->pengguna('ops01'))['penyaluran']);
        $this->assertSame(0, Fungsi::generateJurnal($this->pengguna('ops01'))['penyaluran'], 'Dijalankan dua kali tidak dobel');

        $this->assertTrue(Fungsi::posisi($kontrak, now()->toDateString())['disalurkan']);
        $this->assertSame(1, Jurnal::query()->where('nokontrak', '6011')->where('jenis', 'Penyaluran')->count());
    }

    public function test_daftar_akun_bisa_ditambah_dan_kode_ganda_ditolak(): void
    {
        $this->actingAs($this->pengguna('ops01'))->get('/akun')->assertOk()->assertSee('Input akun')->assertDontSee('Input akun baru');
        $this->get('/akun/tambah')->assertOk()->assertSee('Input akun baru')->assertSee('Kembali ke daftar akun');
        $this->post('/akun', ['mode' => 'tambah', 'kode' => '1-104', 'nama' => 'Bank BNI', 'golongan' => 'Aset Lancar', 'posisi' => 'D', 'kas' => '1', 'aktif' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(\App\Models\Akun::kode('1-104')->kas);
        $this->post('/akun', ['mode' => 'tambah', 'kode' => '1-104', 'nama' => 'Lain', 'golongan' => 'Aset Lancar', 'posisi' => 'D', 'aktif' => '1'])
            ->assertSessionHasErrors('kode');
        $this->post('/akun', ['mode' => 'ubah', 'kode' => '1-104', 'nama' => 'Bank BNI Program', 'golongan' => 'Aset Lancar', 'posisi' => 'D', 'kas' => '1', 'aktif' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Bank BNI Program', \App\Models\Akun::kode('1-104')->nama);
        $this->actingAs($this->pengguna('manager01'))->post('/akun', ['mode' => 'tambah', 'kode' => '9-9'])->assertForbidden();
    }

    public function test_tombol_input_membuka_halaman_form_di_menu_yang_sama(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        $halaman = [
            '/kontrak' => ['/kontrak/tambah', 'Simpan kontrak'],
            '/proposal' => ['/proposal/tambah', 'Simpan proposal'],
            '/survei' => ['/survei/tambah', 'Simpan hasil survei'],
            '/jaminan' => ['/jaminan/tambah', 'Simpan jaminan'],
            '/penyaluran' => ['/penyaluran/tambah', 'Simpan penyaluran'],
            '/cicilan' => ['/cicilan/tambah', 'Simpan cicilan'],
            '/jurnal' => ['/jurnal/tambah', 'Simpan jurnal'],
            '/akun' => ['/akun/tambah', 'Simpan akun'],
        ];
        foreach ($halaman as $daftar => [$form, $tombol]) {
            $this->get($daftar)->assertOk()->assertSee($form, false)->assertDontSee($tombol);
            $this->get($form)->assertOk()->assertSee($tombol)->assertSee('Kembali ke');
        }
        $this->get('/mitra-binaan/6001/ubah')->assertOk()->assertSee('Ubah data mitra 6001');
        $this->get('/kontrak/6001/ubah')->assertOk()->assertSee('Ubah kontrak 6001');
        $this->get('/akun/101010101/ubah')->assertOk()->assertSee('Ubah akun 101010101');
        $this->get('/tagihan/6004/catat')->assertOk()->assertSee('Catat penagihan');
        $kritik = \App\Models\KritikSaran::query()->firstOrFail();
        $this->get("/kritik-saran/{$kritik->id}/tanggapi")->assertOk()->assertSee('Kirim tanggapan');

        // Isian salah kembali ke halaman form, bukan ke daftar
        $this->from('/jaminan/tambah')->post('/jaminan', [])->assertRedirect('/jaminan/tambah');

        $this->actingAs($this->pengguna('admin01'))->get('/pengguna/tambah')->assertOk()->assertSee('Tambah pengguna Tim TJSL');
        $this->actingAs($this->pengguna('manager01'))->get('/jurnal/tambah')->assertForbidden();
    }

    public function test_penyisihan_lewat_jurnal_umum_masuk_calk(): void
    {
        $this->actingAs($this->pengguna('akt01'));
        $this->assertSame(Fungsi::sen(3_500_000), Fungsi::saldoSemuaAkun(now()->toDateString())['101070000']);

        $this->post('/jurnal', ['tanggal' => now()->toDateString(), 'jenis' => 'Penyisihan', 'keterangan' => 'Penyesuaian penyisihan', 'token' => (string) Str::uuid(),
            'baris' => [['kode_akun' => '411010100', 'debet' => '800.000'], ['kode_akun' => '101070100', 'kredit' => '800.000']]])->assertSessionHasNoErrors();

        $this->assertSame(Fungsi::sen(4_300_000), Fungsi::saldoSemuaAkun(now()->toDateString())['101070000']);
        $pos = collect(Fungsi::laporanCalk(now()->toDateString())['pos'])->firstWhere('judul', 'Alokasi Penyisihan Piutang Pinjaman Mitra Binaan');
        $this->assertSame(-Fungsi::sen(2_000_000), collect($pos['rincian'])->firstWhere(0, 'Sektor Industri')[1][0]);
        $this->assertTrue(Fungsi::laporanPosisi(now()->toDateString())['seimbang']);
    }

    public function test_pilihan_akun_jurnal_mengikuti_jenis(): void
    {
        $this->actingAs($this->pengguna('akt01'))->get('/jurnal/tambah')->assertOk()
            ->assertSee('Tampilkan semua akun')->assertSee("cocok('407010000')", false);
        $this->assertEmpty(array_diff(array_keys(Fungsi::AKUN_JURNAL), Jurnal::JENIS));
        $ada = fn (string $jenis, string $kode) => collect(Fungsi::AKUN_JURNAL[$jenis])->contains(fn ($a) => str_starts_with($kode, $a));
        $this->assertTrue($ada('Beban', '407010000') && $ada('Beban', '101010204') && ! $ada('Beban', '403020100'));
        $this->assertTrue($ada('Pendapatan', '403020100') && ! $ada('Pendapatan', '407010000'));
        $this->assertTrue($ada('Penyisihan', '411010100') && $ada('Penyisihan', '101070100') && ! $ada('Penyisihan', '101010204'));
    }

    public function test_semua_laporan_punya_header_dan_logo(): void
    {
        $this->actingAs($this->pengguna('akt01'));
        foreach (['/laporan/posisi-keuangan', '/laporan/aktivitas', '/laporan/arus-kas', '/laporan/kinerja', '/laporan/calk', '/laporan/kolektibilitas',
            '/jurnal', '/buku-besar', '/neraca-saldo', '/kartu-piutang', '/rekap-penerimaan'] as $url) {
            $this->get($url)->assertOk()->assertSee('class="lap-kepala', false)->assertSee('img/logo-inti.png" alt="PT INTI (Persero)"', false);
        }
        $this->get('/kartu-piutang?kontrak=6004')->assertOk()->assertSee('KARTU PIUTANG MITRA BINAAN')->assertSee('img/logo-inti.png" alt="PT INTI (Persero)"', false);

        $berkas = tempnam(sys_get_temp_dir(), 'lap');
        file_put_contents($berkas, $this->get('/neraca-saldo?unduh=excel')->assertOk()->streamedContent());
        $lembar = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($berkas)->getActiveSheet();
        unlink($berkas);
        $this->assertCount(1, $lembar->getDrawingCollection());
        $this->assertSame('NERACA SALDO', $lembar->getCell('A3')->getValue());
    }

    public function test_neraca_saldo_debet_kredit_sama(): void
    {
        $neraca = \App\Support\LaporanSistem::neracaSaldo(now()->toDateString());
        $this->assertSame($neraca['debet'], $neraca['kredit']);
        $this->assertSame(0, $neraca['selisih']);
        $this->actingAs($this->pengguna('manager01'))->get('/neraca-saldo')->assertOk()->assertSee('Seimbang')->assertSee('Total debet');
    }

    public function test_unduh_excel_tersedia_di_laporan_dan_daftar(): void
    {
        $this->actingAs($this->pengguna('ops01'));
        foreach (['/laporan/posisi-keuangan', '/laporan/aktivitas', '/laporan/arus-kas', '/laporan/kinerja', '/laporan/calk', '/laporan/kolektibilitas',
            '/kartu-piutang', '/kartu-piutang?kontrak=6004', '/kolektibilitas', '/jurnal', '/buku-besar', '/neraca-saldo', '/cicilan', '/penyaluran'] as $url) {
            $this->get($url)->assertOk()->assertSee('Unduh Excel');
            $pemisah = str_contains($url, '?') ? '&' : '?';
            $this->get($url.$pemisah.'unduh=excel')->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
    }
}
