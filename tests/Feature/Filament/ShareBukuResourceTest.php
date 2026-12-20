<?php

use App\Filament\Resources\ShareBukuResource;
use App\Filament\Resources\ShareBukuResource\Pages\ListShareBukus;
use App\Models\ShareBuku;
use App\Models\User;
use App\Notifications\BukuDibagikan;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('share buku menampilkan kartu responsif beserta informasi dan aksi kolaborator', function () {
    $owner = createRegularUserWithBukuKas();
    $kas = $owner->buku_kas()->first();
    $member = User::factory()->create();
    $private = ShareBuku::factory()->create([
        'buku_kas_id' => $kas->id, 'user_id' => $member->id,
        'privilege' => 'editor', 'berlaku_mulai' => today()->subDay(), 'berlaku_sampai' => null,
    ]);
    $public = ShareBuku::factory()->create([
        'buku_kas_id' => $kas->id, 'user_id' => null,
        'privilege' => 'viewer', 'berlaku_mulai' => today()->addDay(), 'berlaku_sampai' => today()->addDays(3),
    ]);

    $component = Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$private, $public])
        ->assertTableActionVisible('edit', $private)
        ->assertTableActionVisible('delete', $private)
        ->assertTableActionHidden('salinLinkPublik', $private)
        ->assertTableActionVisible('salinLinkPublik', $public);

    expect($component->instance()->getTable()->getContentGrid())->toBe(['default' => 1, 'md' => 2, 'xl' => 3]);
    $document = new DOMDocument;
    @$document->loadHTML($component->html());
    $xpath = new DOMXPath($document);
    $cards = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " fi-ta-record ")]');
    expect($cards)->toHaveCount(2);
    $text = $document->textContent;
    expect($text)->toContain($kas->nama_buku, $member->name, $member->email, 'Publik', 'editor', 'viewer', 'Aktif', 'Terjadwal', 'Mulai:', 'Berlaku hingga:', 'Berlaku hingga: -');
    $component->searchTable('kas-tidak-ditemukan')->assertCanNotSeeTableRecords([$private, $public]);
});

test('share buku hanya mengizinkan pembuatan selama premium aktif', function (?int $days, string $role, bool $allowed) {
    $user = User::factory()->create([
        'role' => $role,
        'masa_aktif' => $days === null ? null : today()->addDays($days),
    ]);

    expect($user->can('create', ShareBuku::class))->toBe($allowed);
})->with([
    'reguler' => [null, 'reguler', false],
    'premium kedaluwarsa' => [-1, 'reguler', false],
    'premium berakhir hari ini' => [0, 'reguler', true],
    'premium aktif' => [30, 'reguler', true],
    'admin' => [30, 'admin', false],
]);

test('share buku menolak aksi tambah akun tanpa premium aktif', function (?int $days, bool $public) {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $user->update(['masa_aktif' => $days === null ? null : today()->addDays($days)]);
    $member = User::factory()->create();
    $kas = $user->buku_kas()->first();

    Livewire::actingAs($user)->test(ListShareBukus::class)
        ->assertActionHidden('create')
        ->call('mountAction', 'create', [], ['data' => [
            'buku_kas_id' => $kas->id,
            'user_id' => $public ? null : $member->email,
            'privilege' => 'viewer',
        ]])
        ->assertActionNotMounted();

    $this->assertDatabaseMissing('share_buku', ['buku_kas_id' => $kas->id]);
    Notification::assertNothingSent();
})->with([null, -1])->with([true, false]);

test('share buku resource menggunakan label kolaborator kas', function () {
    expect(ShareBukuResource::getNavigationLabel())->toBe('Kolaborator Kas')
        ->and(ShareBukuResource::getModelLabel())->toBe('Kolaborator Kas')
        ->and(ShareBukuResource::getPluralModelLabel())->toBe('Kolaborator Kas');
})->group('filament', 'share-buku', 'label-kolaborator-kas');

test('share buku resource menggunakan url kolaborator kas', function () {
    $user = createRegularUserWithBukuKas();
    $url = ShareBukuResource::getUrl();

    expect(parse_url($url, PHP_URL_PATH))->toBe('/app/pengaturan/kolaborator-kas');
    $this->actingAs($user)->get($url)->assertOk();
    $this->get('/app/kolaborator-buku')->assertNotFound();
})->group('filament', 'share-buku');

// ==================== SHARE BUKU RESOURCE ====================

test('share buku resource dapat menampilkan halaman list', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    $otherUser = User::factory()->create();

    ShareBuku::factory()->create([
        'buku_kas_id' => $bukuKas->id,
        'user_id' => $otherUser->id,
        'privilege' => 'editor',
    ]);

    Livewire::actingAs($user)
        ->test(ListShareBukus::class)
        ->assertSuccessful();
})
    ->group('filament', 'share-buku');

test('share buku resource dapat membuat share baru melalui modal', function () {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    $otherUser = User::factory()->create();

    Livewire::actingAs($user)
        ->test(ListShareBukus::class)
        ->assertSuccessful()
        ->assertActionExists('create', fn ($action): bool => $action->getUrl() === null)
        ->callAction('create', data: [
            'buku_kas_id' => $bukuKas->id,
            'user_id' => $otherUser->email,
            'privilege' => 'viewer',
        ])
        ->assertHasNoErrors();

    $this->assertDatabaseHas('share_buku', [
        'buku_kas_id' => $bukuKas->id,
        'user_id' => $otherUser->id,
        'privilege' => 'viewer',
        'invited_by_user_id' => $user->id,
    ]);
    Notification::assertSentTo($otherUser, BukuDibagikan::class);
})
    ->group('filament', 'share-buku');

test('share buku resource menolak duplikat melalui modal', function () {
    $user = createRegularUserWithBukuKas();
    $share = ShareBuku::factory()->create(['buku_kas_id' => $user->buku_kas()->first()->id]);

    Livewire::actingAs($user)
        ->test(ListShareBukus::class)
        ->callAction('create', data: [
            'buku_kas_id' => $share->buku_kas_id,
            'user_id' => $share->user->email,
            'privilege' => 'viewer',
        ])
        ->assertHasActionErrors(['user_id']);

    expect(ShareBuku::where('buku_kas_id', $share->buku_kas_id)->where('user_id', $share->user_id)->count())->toBe(1);
});

test('share buku resource dapat mencabut akses melalui modal', function () {
    $user = createRegularUserWithBukuKas();
    $user->update(['masa_aktif' => null]);
    $share = ShareBuku::factory()->create(['buku_kas_id' => $user->buku_kas()->first()->id]);

    Livewire::actingAs($user)
        ->test(ListShareBukus::class)
        ->callTableAction('delete', $share)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('share_buku', ['id' => $share->id]);
});

test('share buku email menggunakan input teks dan status sesuai pendaftaran', function () {
    $owner = createRegularUserWithBukuKas();
    $member = User::factory()->create();
    $unrelated = User::factory()->create();

    $component = Livewire::actingAs($owner)->test(ListShareBukus::class)->mountAction('create');
    $component->assertFormFieldExists('user_id', function ($field): bool {
        return $field instanceof TextInput && $field->getHint() === null;
    });
    expect($component->html())->not->toContain($member->email, $unrelated->email);

    $component->fillForm(['user_id' => $member->email])
        ->assertFormFieldExists('user_id', fn ($field): bool => $field->getHint() === 'Email sudah terdaftar di aplikasi.' && $field->getHintColor() === 'success');
    $component->fillForm(['user_id' => 'belum-terdaftar@example.com'])
        ->assertFormFieldExists('user_id', fn ($field): bool => $field->getHint() === 'Email belum terdaftar — akan dikirim undangan pendaftaran.' && $field->getHintColor() === 'warning');
});

test('share buku email menolak email yang tidak dapat menjadi kolaborator', function (string $type) {
    $owner = createPremiumUserWithBukuKas();
    $email = match ($type) {
        'format salah' => 'bukan-email',
        'sendiri' => $owner->email,
        'admin' => User::factory()->create(['role' => 'admin'])->email,
        'belum verifikasi' => User::factory()->create(['email_verified_at' => null])->email,
    };
    $kas = $owner->buku_kas()->first();

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->callAction('create', data: ['buku_kas_id' => $kas->id, 'user_id' => $email, 'privilege' => 'viewer'])
        ->assertHasActionErrors(['user_id']);

    // Email belum terdaftar kini sah sebagai undangan; kasus tersebut diuji di UndanganKolaborasiTest.
    $this->assertDatabaseMissing('share_buku', ['buku_kas_id' => $kas->id]);
    $this->assertDatabaseCount('undangan_kolaborasi', 0);
})->with(['format salah', 'sendiri', 'admin', 'belum verifikasi']);

test('share buku email pada modal edit tetap milik kolaborator semula', function () {
    $owner = createRegularUserWithBukuKas();
    $owner->update(['masa_aktif' => today()->subDay()]);
    $member = User::factory()->create();
    $other = User::factory()->create();
    $share = ShareBuku::factory()->create(['buku_kas_id' => $owner->buku_kas()->first()->id, 'user_id' => $member->id]);

    Livewire::actingAs($owner)->test(ListShareBukus::class)
        ->mountTableAction('edit', $share)
        ->assertFormFieldExists('user_id', fn ($field): bool => $field->isDisabled() && $field->getState() === $member->email)
        ->fillForm(['user_id' => $other->email, 'privilege' => 'editor'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($share->fresh()->user_id)->toBe($member->id);
});

test('share buku tanggal akses menggunakan input tanggal pada modal tambah dan edit', function () {
    Notification::fake();
    $owner = createRegularUserWithBukuKas();
    $member = User::factory()->create();
    $kas = $owner->buku_kas()->first();
    $mulai = today()->addDay()->toDateString();
    $akhir = today()->addDays(3)->toDateString();

    $component = Livewire::actingAs($owner)->test(ListShareBukus::class)->mountAction('create');
    foreach (['berlaku_mulai', 'berlaku_sampai'] as $name) {
        $component->assertFormFieldExists($name, fn ($field): bool => $field instanceof DatePicker && ! $field->hasTime());
    }
    $component->fillForm([
        'buku_kas_id' => $kas->id,
        'user_id' => $member->email,
        'privilege' => 'viewer',
        'berlaku_mulai' => $mulai,
        'berlaku_sampai' => $mulai,
    ])->callMountedAction()->assertHasActionErrors(['berlaku_sampai']);
    $component->fillForm(['berlaku_sampai' => $akhir])->callMountedAction()->assertHasNoActionErrors();

    $share = ShareBuku::where('buku_kas_id', $kas->id)->where('user_id', $member->id)->sole();
    expect($share->berlaku_mulai->format('Y-m-d H:i:s'))->toBe($mulai.' 00:00:00')
        ->and($share->berlaku_sampai->format('Y-m-d H:i:s'))->toBe($akhir.' 00:00:00');

    $component->mountTableAction('edit', $share)
        ->assertFormFieldExists('berlaku_mulai', fn ($field): bool => $field->getState() === $mulai && ! $field->hasTime())
        ->assertFormFieldExists('berlaku_sampai', fn ($field): bool => $field->getState() === $akhir && ! $field->hasTime())
        ->fillForm(['berlaku_sampai' => null])
        ->callMountedAction()->assertHasNoActionErrors();
    expect($share->fresh()->berlaku_sampai)->toBeNull();
});
