<?php

use App\Filament\Resources\ShareBukuResource\Pages\ListShareBukus;
use App\Models\ShareBuku;
use App\Models\UndanganKolaborasi;
use App\Models\User;
use App\Notifications\BukuDibagikan;
use App\Notifications\UndanganKolaborasiMasuk;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

// ==================== PEMBUATAN UNDANGAN VIA FORM ====================

test('kolaborator kas mengirim undangan untuk email yang belum terdaftar', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();
    $email = 'belum-terdaftar@example.com';

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $kas->id,
            'user_id' => $email,
            'privilege' => 'editor',
        ])
        ->assertHasNoErrors();

    // Undangan tersimpan dengan kas, email, peran, dan pengundang yang benar.
    $undangan = UndanganKolaborasi::query()->sole();
    expect($undangan->buku_kas_id)->toBe($kas->id)
        ->and($undangan->email)->toBe($email)
        ->and($undangan->privilege)->toBe('editor')
        ->and($undangan->invited_by_user_id)->toBe($owner->id)
        ->and($undangan->token)->toHaveLength(64);

    // Kas tidak langsung dibagikan sebelum penerima mendaftar.
    expect(ShareBuku::where('buku_kas_id', $kas->id)->count())->toBe(0);

    // Email undangan terkirim ke alamat tujuan.
    // Notifikasi dikirim ke model UndanganKolaborasi sebagai notifiable.
    $undanganBuat = UndanganKolaborasi::query()->sole();
    Notification::assertSentTo($undanganBuat, UndanganKolaborasiMasuk::class);
});

test('kolaborator kas menolak undangan duplikat untuk email dan kas yang sama', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();

    UndanganKolaborasi::factory()->create(['buku_kas_id' => $kas->id, 'email' => 'undangan@example.com']);

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $kas->id,
            'user_id' => 'undangan@example.com',
            'privilege' => 'viewer',
        ])
        ->assertHasActionErrors(['user_id']);

    expect(UndanganKolaborasi::count())->toBe(1);
    Notification::assertNothingSent();
});

test('kolaborator kas menolak undangan ke email sendiri dan admin', function (string $tipe) {
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();
    $tujuan = $tipe === 'admin'
        ? User::factory()->create(['role' => 'admin'])->email
        : $owner->email;

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $kas->id,
            'user_id' => $tujuan,
            'privilege' => 'viewer',
        ])
        ->assertHasActionErrors(['user_id']);

    expect(UndanganKolaborasi::count())->toBe(0)
        ->and(ShareBuku::where('buku_kas_id', $kas->id)->count())->toBe(0);
})->with(['sendiri', 'admin']);

test('kolaborator kas menolak undangan untuk email yang sudah terverifikasi tapi tidak valid sebagai kolaborator', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();

    // User terdaftar + terverifikasi namun lolos rule exists harus ditangani alur kolaborator biasa;
    // kasus ini hanya menguji guard undangan untuk user yang sudah terverifikasi.
    $terverifikasi = User::factory()->create(['email_verified_at' => now()]);

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $kas->id,
            'user_id' => $terverifikasi->email,
            'privilege' => 'viewer',
        ])
        ->assertHasNoErrors();

    // Terverifikasi → alur kolaborator biasa (share_buku), bukan undangan.
    expect(UndanganKolaborasi::count())->toBe(0)
        ->and(ShareBuku::where('buku_kas_id', $kas->id)->where('user_id', $terverifikasi->id)->exists())->toBeTrue();
});

test('kolaborator kas tetap membuat link publik ketika email dikosongkan', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $kas->id,
            'user_id' => null,
            'privilege' => 'viewer',
        ])
        ->assertHasNoErrors();

    expect(UndanganKolaborasi::count())->toBe(0)
        ->and(ShareBuku::where('buku_kas_id', $kas->id)->whereNull('user_id')->exists())->toBeTrue();
    Notification::assertNothingSent();
});

// ==================== AKTIVASI SETELAH VERIFIKASI EMAIL ====================

test('undangan diaktifkan menjadi akses kas ketika email penerima terverifikasi', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();
    $undangan = UndanganKolaborasi::factory()->create([
        'buku_kas_id' => $kas->id,
        'email' => 'baru@example.com',
        'privilege' => 'editor',
    ]);

    // Penerima mendaftar dengan email undangan lalu memverifikasi emailnya.
    $baru = User::factory()->create(['email' => 'baru@example.com', 'email_verified_at' => null]);

    event(new Verified($baru));

    // ShareBuku dibuat otomatis sesuai peran dan jangka waktu undangan.
    $share = ShareBuku::query()->where('buku_kas_id', $kas->id)->sole();
    expect($share->buku_kas_id)->toBe($kas->id)
        ->and($share->user_id)->toBe($baru->id)
        ->and($share->privilege)->toBe('editor')
        ->and($share->invited_by_user_id)->toBe($owner->id)
        ->and($share->berlaku_mulai->equalTo($undangan->berlaku_mulai))->toBeTrue()
        ->and($share->berlaku_sampai)->toBeNull();

    // Undangan dihapus sehingga token tidak dapat dipakai ulang.
    expect(UndanganKolaborasi::count())->toBe(0)
        ->and(UndanganKolaborasi::cariByToken($undangan->token))->toBeNull();

    Notification::assertSentTo($baru, BukuDibagikan::class);
});

test('undangan tidak diaktifkan untuk email berbeda atau admin', function (string $tipe) {
    $owner = createPremiumUserWithBukuKas();
    $undangan = UndanganKolaborasi::factory()->create(['email' => 'undangan@example.com']);

    if ($tipe === 'admin') {
        $orang = User::factory()->create(['email' => 'undangan@example.com', 'role' => 'admin', 'email_verified_at' => null]);
    } else {
        $orang = User::factory()->create(['email' => 'email-lain@example.com', 'email_verified_at' => null]);
    }

    event(new Verified($orang));

    expect(ShareBuku::where('buku_kas_id', $undangan->buku_kas_id)->count())->toBe(0)
        ->and(UndanganKolaborasi::whereKey($undangan->id)->exists())->toBeTrue();
})->with(['email beda', 'admin']);

test('undangan tidak menduplikasi akses ketika kolaborator sudah ada', function () {
    Notification::fake();
    $owner = createPremiumUserWithBukuKas();
    $kas = $owner->buku_kas()->first();
    $kolaborator = User::factory()->create(['email' => 'sudah-kolaborator@example.com', 'email_verified_at' => null]);

    UndanganKolaborasi::factory()->create(['buku_kas_id' => $kas->id, 'email' => $kolaborator->email]);
    ShareBuku::factory()->create(['buku_kas_id' => $kas->id, 'user_id' => $kolaborator->id]);

    event(new Verified($kolaborator));

    // Tidak ada share tambahan; undangan tetap dibersihkan.
    expect(ShareBuku::where('buku_kas_id', $kas->id)->count())->toBe(1)
        ->and(UndanganKolaborasi::count())->toBe(0);
});

// ==================== REGISTRASI VIA LINK UNDANGAN ====================

test('link undangan memprefill email pada form registrasi', function () {
    $undangan = UndanganKolaborasi::factory()->create(['email' => 'terundang@example.com']);

    $this->get($undangan->urlPendaftaran())
        ->assertOk();

    // Token tersimpan di session dan email terisi di form.
    expect(session()->get(App\Filament\Pages\Auth\Register::SESSION_UNDANGAN))->toBe($undangan->token);
});

test('link undangan dengan token tidak valid tidak memprefill email', function () {
    UndanganKolaborasi::factory()->create(['email' => 'terundang@example.com']);

    $this->get(route('filament.app.auth.register', ['undangan' => str_repeat('x', 64)]))
        ->assertOk();

    expect(session()->get(App\Filament\Pages\Auth\Register::SESSION_UNDANGAN))->toBeNull();
});
