<?php

namespace Database\Factories;

use App\Models\BukuKas;
use App\Models\UndanganKolaborasi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UndanganKolaborasi>
 */
class UndanganKolaborasiFactory extends Factory
{
    public function definition(): array
    {
        return [
            'buku_kas_id' => BukuKas::factory(),
            'invited_by_user_id' => fn (array $attributes) => BukuKas::withoutGlobalScopes()->find($attributes['buku_kas_id'])?->user_id,
            'email' => fake()->unique()->safeEmail(),
            'privilege' => 'viewer',
            'berlaku_mulai' => now(),
            'berlaku_sampai' => null,
        ];
    }
}
