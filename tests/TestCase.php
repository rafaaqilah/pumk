<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** Tes memakai SQLite di memori (lihat phpunit.xml), bukan database perusahaan. Fungsi MySQL yang dipakai aplikasi disediakan di sini. */
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'sqlite') {
            $this->fail('Tes hanya boleh dijalankan di database pengujian (SQLite).');
        }
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('DATEDIFF', fn ($a, $b) => $a && $b ? (int) Carbon::parse($b)->startOfDay()->diffInDays(Carbon::parse($a)->startOfDay(), false) : null, 2);
        $pdo->sqliteCreateFunction('YEAR', fn ($t) => $t ? (int) substr((string) $t, 0, 4) : null, 1);
        $pdo->sqliteCreateFunction('MONTH', fn ($t) => $t ? (int) substr((string) $t, 5, 2) : null, 1);
    }
}
