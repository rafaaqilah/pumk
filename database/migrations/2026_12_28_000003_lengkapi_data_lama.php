<?php

use App\Models\Akun;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi kolom dan tabel BARU untuk data lama PKBL. Kolom bawaan PKBL hanya dibaca.
 * - akun: golongan, posisi, kas
 * - jurnal: penanda baris yang tercatat ulang, pengelompokan baris, jenis, nomor kontrak
 * - penyaluran dan jaminan: satu baris untuk setiap kontrak lama
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->akun();
        if (DB::table('jurnal')->exists()) {
            $this->jurnal();
        }
        $this->penyaluranDanJaminan();
    }

    public function down(): void
    {
        // Sengaja kosong.
    }

    private function akun(): void
    {
        foreach (DB::table('akun')->whereNull('golongan')->get(['id', 'korek']) as $a) {
            $k = trim($a->korek);
            $golongan = match (substr($k, 0, 3)) {
                '101' => 'Aset Lancar', '102' => 'Aset Tetap', '103' => 'Aset Lain-lain', '201' => 'Liabilitas Jangka Pendek', '202' => 'Liabilitas Jangka Panjang',
                '403' => 'Pendapatan', '404', '405', '406', '407', '408', '409', '410', '411', '412' => 'Beban', default => 'Aset Neto',
            };
            $lawan = in_array(Akun::induk($k), ['101050000', '101070000', '103050000'], true) || str_starts_with($k, '10202');
            $debet = ! $lawan && in_array($golongan, ['Aset Lancar', 'Aset Tetap', 'Aset Lain-lain', 'Beban'], true);
            DB::table('akun')->where('id', $a->id)->update(['golongan' => $golongan, 'posisi' => $debet ? 'D' : 'K', 'kas' => str_starts_with($k, '10101')]);
        }
    }

    private function jurnal(): void
    {
        // Satu jurnal = baris dengan tanggal dan nomor bukti yang sama; ditentukan jenis dan nomor kontraknya
        $nomor = DB::table('mitra')->pluck('nokontrak', 'nokontrak')->all();
        $golongan = DB::table('akun')->pluck('golongan', 'korek')->all();
        $kelompok = [];
        foreach (DB::table('jurnal')->orderBy('id_opex')->select('id_opex', 'id_akun', 'tanggal', 'pemasukan', 'pengeluaran', 'nobukti', 'keterangan')->cursor() as $r) {
            $dikecualikan = $this->tercatatUlang($r);
            $kunci = (int) $dikecualikan.'|'.$r->tanggal.'|'.rtrim(trim($r->nobukti), 'x');
            $k = &$kelompok[$kunci];
            $k ??= ['id' => $r->id_opex, 'baris' => [], 'saldo' => [], 'nobukti' => trim($r->nobukti), 'ket' => $r->keterangan, 'dikecualikan' => $dikecualikan];
            $k['baris'][] = $r->id_opex;
            $induk = Akun::induk(trim($r->id_akun));
            $k['saldo'][$induk] = ($k['saldo'][$induk] ?? 0) + (int) round(($r->pemasukan - $r->pengeluaran) * 100);
            unset($k);
        }

        DB::statement('CREATE TEMPORARY TABLE isi_jurnal (id_opex INT PRIMARY KEY, id_transaksi INT, jenis VARCHAR(20), nokontrak VARCHAR(30), dikecualikan TINYINT)');
        $tampung = [];
        foreach ($kelompok as $k) {
            [$jenis, $kontrak] = $this->kenali($k, $golongan, $nomor);
            foreach ($k['baris'] as $id) {
                $tampung[] = ['id_opex' => $id, 'id_transaksi' => $k['id'], 'jenis' => $jenis, 'nokontrak' => $kontrak, 'dikecualikan' => (int) $k['dikecualikan']];
            }
            if (count($tampung) >= 2000) {
                DB::table('isi_jurnal')->insert($tampung);
                $tampung = [];
            }
        }
        DB::table('isi_jurnal')->insert($tampung);
        DB::statement('UPDATE jurnal j JOIN isi_jurnal i ON i.id_opex = j.id_opex SET j.id_transaksi = i.id_transaksi, j.jenis = i.jenis, j.nokontrak = i.nokontrak, j.dikecualikan = i.dikecualikan');
        DB::statement('DROP TEMPORARY TABLE isi_jurnal');
    }

    /**
     * Baris yang tidak ikut dihitung karena tercatat dua kali: rincian sebelum saldo awal 31-12-2010,
     * dan cicilan yang diinput ulang (waktu input di nomor bukti lebih dari 120 hari setelah tanggalnya).
     */
    private function tercatatUlang(object $r): bool
    {
        $akun = trim($r->id_akun);
        if ($r->tanggal < '1990-01-01') {
            return $akun === '' || str_starts_with($akun, '0');
        }
        $bukti = trim($r->nobukti);
        if (($bukti !== '2009' && $r->tanggal < '2010-12-31') || str_starts_with($bukti, '2010-12-31/16')) {
            return true;
        }
        if ($r->tanggal > '2021-12-31' && ! ($r->tanggal >= '2022-02-01' && $r->tanggal <= '2022-03-31')) {
            return false;
        }
        if (preg_match('~^\d{4}-\d{2}-\d{2}/M\d+PK\d+$~i', $bukti)) {
            return true;
        }
        $bagian = explode('/', $bukti);

        return preg_match('~/16\d{8}/M0?\d+/?PK~i', $bukti) && ctype_digit($bagian[1] ?? '')
            && (int) floor(($bagian[1] + 7 * 3600) / 86400) - (int) (strtotime($r->tanggal.' UTC') / 86400) > 120;
    }

    /** @return array{0:string, 1:?string} jenis jurnal dan nomor kontrak */
    private function kenali(array $k, array $golongan, array $nomor): array
    {
        $akun = array_map('strval', array_keys($k['saldo']));
        $kas = array_filter($akun, fn ($a) => str_starts_with($a, '10101'));
        $khusus = ['101060000', '103040000', '403010100', '201040000', '201050000'];
        $lain = array_filter($akun, fn ($a) => ! str_starts_with($a, '10101') && ! in_array($a, $khusus, true));
        $ada = fn (string $g) => (bool) array_filter($akun, fn ($a) => ($golongan[$a] ?? '') === $g || ($g === 'Beban' && in_array($a, ['411000000', '404010000'], true)));

        if ($kas && ! $lain && array_intersect($akun, ['101060000', '103040000', '403010100'])) {
            $no = preg_match('/PK0*(\d{1,4})$/', $k['nobukti'], $z) || preg_match('/PK ?0*(\d{3,4})/i', (string) $k['ket'], $z) ? $z[1] : null;
            $no = isset($nomor[$no]) && array_sum($k['saldo']) === 0 ? (string) $no : null;
            $pokok = -(($k['saldo']['101060000'] ?? 0) + ($k['saldo']['103040000'] ?? 0));
            $jasa = -($k['saldo']['403010100'] ?? 0);
            if ($pokok < 0 && $no === null) {
                return ['Penyaluran', null];
            }

            return [$pokok >= 0 && $jasa >= 0 ? 'Angsuran' : 'Umum', $no];
        }

        return [match (true) {
            (bool) array_intersect($akun, ['101070000', '103050000']) => 'Penyisihan',
            $ada('Beban') => 'Beban',
            $ada('Pendapatan') => 'Pendapatan',
            (bool) array_intersect($akun, ['101060000', '103040000']) => 'Piutang',
            $k['nobukti'] === '2009' => 'Saldo Awal',
            default => 'Umum',
        }, null];
    }

    private function penyaluranDanJaminan(): void
    {
        // Rekening sumber hanya diisi bila ada pengeluaran bank di bulan yang sama dengan jumlah persis sama
        $keluar = [];
        foreach (DB::table('jurnal')->where('jenis', 'Penyaluran')->where('dikecualikan', 0)->where('id_akun', 'like', '10101%')->where('pengeluaran', '>', 0)->get(['id_akun', 'tanggal', 'pengeluaran']) as $b) {
            $keluar[substr($b->tanggal, 0, 7).'|'.(int) $b->pengeluaran][] = $b->id_akun;
        }
        $kini = now()->toDateTimeString();
        DB::table('mitra')->orderBy('id')->chunk(500, function ($daftar) use (&$keluar, $kini) {
            $salur = $jaminan = [];
            foreach ($daftar as $m) {
                $kunci = substr($m->tglkontrak, 0, 7).'|'.$m->pinjpokok;
                $salur[] = ['id_mitra' => $m->id, 'tanggal' => $m->tglkontrak, 'rekening_sumber' => isset($keluar[$kunci]) ? array_shift($keluar[$kunci]) : null, 'keterangan' => 'Data lama', 'created_at' => $kini, 'updated_at' => $kini];
                if (($teks = strtoupper(trim($m->jaminan))) !== '' && ! in_array($teks, ['-', '0'], true)) {
                    $jaminan[] = ['id_mitra' => $m->id, 'jenis' => match (true) {
                        str_contains($teks, 'BPKB') => 'BPKB', (bool) preg_match('/SERTI[FP]/', $teks) => 'Sertifikat Tanah', (bool) preg_match('/AKTA|AJB|JUAL BELI/', $teks) => 'Akta Jual Beli',
                        str_contains($teks, 'GIRIK') => 'Girik', str_contains($teks, 'SPK') => 'SPK', (bool) preg_match('/KIOS|IZIN|IJIN/', $teks) => 'Surat Izin', default => 'Lainnya',
                    }, 'tanggal_terima' => $m->tglkontrak, 'created_at' => $kini, 'updated_at' => $kini];
                }
            }
            DB::table('penyaluran')->insert($salur);
            DB::table('jaminan')->insert($jaminan);
        });
    }
};
