<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel undangan kolaborasi kas untuk email yang belum terdaftar.
// Baris dihapus begitu penerima mendaftar dan memverifikasi email, lalu akses dibuat di share_buku.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undangan_kolaborasi', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('buku_kas_id')
                ->constrained('buku_kas')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')
                ->nullable()
                ->constrained('users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            // Email tujuan undangan; dinormalisasi huruf kecil saat disimpan.
            $table->string('email');
            $table->enum('privilege', ['editor', 'viewer']);
            // Token acak untuk link pendaftaran undangan.
            $table->string('token', 64)->unique();
            $table->dateTime('berlaku_mulai')->nullable();
            $table->dateTime('berlaku_sampai')->nullable();
            $table->timestamps();

            // Satu email hanya boleh diundang sekali untuk kas yang sama.
            $table->unique(['buku_kas_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undangan_kolaborasi');
    }
};
