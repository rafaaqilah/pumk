<?php

/**
 * Semua model SI TJSL dalam satu file. Memakai satu database, yaitu database PKBL:
 * - Mitra  = tabel mitra (data mitra dan kontrak),
 * - Jurnal = tabel jurnal (dulu bernama opex), satu baris per akun,
 * - Akun   = tabel akun, Angsuran = tabel angsuranpinjaman.
 * File ini dimuat lewat composer.json bagian "autoload" > "files".
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Support\TanggalLama;
use App\Support\Wilayah;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    public const MITRA = 'Mitra Binaan';
    /** Seluruh petugas TJSL: gabungan Staf Operasional dan Staf Akuntansi yang lama. */
    public const UNIT = 'Unit TJSL';
    public const MANAGER = 'Manager';
    public const VP = 'VP';
    public const ADMIN = 'Admin';

    public const SEMUA_PERAN = [self::MITRA, self::UNIT, self::MANAGER, self::VP, self::ADMIN];

    /** Peran pimpinan: hanya melihat Dashboard dan Laporan, tanpa tambah, ubah, atau hapus. */
    public const PIMPINAN = [self::MANAGER, self::VP];

    protected $fillable = ['nama', 'username', 'password', 'peran', 'id_mitra', 'aktif', 'harus_ganti_password', 'sandi_sementara'];

    protected $hidden = ['password', 'remember_token', 'sandi_sementara'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'aktif' => 'boolean',
            'harus_ganti_password' => 'boolean',
            'sandi_sementara' => 'encrypted',
        ];
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }

    public function getNoKontrakAttribute(): ?string
    {
        return $this->kontrak?->no_kontrak;
    }

    public function punyaPeran(string ...$peran): bool
    {
        return in_array($this->peran, $peran, true);
    }

    public function adalahMitra(): bool
    {
        return $this->peran === self::MITRA;
    }
}

class Akun extends Model
{
    public const GOLONGAN = [
        'Aset Lancar', 'Aset Tetap', 'Aset Lain-lain',
        'Liabilitas Jangka Pendek', 'Liabilitas Jangka Panjang',
        'Aset Neto', 'Pendapatan', 'Beban',
    ];

    /** Kode Rekening penerimaan cicilan (kolom korek): hanya tiga ini yang dipakai. BRI = pilihan awal. */
    public const REKENING = ['101010204' => 'BRI', '101010101' => 'Kas', '101010201' => 'Mandiri'];

    /** Akun yang di PKBL dipecah per sektor (atau per jenis) dan digabung di laporan: awalan => kode induk. */
    public const INDUK = [
        '10104' => '101040000', '10105' => '101050000', '10106' => '101060000', '10107' => '101070000',
        '10304' => '103040000', '10305' => '103050000', '40301' => '403010100', '40401' => '404010000', '411' => '411000000',
    ];

    /** Nama di laporan untuk akun bawaan PKBL. */
    private const NAMA = [
        '101010101' => 'Kas', '101010102' => 'Kas Bina Lingkungan', '101010201' => 'Bank Mandiri', '101010202' => 'Bank Bina Lingkungan',
        '101010203' => 'Bank BUMN Peduli', '101010204' => 'Bank BRI', '101040000' => 'Piutang Pinjaman Khusus',
        '101050000' => 'Alokasi Penyisihan Piutang Pinjaman Khusus', '101060000' => 'Piutang Pinjaman Mitra Binaan',
        '101070000' => 'Alokasi Penyisihan Piutang Pinjaman Mitra Binaan', '102010201' => 'Inventaris dan Peralatan',
        '102020201' => 'Akumulasi Penyusutan Inventaris dan Peralatan', '103040000' => 'Piutang Bermasalah',
        '103050000' => 'Alokasi Penyisihan Piutang Bermasalah', '103070000' => 'Kas dan Bank yang Dibatasi Penggunaannya',
        '103080000' => 'Penyaluran Kerjasama BRI', '201040000' => 'Kelebihan Pembayaran Angsuran', '201050000' => 'Angsuran Belum Teridentifikasi',
        '202010000' => 'Kewajiban Jangka Panjang', '400000000' => 'Aset Neto Tidak Terikat', '403010100' => 'Jasa Administrasi Pinjaman',
        '403020100' => 'Jasa Giro', '403030400' => 'Pendapatan Lain-lain', '404010000' => 'Dana Pembinaan Kemitraan',
        '407010000' => 'Beban Administrasi dan Umum', '408010000' => 'Beban Pemeliharaan', '411000000' => 'Beban Penyisihan Piutang',
    ];

    protected $table = 'akun';
    public $timestamps = false;

    protected $fillable = ['korek', 'deskripsiAkun', 'golongan', 'posisi', 'kas', 'aktif'];

    protected function casts(): array
    {
        return ['kas' => 'boolean', 'aktif' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'korek';
    }

    public static function kode(?string $kode): ?self
    {
        return self::query()->where('korek', (string) $kode)->first();
    }

    public static function induk(string $kode): string
    {
        foreach (self::INDUK as $awalan => $induk) {
            if (str_starts_with($kode, (string) $awalan)) {
                return $induk;
            }
        }

        return $kode;
    }

    /** Kode dan nama singkat rekening, mis. "101010204 BRI". Kosong bila tidak tercatat (data lama berisi 0). */
    public static function rekening(mixed $kode): string
    {
        $kode = trim((string) $kode);

        return in_array($kode, ['', '0'], true) ? '' : trim($kode.' '.(self::REKENING[$kode] ?? ''));
    }

    /** Nama persis seperti di PKBL (tanpa spasi di depan dan belakang). */
    public function getNamaAsliAttribute(): string
    {
        return trim((string) $this->deskripsiAkun);
    }

    /** Nama singkat. Nama bawaan PKBL ditulis berjenjang ("Aktiva Lancar/Kas & Setara Kas/Bank/BRI") dan diawali spasi. */
    public function getNamaAttribute(): string
    {
        $asli = (string) $this->deskripsiAkun;
        if (! str_starts_with($asli, ' ')) {
            return $asli;
        }
        if (isset(self::NAMA[$this->korek]) && self::induk($this->korek) === $this->korek && $this->korek !== '403010100') {
            return self::NAMA[$this->korek];
        }
        $bagian = array_values(array_unique(array_map('trim', explode('/', str_replace(['PPh 23/26', 'PPh 25/29'], ['PPh 23-26', 'PPh 25-29'], $asli)))));
        if (count($bagian) > 1 && preg_match('/^(Aktiva|Kewajiban|Pendapatan$|Penyaluran$|Penerimaan$|Penyisihan$)/', $bagian[0])) {
            array_shift($bagian);
        }

        return implode(' - ', $bagian);
    }

    /**
     * Akun untuk laporan: akun per sektor digabung ke induknya, akun lain apa adanya.
     *
     * @return Collection<string, self> kunci = kode
     */
    public static function untukLaporan(): Collection
    {
        return self::query()->orderBy('korek')->get()->groupBy(fn (self $a) => self::induk($a->korek))
            ->map(function (Collection $anggota, string|int $kode) {
                $kode = (string) $kode;
                $asli = $anggota->firstWhere('korek', $kode);
                if (! in_array($kode, self::INDUK, true)) {
                    return $asli;
                }

                return (new self)->setRawAttributes(array_merge($anggota->first()->getAttributes(), [
                    'korek' => $kode,
                    'deskripsiAkun' => $asli && ! str_starts_with($asli->deskripsiAkun, ' ') ? $asli->deskripsiAkun : self::NAMA[$kode],
                ]));
            })->sortBy('korek', SORT_STRING);
    }

    /** Semua kode asli yang masuk ke satu akun laporan. @return array<int, string> */
    public static function anggota(string $kode): array
    {
        return in_array($kode, self::INDUK, true)
            ? self::query()->pluck('korek')->filter(fn ($k) => self::induk($k) === $kode)->push($kode)->unique()->values()->all()
            : [$kode];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }
}

class Proposal extends Model
{
    protected $table = 'proposal_mitra';

    protected $fillable = [
        'nomor', 'tanggal', 'nama', 'nama_usaha', 'mulai_usaha', 'no_ktp', 'no_telp', 'alamat', 'alamat_usaha', 'provinsi', 'kabupaten',
        'sektor', 'jenis', 'nilai_pengajuan', 'status', 'tanggal_keputusan', 'nilai_disetujui', 'catatan_kelayakan', 'dinilai_oleh',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'mulai_usaha' => 'date', 'tanggal_keputusan' => 'date', 'nilai_pengajuan' => 'decimal:2', 'nilai_disetujui' => 'decimal:2'];
    }

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dinilai_oleh');
    }

    public function survei(): HasMany
    {
        return $this->hasMany(Survei::class, 'id_proposal');
    }

    public function kontrak(): HasOne
    {
        return $this->hasOne(Mitra::class, 'id_proposal');
    }
}

class Survei extends Model
{
    protected $table = 'survei';

    protected $fillable = ['id_proposal', 'tanggal', 'petugas', 'petugas_2', 'mulai_usaha', 'catatan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'mulai_usaha' => 'date'];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class, 'id_proposal');
    }

    /** Nama petugas survei (1 atau 2 orang) untuk ditampilkan. */
    public function getNamaPetugasAttribute(): string
    {
        return collect([$this->petugas, $this->petugas_2])->filter()->join(' & ');
    }
}

/**
 * Mitra Binaan beserta kontraknya (tabel mitra PKBL, satu baris = satu nomor kontrak).
 * Isian formulir (nama_mitra, kabupaten, ...) diterjemahkan ke kolom PKBL oleh fill().
 */
class Mitra extends Model
{
    /** Isian formulir => kolom PKBL. */
    public const ISIAN = [
        'no_kontrak' => 'nokontrak', 'nama_mitra' => 'nama_peminjam', 'nama_usaha' => 'namaPerusahaan', 'no_ktp' => 'ktp', 'no_telp' => 'hp',
        'alamat' => 'alamat_rumah', 'alamat_usaha' => 'alamat_usaha', 'kabupaten' => 'lokasiUsaha', 'sektor' => 'sektorUsaha',
        'tanggal_kontrak' => 'tglkontrak', 'mulai_cicil' => 'startcicil', 'lama_bulan' => 'lama_pinjam', 'persen_jasa' => 'jasa', 'no_briva' => 'VA',
    ];

    /**
     * Tanggal proposal yang bisa dipercaya. 3.155 mitra lama berisi 1999-12-22 (isian bawaan sistem lama), sebagian lagi
     * kosong, setelah tanggal kontrak, atau lebih dari 3 tahun sebelumnya: semuanya dianggap tidak tercatat (NULL).
     */
    public const SQL_TGL_PROPOSAL = "CASE WHEN mitra.tglproposal >= '1980-01-01' AND mitra.tglproposal <> '1999-12-22'
        AND mitra.tglproposal <= mitra.tglkontrak AND DATEDIFF(mitra.tglkontrak, mitra.tglproposal) <= 1095 THEN mitra.tglproposal END";

    /** Data PKBL berakhir Juni 2024. */
    public const AKHIR_PKBL = '2024-06-30';

    /** Status kontrak dibaca dari kolektibilitas, tdkbermasalah, dan angsuran. */
    public const SQL_STATUS = "CASE WHEN UPPER(TRIM(mitra.kolektibilitas)) = 'LUNAS' THEN 'Lunas'
        WHEN UPPER(TRIM(mitra.tdkbermasalah)) = 'WO' THEN 'Hapus Buku'
        WHEN mitra.angpokok >= mitra.pinjpokok AND mitra.angjasa >= mitra.pinjjasa THEN 'Lunas' ELSE 'Aktif' END";

    protected $table = 'mitra';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['username', 'password'];

    /** Semua kolom bawaan PKBL wajib berisi, jadi kontrak baru diberi nilai awal. */
    protected $attributes = [
        'nokontrak' => '', 'nama_peminjam' => '', 'lokasiUsaha' => '', 'sektorUsaha' => '', 'startcicil' => '0000-00-00', 'kolektibilitas' => 'Lancar',
        'pinjpokok' => 0, 'pinjjasa' => 0, 'pinjjumlah' => 0, 'angpokok' => 0, 'angjasa' => 0, 'angjumlah' => 0, 'saldopokok' => 0, 'saldojasa' => 0,
        'saldojumlah' => 0, 'provinsi' => '', 'tglcicilanterakhir' => '0000-00-00', 'jasa' => 0, 'updated' => '', 'tglUpdate' => '0000-00-00',
        'alamat_rumah' => '', 'alamat_usaha' => '', 'hp' => '', 'tglproposal' => '0000-00-00', 'tglkontrak' => '0000-00-00', 'tglSurvey' => '0000-00-00',
        'tgljatuhtempo' => '0000-00-00', 'pinjaman' => 0, 'lama_pinjam' => 0, 'tglmonitor' => '0000-00-00', 'ktp' => '', 'barulanjutan' => '',
        'tglpenagihan' => '0000-00-00', 'korek' => '', 'jaminan' => '', 'noRekBank' => '', 'bankAccount' => '', 'username' => '', 'password' => '',
        'googlemaps' => '', 'VA' => '', 'namaPerusahaan' => '', 'hasil' => '', 'cicilanperbln' => 0, 'tdkbermasalah' => 'Normal', 'nilaiAset' => 0,
        'nilaiOmset' => 0, 'pelaksanaanProgram' => '', 'sumberDana' => '', 'kondisiPinjaman' => '', 'jenisPembayaran' => '', 'jumlahSDM' => 0,
        'kelebihanAngsuran' => 0, 'subSektor' => 'Lancar', 'prodJasa' => '', 'tambahanDana' => '', 'skalaUsaha' => '', 'rekondisi' => 0,
        'tgl_rekondisi' => '0000-00-00', 'selisihHari' => 0,
    ];

    protected function casts(): array
    {
        return array_fill_keys(['startcicil', 'tglcicilanterakhir', 'tglUpdate', 'tglproposal', 'tglkontrak', 'tglSurvey', 'tgljatuhtempo',
            'tglmonitor', 'tglpenagihan', 'tgl_rekondisi'], TanggalLama::class)
            + array_fill_keys(['mulai_usaha', 'tanggal_realisasi'], 'date')
            + array_fill_keys(['pinjpokok', 'pinjjasa', 'pinjjumlah', 'angpokok', 'angjasa', 'angjumlah', 'saldopokok', 'saldojasa', 'saldojumlah',
                'cicilanperbln', 'kelebihanAngsuran'], 'decimal:2') + ['jasa' => 'integer', 'lama_pinjam' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if ($m->isDirty(['pinjpokok', 'pinjjasa', 'angpokok', 'angjasa'])) {
                $m->pinjjumlah = $m->pinjpokok + $m->pinjjasa;
                $m->angjumlah = $m->angpokok + $m->angjasa;
                $m->saldopokok = $m->pinjpokok - $m->angpokok;
                $m->saldojasa = $m->pinjjasa - $m->angjasa;
                $m->saldojumlah = $m->saldopokok + $m->saldojasa;
            }
            if ($m->isDirty(['startcicil', 'lama_pinjam']) && $m->startcicil) {
                $m->tgljatuhtempo = $m->startcicil->copy()->addMonthsNoOverflow($m->lama_pinjam);
            }
            if ($m->isDirty()) {
                $m->tglUpdate = now();
                $m->updated = auth()->user()?->username ?? $m->updated;
            }
        });
    }

    public function fill(array $attributes)
    {
        $isi = [];
        foreach ($attributes as $kunci => $nilai) {
            if ($kunci === 'provinsi') {
                if ($this->exists && $this->provinsi === $nilai) {
                    continue; // provinsinya tidak berubah: kode asli dibiarkan
                }
                $isi['provinsi'] = Wilayah::kode((string) $nilai);
            } elseif ($kunci === 'kabupaten') {
                $isi['lokasiUsaha'] = Wilayah::lokasi((string) $nilai);
            } elseif ($kunci === 'sektor') {
                $isi['sektorUsaha'] = 'Sektor '.$nilai;
            } elseif (isset(self::ISIAN[$kunci])) {
                $isi[self::ISIAN[$kunci]] = $nilai ?? '';
            } else {
                $isi[$kunci] = $nilai;
            }
        }

        return parent::fill($isi);
    }

    /* Tampilan: nilai PKBL diterjemahkan ke bentuk yang dipakai di layar. */

    /**
     * Nomor kontrak di layar ("01-PK"). PHP tidak membedakan huruf besar/kecil pada nama fungsi, jadi fungsi ini
     * juga dipanggil untuk kolom nokontrak: saat itu $asli terisi dan nilai asli tabel ("01/PK") yang dikembalikan.
     */
    public function getNoKontrakAttribute(?string $asli): string
    {
        return $asli ?? str_replace('/', '-', trim((string) ($this->attributes['nokontrak'] ?? '')));
    }

    public function getKabupatenAttribute(): string
    {
        return Wilayah::kabupaten($this->lokasiUsaha);
    }

    public function getProvinsiAttribute(?string $kode): string
    {
        return Wilayah::provinsi($this->kabupaten, $kode);
    }

    public function getSektorAttribute(): string
    {
        return trim(str_replace('Sektor', '', (string) $this->sektorUsaha));
    }

    public function getStatusAttribute(): string
    {
        return match (true) {
            strtoupper(trim((string) $this->kolektibilitas)) === 'LUNAS' => 'Lunas',
            strtoupper(trim((string) $this->tdkbermasalah)) === 'WO' => 'Hapus Buku',
            $this->angpokok >= $this->pinjpokok && $this->angjasa >= $this->pinjjasa => 'Lunas',
            default => 'Aktif',
        };
    }

    public function setStatusAttribute(string $status): void
    {
        if ($status === $this->status) {
            return;
        }
        $lunas = strtoupper(trim((string) $this->kolektibilitas)) === 'LUNAS';
        if ($status === 'Lunas') {
            $this->attributes['kolektibilitas'] = $this->attributes['subSektor'] = 'LUNAS';
        } elseif ($status === 'Hapus Buku') {
            $this->attributes['tdkbermasalah'] = 'WO';
            $this->attributes['kolektibilitas'] = $lunas ? 'Macet' : $this->kolektibilitas;
        } else {
            $this->attributes['kolektibilitas'] = $lunas ? 'Lancar' : $this->kolektibilitas;
            $this->attributes['tdkbermasalah'] = strtoupper(trim((string) $this->tdkbermasalah)) === 'WO' ? 'Normal' : $this->tdkbermasalah;
        }
    }

    /** Total jasa yang benar-benar ditagih: kontrak Lunas di data lama tidak ditagih lagi sisa jasanya. */
    public function getJasaDitagihAttribute(): string
    {
        return $this->status === 'Lunas' && $this->angpokok >= $this->pinjpokok ? min($this->pinjjasa, $this->angjasa) : $this->pinjjasa;
    }

    public function getRouteKey(): mixed
    {
        return $this->no_kontrak;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return self::nomor((string) $value) ?? abort(404);
    }

    /** Cari kontrak menurut nomornya ("01-PK" di layar = "01/PK" di tabel). */
    public static function nomor(?string $nomor): ?self
    {
        return $nomor === null || trim($nomor) === '' ? null : self::query()->bernomor([$nomor])->first();
    }

    public static function nomorAtauGagal(string $nomor): self
    {
        return self::nomor($nomor) ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(self::class, [$nomor]);
    }

    /** @param  iterable<int, string>  $nomor */
    public function scopeBernomor(Builder $query, iterable $nomor): Builder
    {
        return $query->whereIn('mitra.nokontrak', collect($nomor)->flatMap(fn ($n) => [trim((string) $n), str_replace('-', '/', trim((string) $n))])->unique()->all());
    }

    /** Aturan validasi: data sampai 30 Juni 2024 hanya dari PKBL, jadi inputan baru harus sesudahnya (tidak dobel). */
    public static function setelahPkbl(): \Closure
    {
        return function (string $kolom, mixed $nilai, \Closure $gagal) {
            if (strtotime((string) $nilai) !== false && date('Y-m-d', strtotime((string) $nilai)) <= self::AKHIR_PKBL) {
                $gagal('Data sampai 30 Juni 2024 sudah diambil dari PKBL. Tanggal inputan baru mulai 1 Juli 2024.');
            }
        };
    }

    /** Aturan validasi "nomor kontrak harus ada". */
    public static function harusAda(): \Closure
    {
        return function (string $kolom, mixed $nilai, \Closure $gagal) {
            if (! self::nomor((string) $nilai)) {
                $gagal('Nomor kontrak tidak ditemukan.');
            }
        };
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->whereRaw(self::SQL_STATUS.' = ?', [$status]);
    }

    public function scopeWilayah(Builder $query, ?string $provinsi, ?string $kabupaten = null): Builder
    {
        return $query->when($provinsi, fn ($q, $v) => $q->whereIn('lokasiUsaha', Wilayah::lokasiProvinsi($v)))
            ->when($kabupaten, fn ($q, $v) => $q->where('lokasiUsaha', Wilayah::lokasi($v)));
    }

    /** Masuk Piutang Bermasalah di PKBL: tidak ikut perhitungan tingkat pengembalian. */
    public function bermasalah(): bool
    {
        return strtoupper(trim((string) $this->tdkbermasalah)) === 'MASALAH';
    }

    /** Kontrak dari data PKBL (bukan dibuat di aplikasi ini). */
    public function dataLama(): bool
    {
        return $this->tglkontrak !== null && $this->tglkontrak->toDateString() <= self::AKHIR_PKBL && $this->id_proposal === null;
    }

    /** Mitra lama PKBL yang proposalnya tidak tersimpan satu per satu. */
    public function scopeProposalLama(Builder $query): Builder
    {
        return $query->whereNull('mitra.id_proposal')->where('mitra.tglkontrak', '<=', self::AKHIR_PKBL);
    }

    /** Mitra lama PKBL yang tanggal surveinya wajar: tidak sebelum proposal dan tidak setelah kontrak. */
    public function scopeSurveiLama(Builder $query): Builder
    {
        return $query->proposalLama()->where('mitra.tglSurvey', '>=', '1980-01-01')
            ->whereColumn('mitra.tglSurvey', '>=', 'mitra.tglproposal')->whereColumn('mitra.tglSurvey', '<=', 'mitra.tglkontrak');
    }

    /** Aturannya sama dengan SQL_TGL_PROPOSAL. */
    public function getTanggalProposalAttribute(): ?\Illuminate\Support\Carbon
    {
        [$p, $k] = [$this->tglproposal, $this->tglkontrak];
        $wajar = $p && $k && $p->year >= 1980 && $p->toDateString() !== '1999-12-22' && $p->lte($k) && $p->diffInDays($k) <= 1095;

        return $wajar ? \Illuminate\Support\Carbon::parse($p->toDateString()) : null;
    }

    /** Baru / Lanjutan menurut data lama (tulisannya beragam, sebagian besar hanya "0"). */
    public function getJenisProposalAttribute(): ?string
    {
        $isi = strtoupper(trim((string) $this->barulanjutan));

        return str_starts_with($isi, 'LAN') ? 'Lanjutan' : ($isi === 'BARU' ? 'Baru' : null);
    }

    public function scopeSektor(Builder $query, ?string $sektor): Builder
    {
        return $query->when($sektor, fn ($q, $v) => $q->where('sektorUsaha', 'Sektor '.$v));
    }

    public function scopeCari(Builder $query, ?string $kata): Builder
    {
        if ($kata === null || trim($kata) === '') {
            return $query;
        }
        $kata = '%'.trim($kata).'%';

        return $query->where(fn ($q) => $q->where('mitra.nokontrak', 'like', $kata)
            ->orWhere('mitra.nokontrak', 'like', str_replace('-', '/', $kata))
            ->orWhere('mitra.nama_peminjam', 'like', $kata)
            ->orWhere('mitra.namaPerusahaan', 'like', $kata));
    }

    public function jurnal(): HasMany
    {
        return $this->hasMany(Jurnal::class, 'nokontrak', 'nokontrak');
    }

    /** Dokumen jaminan. Uraian jaminan bawaan PKBL ada di kolom mitra.jaminan. */
    public function daftarJaminan(): HasMany
    {
        return $this->hasMany(Jaminan::class, 'id_mitra');
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class, 'id_proposal');
    }

    public function penyaluran(): HasOne
    {
        return $this->hasOne(Penyaluran::class, 'id_mitra');
    }

    public function penagihan(): HasMany
    {
        return $this->hasMany(Penagihan::class, 'id_mitra');
    }

    public function pengguna(): HasOne
    {
        return $this->hasOne(User::class, 'id_mitra');
    }
}

/** Kartu cicilan bawaan PKBL (tabel angsuranpinjaman). id_peminjam = nomor kontrak. */
class Angsuran extends Model
{
    protected $table = 'angsuranpinjaman';
    public $timestamps = false;
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tgl' => TanggalLama::class, 'tglUpdate' => TanggalLama::class, 'pokok' => 'integer', 'jasa' => 'integer', 'jumlah' => 'integer', 'saldo' => 'integer'];
    }

    /** Nomor 1, 2, 3 sejak 2003 adalah kontrak 01/PK, 02/PK, 03/PK, bukan kontrak 1, 2, 3 yang lebih lama. */
    public static function nomorKontrak(int|string $id, bool $pk): string
    {
        return $pk ? '0'.$id.'-PK' : (string) $id;
    }
}

class Jaminan extends Model
{
    protected $table = 'jaminan';

    protected $fillable = ['id_mitra', 'nama_jaminan', 'jenis', 'tanggal_terima', 'tanggal_kembali', 'tempat_simpan', 'alamat_jaminan'];

    /** Jaminan lama PKBL tidak punya tanggal masuk dan catatan pengembalian, jadi tidak dianggap masih disimpan. */
    public function getStatusAttribute(): string
    {
        return $this->tanggal_kembali ? 'Dikembalikan' : ($this->tanggal_terima ? 'Disimpan' : 'Tidak tercatat');
    }

    /** Uraian jaminan disimpan di mitra.jaminan (kolom bawaan PKBL). */
    public function getKeteranganAttribute(): ?string
    {
        return trim((string) $this->kontrak?->getAttribute('jaminan')) ?: null;
    }

    protected function casts(): array
    {
        return ['tanggal_terima' => 'date', 'tanggal_kembali' => 'date'];
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }

    public function getNoKontrakAttribute(): ?string
    {
        return $this->kontrak?->no_kontrak;
    }
}

/**
 * Satu jurnal pada tabel jurnal PKBL (dulu bernama opex). Tabel ini menyimpan satu baris per akun;
 * baris yang id_opex-nya sama dengan id_transaksi mewakili satu jurnal, dan detail() berisi semua barisnya.
 * Baris yang dikecualikan (data lama yang tercatat ulang) tidak pernah ikut.
 */
class Jurnal extends Model
{
    public const JENIS = ['Angsuran', 'Penyaluran', 'Piutang', 'Penyisihan', 'Pendapatan', 'Beban', 'Saldo Awal', 'Umum'];

    protected $table = 'jurnal';
    protected $primaryKey = 'id_opex';
    public $timestamps = false;
    protected $guarded = ['id_opex'];

<<<<<<< HEAD
    protected static function booted(): void
    {
        static::addGlobalScope('jurnal', fn (Builder $q) => $q->whereColumn('jurnal.id_opex', 'jurnal.id_transaksi')->where('jurnal.dikecualikan', 0));
    }
=======
    protected $fillable = ['no_bukti', 'tanggal', 'jenis', 'no_kontrak', 'no_angsuran', 'bayar', 'id_koreksi', 'keterangan', 'otomatis', 'referensi', 'no_referensi', 'dibuat_oleh'];

    /** Jenis bayar pada jurnal cicilan. Kosong pada data lama = Angsuran. */
    public const BAYAR = ['Angsuran', 'Koreksi', 'Pembalik'];
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

    protected function casts(): array
    {
        return ['tanggal' => TanggalLama::class, 'otomatis' => 'boolean'];
    }

    /** Lihat Mitra::getNoKontrakAttribute(). */
    public function getNoKontrakAttribute(?string $asli): ?string
    {
        return $asli ?? (isset($this->attributes['nokontrak']) ? str_replace('/', '-', $this->attributes['nokontrak']) : null);
    }

    public function detail(): HasMany
    {
        return $this->hasMany(JurnalDetail::class, 'id_transaksi', 'id_transaksi')->where('dikecualikan', 0)->orderBy('id_opex');
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'nokontrak', 'nokontrak');
    }

    /** Cicilan yang dibuat di sistem ini boleh dikoreksi; data lama perusahaan hanya bisa dilihat. */
    public function bolehDiubah(): bool
    {
        return $this->jenis === 'Angsuran' && $this->otomatis;
    }

    /** Jurnal pembalik yang membatalkan cicilan ini (ada bila cicilan ini sudah dikoreksi). */
    public function pembalik(): HasOne
    {
        return $this->hasOne(Jurnal::class, 'id_koreksi')->where('bayar', 'Pembalik');
    }

    /** Cicilan lama yang dikoreksi oleh jurnal ini (untuk jurnal Koreksi dan Pembalik). */
    public function dikoreksi(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class, 'id_koreksi');
    }

    /** Jenis bayar yang dipakai tampilan: data lama (kosong) dianggap Angsuran. */
    public function jenisBayar(): string
    {
        return $this->bayar ?: 'Angsuran';
    }
}

/** Jejak audit perubahan data penting (koreksi cicilan): siapa, kapan, alasan, sebelum dan sesudah. */
class JejakAudit extends Model
{
    protected $table = 'jejak_audit';

    public const UPDATED_AT = null;

    protected $fillable = ['id_pengguna', 'aksi', 'no_kontrak', 'tabel', 'id_data', 'alasan', 'data_sebelum', 'data_sesudah', 'alamat_ip'];

    protected function casts(): array
    {
        return ['data_sebelum' => 'array', 'data_sesudah' => 'array'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna');
    }
}

/** Baris debet/kredit: pemasukan = debet, pengeluaran = kredit. */
class JurnalDetail extends Model
{
    protected $table = 'jurnal';
    protected $primaryKey = 'id_opex';
    public $timestamps = false;
    protected $guarded = ['id_opex'];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'id_akun', 'korek');
    }

    public function getIndukAttribute(): string
    {
        return Akun::induk((string) $this->id_akun);
    }
}

class Konfirmasi extends Model
{
    protected $table = 'konfirmasi';

    protected $fillable = [
        'id_user', 'angsuran_ke', 'tanggal_bayar', 'jumlah', 'nama_pengirim', 'bank_pengirim', 'catatan', 'file_bukti', 'status', 'alasan_tolak',
        'id_transaksi', 'token', 'diverifikasi_oleh',
    ];

    protected function casts(): array
    {
        return ['tanggal_bayar' => 'date', 'jumlah' => 'decimal:2'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class, 'id_transaksi', 'id_opex');
    }

    /** Staf yang menerima atau menolak konfirmasi. */
    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }
}

class KritikSaran extends Model
{
    protected $table = 'kritik_saran';

    protected $fillable = ['id_user', 'isi', 'status', 'tanggapan', 'ditanggapi_oleh'];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }
}

class Penagihan extends Model
{
    public const CARA = ['WhatsApp', 'Telepon', 'Kunjungan', 'Surat'];

    protected $table = 'penagihan';

    protected $fillable = [
        'id_mitra', 'tanggal', 'cara', 'nomor_surat', 'surat_ke', 'tunggakan', 'telat', 'kolektibilitas',
        'hasil', 'janji_bayar', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'janji_bayar' => 'date', 'tunggakan' => 'decimal:2', 'telat' => 'integer', 'surat_ke' => 'integer'];
    }

    public function setTanggalAttribute(mixed $nilai): void
    {
        $this->attributes['tanggal'] = \Illuminate\Support\Carbon::parse($nilai)->toDateString();
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }

    public function getNoKontrakAttribute(): ?string
    {
        return $this->kontrak?->no_kontrak;
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(BuktiPenagihan::class, 'id_penagihan')->orderBy('id');
    }
}

/** Lampiran bukti penagihan (file di disk privat "penagihan"). */
class BuktiPenagihan extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bukti_penagihan';

    protected $fillable = ['id_penagihan', 'nama_file', 'path', 'mime', 'ukuran', 'diunggah_oleh'];

    protected function casts(): array
    {
        return ['ukuran' => 'integer'];
    }

    public function penagihan(): BelongsTo
    {
        return $this->belongsTo(Penagihan::class, 'id_penagihan');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    public function gambar(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}

class Penyaluran extends Model
{
    protected $table = 'penyaluran_dana';

    protected $fillable = [
        'id_mitra', 'tanggal', 'rekening_sumber', 'atas_nama', 'no_referensi', 'file_bukti', 'keterangan', 'id_transaksi', 'dicatat_oleh',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function setTanggalAttribute(mixed $nilai): void
    {
        $this->attributes['tanggal'] = \Illuminate\Support\Carbon::parse($nilai)->toDateString();
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }

    public function getNoKontrakAttribute(): ?string
    {
        return $this->kontrak?->no_kontrak;
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class, 'id_transaksi', 'id_opex');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'rekening_sumber', 'korek');
    }

    /** PKBL tidak mencatat tanggal penyaluran, jadi data lama dikelompokkan menurut tahun kontraknya. */
    public function getTahunAttribute(): int
    {
        return (int) ($this->tanggal ?? $this->kontrak->tglkontrak)->format('Y');
    }

    public function scopeTahun(Builder $query, int $tahun): Builder
    {
        return $query->join('mitra', 'mitra.id', '=', 'penyaluran_dana.id_mitra')->select('penyaluran_dana.*')
            ->whereRaw('YEAR(COALESCE(penyaluran_dana.tanggal, mitra.tglkontrak)) = ?', [$tahun]);
    }

    /** Data lama (tanpa pencatat) sudah ada di jurnal lama, jadi hanya penyaluran baru yang bisa "belum dijurnal". */
    public function scopeBelumDijurnal(Builder $query): Builder
    {
        return $query->whereNull('id_transaksi')->where('keterangan', '!=', 'Data lama')->orWhere(fn ($q) => $q->whereNull('id_transaksi')->whereNull('keterangan'));
    }

    /** Jumlah dan rekening tujuan dibaca dari tabel mitra, tidak disimpan dua kali. */
    public function getJumlahAttribute(): string
    {
        return (string) ($this->kontrak?->pinjpokok ?? '0.00');
    }

    public function getBankTujuanAttribute(): string
    {
        static $bank = null;
        $kode = trim((string) $this->kontrak?->bankAccount);
        $bank ??= \Illuminate\Support\Facades\DB::table('kodebank')->pluck('bank', 'bankAccount')->all();

        return $kode === '' || $kode === '0' ? '' : trim(preg_replace('/^Bank /i', '', $bank[$kode] ?? $kode));
    }

    public function getNoRekeningTujuanAttribute(): ?string
    {
        return trim((string) $this->kontrak?->noRekBank) ?: null;
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
