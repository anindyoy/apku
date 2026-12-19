<?php

use App\Models\User;
use App\Services\DashboardCache;
use Illuminate\Support\Facades\Cache;

// Helper lokal file: buat user admin beserta token API-nya.
if (! function_exists('adminDenganToken')) {
    function adminDenganToken(array $atribut = []): array
    {
        $admin = User::factory()->create(array_merge([
            'role' => 'admin',
            'email_verified_at' => now(),
        ], $atribut));

        $token = $admin->createToken('api', ['admin-dashboard']);

        return [$admin, $token->plainTextToken];
    }
}

test('endpoint dashboard admin menolak permintaan tanpa bearer token', function () {
    $this->getJson('/api/admin/dashboard')
        ->assertUnauthorized();
});

test('permintaan tanpa header accept tetap menerima JSON 401 alih-alih redirect login', function () {
    // Simulasi curl tanpa Accept: application/json.
    $this->get('/api/admin/dashboard')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json');
});

test('endpoint dashboard admin menolak token tanpa ability admin-dashboard', function () {
    [$admin] = adminDenganToken();
    $token = $admin->createToken('api-tanpa-ability', ['ability-lain']);

    $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
        ->getJson('/api/admin/dashboard')
        ->assertForbidden();
});

test('endpoint dashboard admin menolak pengguna non-admin dengan token valid', function () {
    $user = User::factory()->create([
        'role' => 'reguler',
        'email_verified_at' => now(),
    ]);
    $token = $user->createToken('api', ['admin-dashboard']);

    $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
        ->getJson('/api/admin/dashboard')
        ->assertForbidden();
});

test('endpoint dashboard admin mengembalikan ringkasan statistik untuk admin', function () {
    Cache::flush();
    [$admin, $plainToken] = adminDenganToken();

    $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'pengguna',
                'premium_aktif',
                'menunggu_verifikasi',
                'trial_aktif',
                'total_trial',
            ],
        ]);
});

test('endpoint dashboard admin mengembalikan angka statistik berupa integer', function () {
    Cache::flush();
    [, $plainToken] = adminDenganToken();

    // Angka agregat tidak di-assert absolut karena parallel test berbagi DB yang sama;
    // cukup pastikan seluruh statistik berupa integer yang valid.
    $data = $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->json('data');

    foreach ($data as $nilai) {
        expect($nilai)->toBeInt();
    }
});
