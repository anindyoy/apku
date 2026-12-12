<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardCache
{
    private const DEPENDENCIES = [
        'kas' => ['buku_kas', 'tabungan_emas', 'users'],
        // Bagian kas kolaborasi pada dashboard; bergantung pada akses kolaborasi pengguna.
        'kas-kolaborasi' => ['buku_kas', 'tabungan_emas', 'share_buku', 'users'],
        // Tabel dompet sudah bernama sumber_dana; alias dipertahankan untuk kompatibilitas cache lama.
        'dompet' => ['sumber_dana'],
        'utang' => ['utang_piutang', 'utang_piutang_detail'],
        'piutang' => ['utang_piutang', 'utang_piutang_detail'],
        // Trial memengaruhi status langganan pada dashboard user dan statistik admin.
        'langganan' => ['users', 'langganans', 'trial_premium'],
        'settings' => ['users'],
        'pemeriksaan-saldo' => ['buku_kas', 'sumber_dana', 'utang_piutang', 'utang_piutang_detail', 'users'],
        'transaksi' => ['transaksi', 'users', 'buku_kas', 'sumber_dana', 'kategori', 'share_buku'],
        'admin' => ['users', 'langganans', 'trial_premium'],
    ];

    public static function remember(string $section, int $userId, Closure $load): mixed
    {
        // Data dalam transaksi belum boleh dibagikan kepada request lain.
        if (DB::transactionLevel() > 0) {
            return $load();
        }

        $versions = [];
        foreach (self::DEPENDENCIES[$section] as $table) {
            $versions[] = self::tableVersion($table);
        }

        // Tanggal membatasi cache status langganan saat berganti hari.
        $key = 'dashboard:'.$userId.':'.$section.':'.today()->toDateString().':'.hash('sha256', implode('|', $versions));

        return Cache::remember($key, now()->addMinutes(30), $load);
    }

    public static function tableVersion(string $table): string
    {
        $key = 'dashboard:version:'.$table;
        Cache::add($key, (string) Str::uuid());

        return Cache::get($key);
    }

    public static function invalidateWrite(QueryExecuted $event): void
    {
        // Pantau penulisan langsung juga karena service saldo memakai withoutEvents dan bulk update.
        if (! preg_match('/^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+from|truncate(?:\s+table)?)\s+[`"]?([a-z_]+)/i', $event->sql, $match)) {
            return;
        }
        $table = strtolower($match[1]);
        if (! in_array($table, array_merge(...array_values(self::DEPENDENCIES)), true)) {
            return;
        }

        $invalidate = static fn () => Cache::forever('dashboard:version:'.$table, (string) Str::uuid());
        $invalidate();
        if ($event->connection->transactionLevel() > 0) {
            // Invalidasi ulang setelah commit menutup celah pembacaan data lama selama transaksi.
            $event->connection->afterCommit($invalidate);
        }
    }
}
