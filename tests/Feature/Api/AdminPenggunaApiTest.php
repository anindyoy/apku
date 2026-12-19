<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

// Helper lokal file: buat admin dengan token API bila belum tersedia.
if (! function_exists('adminDenganTokenPengguna')) {
    function adminDenganTokenPengguna(): array
    {
        Cache::flush();
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $token = $admin->createToken('api', ['admin-dashboard']);

        return [$admin, $token->plainTextToken];
    }
}

test('endpoint daftar pengguna menolak permintaan tanpa bearer token', function () {
    $this->getJson('/api/admin/pengguna')
        ->assertUnauthorized();
});

test('endpoint daftar pengguna menolak pengguna non-admin dengan token valid', function () {
    $user = User::factory()->create([
        'role' => 'reguler',
        'email_verified_at' => now(),
    ]);
    $token = $user->createToken('api', ['admin-dashboard']);

    $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
        ->getJson('/api/admin/pengguna')
        ->assertForbidden();
});

test('endpoint daftar pengguna mengembalikan hanya atribut id registered verified last login', function () {
    [$admin, $plainToken] = adminDenganTokenPengguna();

    $waktuDaftar = now()->subDays(3);
    $waktuVerifikasi = now()->subDays(2);
    $waktuLogin = now()->subHours(2);

    $target = User::factory()->create([
        'role' => 'reguler',
        'email_verified_at' => $waktuVerifikasi,
        'last_login_at' => $waktuLogin,
        'masa_aktif' => today()->addMonth(),
        'created_at' => $waktuDaftar,
        'updated_at' => $waktuDaftar,
    ]);

    $json = $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson('/api/admin/pengguna')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                ['id', 'registered_at', 'verified_at', 'last_login_at', 'masa_aktif'],
            ],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ])
        ->json('data');

    // Hanya empat atribut yang boleh tampil; atribut lain tidak boleh bocor.
    expect(array_keys($json[0]))->toBe(['id', 'registered_at', 'verified_at', 'last_login_at', 'masa_aktif']);

    // Kolom datetime DB tanpa mikrodetik, jadi perbandingan dilakukan pada detik.
    $detik = fn ($iso) => substr($iso, 0, 19);
    $baris = collect($json)->firstWhere('id', $target->id);
    expect($baris)->not->toBeNull()
        ->and($detik($baris['registered_at']))->toBe($detik($waktuDaftar->toISOString()))
        ->and($detik($baris['verified_at']))->toBe($detik($waktuVerifikasi->toISOString()))
        ->and($detik($baris['last_login_at']))->toBe($detik($waktuLogin->toISOString()))
        ->and($baris['masa_aktif'])->toBe(today()->addMonth()->toDateString());
});

test('endpoint daftar pengguna mengurutkan hasil berdasarkan id desc', function () {
    [$admin, $plainToken] = adminDenganTokenPengguna();

    // Tiga pengguna dibuat berurutan; id bertambah seiring urutan pembuatan.
    $a = User::factory()->create(['role' => 'reguler']);
    $b = User::factory()->create(['role' => 'reguler']);
    $c = User::factory()->create(['role' => 'reguler']);

    $json = $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson('/api/admin/pengguna')
        ->assertOk()
        ->json('data');

    $ids = collect($json)->pluck('id')->all();
    $posisi = fn ($model) => array_search($model->id, $ids, true);

    // Relatif terhadap id lain yang dibuat test ini, tidak tergantung DB bersama paralel.
    expect($posisi($c))->toBeLessThan($posisi($b))
        ->and($posisi($b))->toBeLessThan($posisi($a));
});

test('endpoint daftar pengguna mendukung paginasi via parameter per page', function () {
    [$admin, $plainToken] = adminDenganTokenPengguna();

    User::factory()->count(3)->create(['role' => 'reguler']);

    $json = $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson('/api/admin/pengguna?per_page=2&page=1')
        ->assertOk()
        ->json();

    expect(count($json['data']))->toBe(2)
        ->and($json['meta']['per_page'])->toBe(2)
        ->and($json['meta']['current_page'])->toBe(1);
});
