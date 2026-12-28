<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Kolom tanggal tabel PKBL tidak boleh kosong: tanggal kosong disimpan 0000-00-00 dan dibaca sebagai null. */
class TanggalLama implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value && (string) $value >= '1900-01-01' ? Carbon::parse($value)->startOfDay() : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return $value ? Carbon::parse($value)->toDateString() : '0000-00-00';
    }
}
