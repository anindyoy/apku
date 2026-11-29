<?php

use App\Services\UtangPiutangTransaksiService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom ditambahkan sekali agar migration dapat dijalankan ulang untuk backfill.
        if (! Schema::hasColumn('transaksi', 'utang_piutang_detail_id')) {
            Schema::table('transaksi', function (Blueprint $table): void {
                $table->foreignId('utang_piutang_detail_id')
                    ->nullable()
                    ->after('audit_saldo_dompet_detail_id')
                    ->constrained('utang_piutang_detail')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();

                $table->unique('utang_piutang_detail_id', 'transaksi_utang_piutang_detail_id_unique');
            });
        }

        // Backfill representasi data lama tanpa mengubah saldo (pengaruhi_saldo = false).
        app(UtangPiutangTransaksiService::class)->backfill();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('transaksi', 'utang_piutang_detail_id')) {
            return;
        }

        Schema::table('transaksi', function (Blueprint $table): void {
            $table->dropForeign(['utang_piutang_detail_id']);
            $table->dropUnique('transaksi_utang_piutang_detail_id_unique');
            $table->dropColumn('utang_piutang_detail_id');
        });
    }
};
