<?php

namespace App\Support;

/**
 * Penerjemah wilayah: tabel mitra menyimpan "KODYA BANDUNG" dan kode provinsi "32",
 * layar menampilkan "Kota Bandung" dan "Jawa Barat".
 */
class Wilayah
{
    private const KODE = ['DKI Jakarta' => '31', 'Jawa Barat' => '32', 'Jawa Tengah' => '33', 'Jawa Timur' => '35', 'Banten' => '36'];

    public static function kabupaten(?string $lokasi): string
    {
        $teks = strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $lokasi)));
        if ($teks === 'DKI JAYA' || $teks === 'DKI JAKARTA') {
            return 'DKI Jakarta';
        }

        return mb_convert_case(strtolower(preg_replace('/^KODYA /', 'KOTA ', $teks)), MB_CASE_TITLE);
    }

    public static function lokasi(string $kabupaten): string
    {
        return $kabupaten === 'DKI Jakarta' ? 'DKI JAYA' : strtoupper(preg_replace('/^Kota /i', 'Kodya ', trim($kabupaten)));
    }

    /** Provinsi dibaca dari kabupaten, karena kode provinsi sebagian data lama terpotong (2, 3, 28). */
    public static function provinsi(string $kabupaten, ?string $kode = null): string
    {
        static $peta = null;
        $peta ??= collect(config('tjsl.wilayah'))->flatMap(fn ($daftar, $prov) => array_fill_keys($daftar, $prov))->all();

        return $peta[$kabupaten] ?? (array_search(trim((string) $kode), self::KODE, true) ?: '');
    }

    public static function kode(string $provinsi): string
    {
        return self::KODE[$provinsi] ?? $provinsi;
    }

    /** @return array<int, string> semua nilai lokasiUsaha dalam satu provinsi */
    public static function lokasiProvinsi(string $provinsi): array
    {
        return array_map(self::lokasi(...), config('tjsl.wilayah')[$provinsi] ?? []);
    }
}
