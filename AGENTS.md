# Aturan Proyek

Aturan berikut berlaku untuk seluruh pekerjaan di folder proyek ini dan semua subfoldernya.

## Acuan Fitur Aplikasi

- Baca dan gunakan [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md) sebagai acuan untuk memahami fitur, alur pengguna, hak akses, dan cakupan aplikasi yang tersedia.
- Jika suatu perubahan menambah, mengubah, menonaktifkan, atau menghapus fitur aplikasi, perbarui [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md) agar tetap sesuai dengan implementasi terbaru.
- Setiap perubahan skema database (migrasi baru, perubahan kolom, indeks, foreign key, maupun trigger pada [`database/migrations`](database/migrations)) wajib disertai pembaruan bagian Skema database di [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md) dalam pekerjaan yang sama, tanpa menunggu permintaan terpisah dari pengguna.
- Jika terdapat perbedaan antara rangkuman fitur dan implementasi, source code serta test yang berlaku menjadi sumber kebenaran; sesuaikan rangkuman fitur dalam pekerjaan yang sama.

## Pemeliharaan Tutorial Pengguna

- Setiap penambahan, perubahan, penonaktifan, atau penghapusan fitur yang dapat diakses pengguna non-admin wajib disertai pembaruan [`resources/content/tutorial.json`](resources/content/tutorial.json) dalam pekerjaan yang sama, tanpa menunggu permintaan terpisah dari pengguna.
- Baca tutorial yang berkaitan sebelum mengubah fitur. Sesuaikan langkah penggunaan, nama menu atau tombol, contoh, batasan, dan catatan hak akses dengan implementasi terbaru, termasuk perbedaan akun Reguler, Premium, serta akses kas bersama.
- Tambahkan topik untuk fitur baru yang belum tercakup. Untuk fitur yang dinonaktifkan atau dihapus, perbarui atau hapus petunjuk terkait agar tutorial tidak mengarahkan pengguna ke aksi yang tidak tersedia. Fitur khusus admin tidak dimasukkan ke tutorial publik.
- Pertahankan struktur JSON dan penyajian tutorial yang terformat. Jika struktur atau jumlah topik berubah, sesuaikan tampilan, test tutorial, dan keterangan terkait di [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md). Jalankan test tutorial yang terdampak menggunakan filter sesuai aturan Testing.
- Source code dan test yang berlaku menjadi sumber kebenaran. Pembaruan tutorial merupakan bagian dari penyelesaian fitur, bukan pekerjaan lanjutan yang ditunda.

## Mempertimbangkan Pembaruan Rangkuman Fitur

- Untuk setiap fitur yang baru dibuat atau dikembangkan, pertimbangkan apakah perubahan tersebut memengaruhi cakupan, alur pengguna, hak akses, atau perilaku yang dirangkum di [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md). Jika ya, perbarui file tersebut dalam pekerjaan yang sama agar rangkuman tetap sesuai implementasi terbaru.
- Jika perubahan fitur berdampak pada penjelasan yang ditujukan pengguna akhir (fitur utama, batasan paket Reguler/Premium, harga, atau alur mulai menggunakan), pertimbangkan juga pembaruan [`RINGKASAN_FITUR_APKU.md`](RINGKASAN_FITUR_APKU.md) dalam pekerjaan yang sama agar ringkasan pengguna tetap sesuai implementasi terbaru.
- Pertimbangan ini melengkapi aturan pada bagian Acuan Fitur Aplikasi: perubahan yang menambah, mengubah, menonaktifkan, atau menghapus fitur tetap wajib memperbarui [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md), sedangkan perubahan teknis murni (refaktor, perbaikan bug tanpa perubahan perilaku, perubahan struktur test) tidak memerlukannya.

## Klarifikasi Prompt

- Jika prompt pengguna belum memuat konteks yang diperlukan untuk memberikan jawaban atau menjalankan tugas secara akurat, ajukan pertanyaan klarifikasi kepada pengguna sebelum melanjutkan. Pertanyaan harus spesifik pada informasi yang masih kurang dan relevan dengan tugas.

## Testing

- Setiap kode yang baru dibuat atau dimodifikasi harus diuji secara terprogram (programmatic test). Jalankan satu kali setelah seluruh perubahan kode dalam satu tugas selesai, bukan setelah setiap edit kecil.
- Sebisa mungkin, setelah melakukan perubahan, jalankan hanya testing pada alur terkait (nama test, fungsi, atau perilaku spesifik yang relevan).
- Jangan menjalankan perintah testing dengan filter lebih dari satu file test. Filter harus spesifik dan terfokus pada satu file test terkait.
- Jika test gagal, perbaiki penyebabnya lalu jalankan ulang hanya test yang gagal dan alur yang langsung terdampak. Jangan mengulang test yang sudah lulus jika tidak ada perubahan lanjutan yang memengaruhinya.
- Perubahan dokumentasi saja tidak memerlukan test kode, kecuali pembaruan tutorial pengguna yang menurut aturan Pemeliharaan Tutorial wajib diuji dengan test tutorial terkait. Tugas yang tidak mengubah kode tidak perlu menjalankan test kecuali diminta pengguna.
- Jangan menjalankan full test suite di lokal, misalnya `php artisan test` tanpa filter atau flag dan `npm test` tanpa filter. Full suite dijalankan di GitHub Actions atau CI, bukan di mesin lokal.
- Perintah `php artisan test` di lokal wajib selalu memakai kombinasi `--filter` dan `--parallel`, misalnya `php artisan test --filter="NamaTestTerkait" --parallel`. Jangan menjalankannya tanpa `--parallel`, jangan menjalankan filter yang mencakup lebih dari satu file test, dan jangan memakai `--tia` untuk run terfilter karena TIA tidak berlaku pada partial run.
- Jika tidak ada filter yang dapat ditentukan, jangan jalankan `php artisan test` di lokal sama sekali. Full test suite hanya dijalankan di GitHub Actions.
- Hindari penggunaan helper assertSee pada testing, karena kalau eror sulit dicek masalahnya.
- Class seeder pada [`database/seeders`](database/seeders) dikecualikan dari kewajiban testing; jangan membuat file test khusus seeder dan jangan menjalankan testing untuk class seeder.

## Pola Penulisan Test (Pest)

Aturan di bagian ini melengkapi aturan Testing di atas. Jika ada perbedaan, aturan Testing (khususnya cara menjalankan test) yang berlaku. Tujuan merapikan test adalah keterbacaan dan kemudahan navigasi, bukan sekadar mengurangi jumlah baris.

### Struktur file

- Satu file test mencakup satu topik perilaku, ditempatkan di `tests/Feature/<Domain>/<Topik>Test.php`. Nama file menyebut topiknya (misalnya `HapusDompetTest`), bukan hanya nama domain.
- Batas wajar sekitar 12 test atau 200 baris per file. Jika lebih, pecah per topik.
- Pilih nama file yang tidak menjadi bagian (substring) dari nama file test lain, karena `--filter` mencocokkan sebagian nama dan bisa ikut menjalankan file lain, yang melanggar aturan satu file per filter.
- Saat memecah file, jumlah test tidak boleh berkurang. Hitung `grep -c "^test(" <file>` sebelum dan sesudah, dan sebutkan jika jumlahnya bertambah karena satu test dipecah.
- Perubahan murni pada struktur test tidak mengubah fitur, jadi tidak perlu memperbarui [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md) maupun [`tutorial.json`](resources/content/tutorial.json).

### Helper dan fixture

- Semua helper test berada di direktori `tests/Helpers`, satu file per domain dengan nama yang sama dengan folder test-nya (misalnya `tests/Helpers/Filament.php` untuk `tests/Feature/Filament`, `tests/Helpers/Dompet.php` untuk `tests/Feature/Dompet`). File di direktori ini di-load otomatis oleh Pest, jadi tidak perlu `require_once` di `tests/Pest.php`.
- Jangan mendefinisikan fungsi global di dalam file test, karena dua file dengan nama fungsi sama akan menyebabkan error "Cannot redeclare". Di file helper, bungkus setiap fungsi dengan `if (! function_exists('namaFungsi')) { ... }` dan awali file dengan blok komentar header seperti pada `tests/Helpers/Filament.php`.
- Nama fungsi helper memakai bahasa Inggris dengan awalan kata kerja, konsisten dengan `tests/Helpers/Filament.php`: `create*` untuk membuat data (`createUser`, `createDompet`, `createDompetData`), `count*` untuk menghitung (`countTransaksi`), dan `set*` untuk mengubah kondisi (`setMasaAktif`). Nama entitas mengikuti nama model, dan custom expectation memakai pola `toHave*` (`toHaveSaldo`). Deskripsi test dan komentar tetap berbahasa Indonesia.
- Periksa file di `tests/Helpers` terlebih dahulu sebelum membuat helper baru. Buat helper baru hanya jika boilerplate yang sama muncul tiga kali atau lebih. Helper yang dipakai lintas domain ditaruh di file helper yang netral, bukan disalin ke setiap domain.
- Helper hanya menyiapkan atau membaca data. Assertion tidak disembunyikan di helper, kecuali melalui custom expectation.
- Fixture skenario mengembalikan `compact(...)` dan di test di-destructure hanya untuk key yang dipakai:

```php
['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createDompetData();
```

- Varian skenario yang berulang dibuat sebagai fixture bernama (misalnya `createExpiredDompetData()`), bukan menyalin argumen yang sama di banyak test. Dokumentasikan nilai awal fixture lewat docblock karena assertion bergantung padanya.
- Skenario yang butuh bentuk data berbeda disusun manual dan diberi komentar alasan tidak memakai fixture umum.
- Data yang sengaja dibuat tanpa event atau observer harus diberi komentar alasannya.

### Custom expectation

- Assertion yang sama dan sering diulang dijadikan custom expectation di file helper domain terkait (`tests/Helpers/<Domain>.php`). Contoh untuk saldo, yang selalu membaca ulang dari database dan mengembalikan `$this` agar dapat dirangkai dengan `->and()`:

```php
expect()->extend('toHaveSaldo', function (int $saldo) {
    expect($this->value->fresh()->saldo)->toBe($saldo);

    return $this;
});

expect($cash)->toHaveSaldo(100000)->and($bank)->toHaveSaldo(0);
```

- Jangan menulis `->fresh()->saldo` secara manual di test. Pengecualian: model soft-deleted, gunakan `Model::withTrashed()->findOrFail($id)` lalu simpan ke variabel.
- Jangan membuat custom expectation untuk assertion yang hanya dipakai satu atau dua kali.

### Penamaan dan bentuk test

- Nama test berupa kalimat deskriptif bahasa Indonesia: subjek lalu perilaku. Test penolakan menyebut hasilnya, misalnya `'... menolak ... tanpa perubahan parsial'`.
- Satu test untuk satu perilaku. Jika satu test memuat dua skenario terpisah, pecah menjadi dua. Banyak assertion boleh selama memverifikasi satu perilaku yang sama.
- Urutan: siapkan data, jalankan aksi, lalu assert, dipisahkan baris kosong. Panggil service langsung dengan `app(Service::class)->method(...)`.
- Setup yang menentukan hasil assertion tetap terlihat di dalam test. Jangan disembunyikan di `beforeEach` kecuali identik di seluruh file.
- Model yang dibaca berkali-kali setelah aksi disimpan sekali (`$keluar = $pasangan['keluar']->fresh();`), bukan memanggil `->fresh()` di setiap assertion.
- Gunakan tanggal relatif (`today()->subDay()`, `today()->addMonth()`), bukan tanggal hardcoded.
- Nama test dan helper bukan teks yang terlihat pengguna, sehingga istilah teknis `dompet` boleh dipertahankan sesuai pengecualian pada aturan Istilah Sumber Dana. Namun ekspektasi atas teks yang tampil ke pengguna (pesan validasi, notifikasi, label) harus memakai istilah **Sumber Dana**.

### Test penolakan dan rollback

- Setiap aturan akses atau validasi diuji dalam dua langkah terpisah: exception yang benar, lalu bukti tidak ada efek samping.

```php
expect(fn () => app(TransferDompetService::class)->transfer($user, $cash, $dompetKetiga, $bukuKas, 10000))
    ->toThrow(AuthorizationException::class);

expect($bank)->toHaveSaldo(0)
    ->and($dompetKetiga)->toHaveSaldo(0)
    ->and(countTransaksi($user))->toBe(0);
```

- Gunakan `AuthorizationException` untuk akses, kepemilikan, dan pembatasan; gunakan `ValidationException` untuk aturan data. Beri komentar singkat jika pilihannya tidak jelas dari nama test.
- Untuk operasi multi-langkah, sertakan test bahwa kegagalan di langkah akhir membatalkan langkah awal (atomik).
- Assert seluruh efek samping yang relevan: jumlah baris baru, saldo semua pihak, dan status `trashed()`.
- Untuk fitur yang menyentuh data milik pengguna, sertakan test dengan data pengguna lain (dari fixture kedua) yang membuktikan aksinya ditolak dan datanya tidak berubah. Uji juga role istimewa (misalnya admin): batas yang dilonggarkan dan batas yang tetap berlaku.

### Test Livewire dan Filament

- Gunakan `Livewire::actingAs($user)->test(Halaman::class)->set(...)` dengan `assertCanSeeTableRecords` dan `assertCanNotSeeTableRecords`. Jangan memakai `assertSee` (lihat aturan Testing).
- Sediakan minimal satu record yang harus tampil dan satu yang harus tersembunyi. Untuk filter gabungan, tambahkan record yang cocok sebagian agar hanya irisan penuh yang tampil.
- Filter dari query string diuji dengan `Livewire::withQueryParams([...])`, termasuk nilai milik pengguna lain yang harus diabaikan. Nilai ID dari input filter dikirim sebagai string.

### Menjalankan test hasil refaktor

- Ikuti aturan Testing: setiap file yang dibuat atau diubah diuji dengan `php artisan test --filter="NamaFileTest" --parallel`, satu perintah per file. Jangan menggabungkan beberapa file dalam satu filter dan jangan menjalankan full suite di lokal.
- Jika file dipecah menjadi beberapa file, jalankan satu perintah untuk setiap file hasil pecahan, setelah seluruh perubahan selesai.
- Jika test tidak dapat dijalankan, nyatakan dengan jelas bahwa hasil belum diverifikasi.

### Checklist sebelum selesai

- Tidak ada fungsi helper yang didefinisikan di file test.
- Tidak ada setup identik di tiga test atau lebih tanpa helper atau fixture.
- Tidak ada `->fresh()->saldo` manual (kecuali model soft-deleted).
- Setiap test penolakan punya assertion efek samping.
- Setiap test memuat satu perilaku yang tercermin di namanya.
- Jumlah test sebelum dan sesudah refaktor sudah dicek.
- Refaktor murni tidak mengubah perilaku maupun isi assertion.
- Tidak ada `git commit` kecuali diminta pengguna.

## Komentar Kode

- Setiap catatan atau komentar pada kode, baik satu baris maupun blok, harus ditulis dalam Bahasa Indonesia.

## Istilah Sumber Dana

- Entitas untuk pengguna adalah Sumber Dana, bukan Dompet. Jangan menulis kata `dompet`/`Dompet` pada teks yang terlihat pengguna; ubah menjadi `sumber dana`/`Sumber Dana` dengan kapitalisasi mengikuti konteks kalimat.
- Cakupan UI yang wajib memakai Sumber Dana: label, judul, heading, placeholder, description, helperText, pesan validasi yang tampil, notifikasi, teks Blade yang dirender, isi [`tutorial.json`](resources/content/tutorial.json) yang dibaca pengguna, serta `description` seed/factory yang tampil pada kolom Deskripsi.
- Pengecualian teknis yang boleh tetap memakai `dompet` karena tidak tampil sebagai label entitas: nama kolom `nama_dompet`, kunci `dompet_id`/`dompet_id_tujuan`, tabel `audit_saldo_dompet`, slug/route lama `dompet`, kunci cache lama, `HEADER` impor `dompet` agar file lama terbaca, id topik tutorial `dompet`, path aset logo `apku-dompet.svg`, serta `dompet_digital` pada metode pembayaran admin yang merupakan konsep berbeda sesuai [`PLAN_SUMBER_DANA.md`](docs/PLAN_SUMBER_DANA.md).
- Sebelum menyelesaikan pekerjaan yang menyentuh istilah ini, telusuri `dompet` pada `app`, `resources/views`, `resources/content`, `lang`, dan `database/seeders`, lalu pastikan sisa yang tampil ke pengguna hanya pengecualian di atas. Selaraskan seed, ekspektasi test UI, [`tutorial.json`](resources/content/tutorial.json), dan [`FITUR_APLIKASI.md`](FITUR_APLIKASI.md) dalam pekerjaan yang sama.

## Istilah Cocokkan Saldo

- Teks yang terlihat pengguna memakai **Cocokkan Saldo** untuk fitur dan **Penyesuaian Saldo** untuk label transaksi, bukan "audit".
- Pengecualian teknis yang boleh tetap memakai "audit" karena tidak tampil sebagai label: nama tabel, kolom, kunci, class, route/slug lama, dan kunci cache.
- Sebelum menyelesaikan pekerjaan yang menyentuh istilah ini, telusuri `audit` pada `app`, `resources/views`, `resources/content`, `lang`, dan `database/seeders`, lalu pastikan sisa yang tampil ke pengguna hanya pengecualian di atas.

## Styling CSS

- Gunakan class Tailwind CSS dan komponen Flowbite untuk styling CSS pada file Blade atau view.
- Hindari menulis CSS custom di luar Tailwind/Flowbite kecuali sangat diperlukan untuk kebutuhan yang tidak tercakup oleh framework.
- Pastikan komponen Flowbite yang digunakan sudah terdaftar di package dependency proyek (`flowbite`).

## Dokumentasi Markdown

- Setiap file Markdown (`.md`) baru harus diletakkan di folder [`docs`](docs), termasuk file rencana atau plan.

## Rencana Pengembangan Fitur

- Jika pengguna meminta rencana pengembangan fitur baru atau fitur lama, buatkan rencana tersebut dalam berupa file Markdown di dalam folder [`docs`](docs).
- Susun rencana dengan beberapa fase implementasi kegiatan (work breakdown structure) jika diperlukan.
- Berikan rekomendasi nama branch Git yang tepat untuk pekerjaan tersebut.

## Git

- Jangan melakukan `git commit` kecuali diminta secara eksplisit oleh pengguna. Perubahan boleh dibuat atau diedit di working tree, tetapi commit harus menunggu instruksi langsung.

## Akses Produksi

- Aplikasi APKu produksi dapat diakses melalui SSH dengan alias `invishar`.
- Direktori aplikasi di server produksi adalah `/home/invishar/apku`.
- Untuk pemeriksaan produksi, sambungkan dengan `ssh invishar`, lalu pindah ke direktori tersebut. Jangan menjalankan perubahan kode, deploy, atau perintah yang mengubah data produksi tanpa permintaan eksplisit pengguna.

## Deployment Produksi

- Deploy: push ke GitHub → CI hijau (`gh run watch <id> -R anindyoy/apku`) → `ssh invishar` lalu `git pull` di `/home/invishar/apku` (auto-migrate).
- Gotcha server: `composer.lock` dan `public/js`/`public/css` (hasil `filament:assets`) berubah di server — discard sebelum pull.
- Domainesia LiteSpeed meng-inject Cache-Control immutable untuk file statis dan tidak bisa ditimpa via .htaccess; aset Filament memakai versi composer di query `?v=` (FilamentAsset::appVersion tidak berlaku, jangan dicoba lagi).
- Error console `X is not defined` pasca deploy = cache browser lama, bukan bug; server sehat bila `curl '?v=<bebas>'` mengembalikan file vendor terbaru.
- Terminal men-truncate `%{HTTP:Authorization}` — verifikasi `.htaccess` lewat `od`/base64, bukan cat biasa.

## API

- API memakai Sanctum; `api/*` selalu JSON. Endpoint `/api/admin/dashboard` dan `/api/admin/pengguna` dengan token `admin-dashboard` (admin only). Dokumentasi: `docs/API_DASHBOARD_ADMIN.md`.

## ClickUp

- MCP ClickUp proyek ini terhubung melalui konfigurasi `.codex/config.toml` dan autentikasi OAuth pengguna.
- Untuk pekerjaan ClickUp terkait proyek APKu, gunakan list [APKu](https://app.clickup.com/9003017023/v/l/6-901604870720-1) dengan ID `901604870720` sebagai tujuan default. Konfirmasi hanya jika pengguna secara jelas meminta list lain atau tugas tidak dapat dipetakan ke list ini.
- Jangan membuat, mengubah, atau memindahkan task ClickUp di luar list tersebut tanpa instruksi pengguna.
- Setiap task ClickUp yang dibuat harus langsung diberi prioritas yang sesuai berdasarkan dampak bagi pengguna, urgensi, dan cakupan pekerjaan. Gunakan Urgent untuk gangguan kritis yang harus segera ditangani, High untuk masalah penting yang menghambat alur utama, Normal untuk pekerjaan terencana, dan Low untuk penyempurnaan yang tidak mendesak. Jangan biarkan prioritas task baru kosong.