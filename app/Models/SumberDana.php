<?php

namespace App\Models;

use App\Enums\JenisSumberDana;
use App\Models\Concerns\MembersihkanCacheOpsiSelect;
use App\Models\Scopes\UserScope;
use Database\Factories\SumberDanaFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[ScopedBy([UserScope::class])]
class SumberDana extends Model
{
    /** @use HasFactory<SumberDanaFactory> */
    use HasFactory, MembersihkanCacheOpsiSelect, SoftDeletes, LogsActivity;

    // Mencatat seluruh atribut yang berubah ke activity log.
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
    }

    protected $table = 'sumber_dana';

    protected $guarded = [];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'jenis' => JenisSumberDana::class,
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('order', function (Builder $builder): void {
            $builder->orderByDesc('is_default')
                ->orderBy('nama_dompet');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function transaksi()
    {
        return $this->hasMany(Transaksi::class);
    }

    public function detailAuditSaldo()
    {
        return $this->hasMany(AuditSaldoDompetDetail::class, 'sumber_dana_id');
    }

    public function getJenisLabelAttribute(): string
    {
        return $this->jenis?->label() ?? JenisSumberDana::Tunai->label();
    }

    public function mendukungHitungUang(): bool
    {
        return $this->jenis?->mendukungHitungUang() ?? false;
    }

    protected function cacheOpsiSelectEntitas(): string
    {
        return 'sumber_dana';
    }
}
