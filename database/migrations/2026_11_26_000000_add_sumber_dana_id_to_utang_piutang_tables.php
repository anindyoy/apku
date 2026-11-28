<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom sementara nullable agar data lama bisa dibackfill sebelum wajib.
        Schema::table('utang_piutang', function (Blueprint $table): void {
            $table->foreignId('sumber_dana_id')
                ->nullable()
                ->after('user_id')
                ->constrained('sumber_dana')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('utang_piutang_detail', function (Blueprint $table): void {
            $table->foreignId('sumber_dana_id')
                ->nullable()
                ->after('utang_piutang_id')
                ->constrained('sumber_dana')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        $waktu = now();

        // Backfill metadata saja: isi Sumber Dana default pengguna, tanpa mengubah saldo.
        DB::table('utang_piutang')->orderBy('id')->each(function (object $utang) use ($waktu): void {
            $sumberDanaId = DB::table('sumber_dana')
                ->where('user_id', $utang->user_id)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('id');

            if (! $sumberDanaId) {
                $sumberDanaId = DB::table('sumber_dana')->insertGetId([
                    'user_id' => $utang->user_id,
                    'nama_dompet' => 'Cash',
                    'jenis' => 'tunai',
                    'saldo' => 0,
                    'is_default' => true,
                    'description' => 'Dompet tunai utama',
                    'created_at' => $waktu,
                    'updated_at' => $waktu,
                ]);
            }

            DB::table('utang_piutang')
                ->where('id', $utang->id)
                ->whereNull('sumber_dana_id')
                ->update(['sumber_dana_id' => $sumberDanaId]);

            // Detail mengikuti Sumber Dana induknya (idempoten: hanya jika masih kosong).
            DB::table('utang_piutang_detail')
                ->where('utang_piutang_id', $utang->id)
                ->whereNull('sumber_dana_id')
                ->update(['sumber_dana_id' => $sumberDanaId]);
        });

        Schema::table('utang_piutang', function (Blueprint $table): void {
            $table->foreignId('sumber_dana_id')->nullable(false)->change();
        });

        Schema::table('utang_piutang_detail', function (Blueprint $table): void {
            $table->foreignId('sumber_dana_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('utang_piutang_detail', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sumber_dana_id');
        });

        Schema::table('utang_piutang', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sumber_dana_id');
        });
    }
};
