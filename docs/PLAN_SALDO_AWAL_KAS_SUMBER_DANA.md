# Rencana Mekanisme Saldo Awal Kas dan Sumber Dana

## Status dan tujuan

Rencana implementasi; belum mengubah perilaku aplikasi. Saat pengguna menambah kas atau sumber dana dengan saldo awal bukan nol, saldo tersebut harus mempunyai pencatatan berpasangan agar konsisten dan dapat ditelusuri.

## Rekomendasi branch Git

- Nama branch: `feature/saldo-awal-kas-sumber-dana`
- Alasan: mengikuti pola branch fitur proyek (`feature/<ringkasan-fitur-kebab-case>`) seperti pada [`PLAN_GANTI_URL_ADMIN_KE_APP.md`](docs/PLAN_GANTI_URL_ADMIN_KE_APP.md:5), serta mencakup dua entitas yang terdampak (kas dan sumber dana).
- Jika pekerjaan dipecah per tahap, gunakan satu branch utama dengan commit bertahap, atau branch turunan `feature/saldo-awal-kas-sumber-dana-tahap-<n>` yang digabungkan lewat satu pull request.
- Jangan melakukan commit tanpa instruksi eksplisit pengguna sesuai aturan Git pada [`AGENTS.md`](AGENTS.md:72).

## Kondisi saat ini

- Kas dari pilihan tambah pada form transaksi menerima saldo awal melalui transaksi menggunakan sumber dana utama.
- Sumber dana baru dari form transaksi dibuat dengan saldo nol.
- Kas/sumber dana dari Pengaturan dapat dibuat terpisah; saldo awal nonnol tidak selalu memiliki transaksi pasangan.
- `TransaksiService` menyediakan pencatatan saldo awal, pemasukan, dan transfer kas. Transfer antar-sumber dana juga tersedia.
- Pemeriksaan saldo memakai rumus `total sumber dana = total kas + total utang - total piutang`.

## Alur yang diusulkan

### Kas baru dengan saldo awal bukan nol

Pilih satu cara:
1. **Pemasukan baru:** pilih sumber dana penerima dan nominal. Catat pemasukan pada kas baru dan sumber dana tersebut; kedua saldo bertambah sama besar.
2. **Pindahkan dari kas lain:** pilih kas asal dan nominal. Catat transfer ke kas baru; saldo kas berpindah dan saldo sumber dana tidak berubah.

Saldo nol tidak memerlukan pilihan sumber saldo. Saldo awal negatif tidak didukung.

### Sumber dana baru dengan saldo awal bukan nol

Pilih satu cara:
1. **Pemasukan baru:** pilih kas penerima dan nominal. Catat pemasukan pada kas tersebut melalui sumber dana baru; saldo kas dan sumber dana baru bertambah sama besar.
2. **Pindahkan dari sumber dana lain:** pilih sumber dana asal dan nominal. Catat transfer ke sumber dana baru; saldo sumber dana berpindah dan saldo kas tidak berubah.

Saldo nol tidak memerlukan pilihan sumber saldo. Saldo awal negatif tidak didukung.

## UX, validasi, dan konsistensi

- Tampilkan cara memperoleh saldo dan pilihan asal ketika saldo awal lebih dari nol.
- Pilihan asal harus aktif dan dapat dikelola pengguna. Patuhi policy kas bersama; jangan memakai entitas anggota lain tanpa hak.
- Transfer harus punya asal berbeda dari tujuan. Validasi nominal positif wajib di server/service.
- Tetap tegakkan kuota, langganan, nama unik, dan hak akses.
- Pembuatan entitas serta transaksi awal wajib satu `DB::transaction`; jika transaksi gagal, seluruh operasi dibatalkan.
- Kunci baris saldo dengan urutan konsisten (`lockForUpdate`) sesuai pola layanan saat ini.
- Gunakan layanan transaksi yang ada; jangan mengubah saldo langsung atau menduplikasi dampak saldo.
- Tandai pemasukan awal dengan deskripsi jelas. Jangan membuat kategori khusus tanpa kebutuhan.
- Saldo nol boleh dibuat tanpa transaksi awal.

## Cakupan implementasi

1. Petakan semua jalur pembuatan: Pengaturan, tambah cepat transaksi, onboarding, service, dan policy.
2. Satukan pembuatan entitas dan pencatatan saldo awal secara atomik atau dokumentasikan pengecualian.
3. Tambahkan pilihan pemasukan/transfer dan pemilih asal sesuai jenis entitas.
4. Gunakan service pemasukan/transfer yang tersedia; tambah fungsi hanya bila perlu untuk atomisitas tanpa duplikasi.
5. Perjelas notifikasi dan deskripsi transaksi.
6. Perbarui `FITUR_APLIKASI.md` dan tutorial publik `resources/content/tutorial.json` saat perilaku berubah.
7. Jika perlu migrasi, perbarui bagian Skema database pada `FITUR_APLIKASI.md`.

## Kasus khusus

- Putuskan apakah onboarding memakai pilihan yang sama atau mekanisme saldo awal saat ini; hindari transaksi ganda.
- Saldo sumber asal tidak cukup mengikuti kebijakan transfer; jangan membuat tujuan bila ditolak.
- Kas Tabungan mengikuti aturan akses/transfer.
- Pemasukan awal bukan pencatatan utang/piutang; pemeriksaan memakai rumus saldo yang berlaku.
- Editor memakai sumber dana sendiri; jangan mengubah sumber dana anggota lain.
- Validasi gagal tidak boleh menyisakan entitas yatim atau saldo tanpa catatan.

## Rencana pengujian

- Saldo nol pada kas/sumber dana tidak membuat transaksi tambahan.
- Pemasukan saat membuat kas menambah kas dan sumber dana pilihan; transfer kas memindahkan saldo antar-kas tanpa mengubah sumber dana.
- Pemasukan saat membuat sumber dana menambah kas pilihan dan sumber dana baru; transfer sumber dana memindahkan saldo antar-sumber dana tanpa mengubah kas.
- Uji nominal tidak valid, asal kosong/tidak aktif/tidak dapat dikelola, kuota habis, saldo asal tidak cukup, dan kegagalan atomik.
- Uji hak akses kolaborasi, interaksi form, serta tutorial setelah diperbarui.
- Test lokal Artisan wajib `--filter` dan `--parallel`, satu file test per filter; jangan jalankan full suite.

## Fase pengerjaan (5 tahap)

### Tahap 1 — Analisis alur dan keputusan produk

- Petakan seluruh jalur pembuatan kas/sumber dana, layanan saldo/transfer, policy, kuota, serta test yang sudah ada.
- Putuskan apakah onboarding memakai alur yang sama, pilihan pemasukan default/wajib, penggunaan kategori, dan kebijakan saldo asal tidak cukup.
- Pastikan aturan transfer dan rumus pemeriksaan keseimbangan yang berlaku tidak berubah tanpa keputusan eksplisit.

### Tahap 2 — Layanan atomik dan validasi server

- Rancang atau perluas service untuk membuat entitas baru beserta transaksi pemasukan/transfer sebagai satu operasi database.
- Terapkan otorisasi, validasi nominal, status aktif, kuota, kepemilikan, dan penguncian saldo asal sesuai aturan yang berlaku.
- Pastikan kegagalan menggulung balik seluruh pembuatan entitas, transaksi, dan perubahan saldo.

### Tahap 3 — Form pembuatan dan integrasi semua jalur

- Tambahkan pilihan pemasukan atau transfer pada form tambah kas dan sumber dana, berikut pemilih entitas asal yang relevan.
- Tampilkan dan wajibkan field kondisional saat saldo awal bukan nol; saldo nol tetap dapat dibuat tanpa transaksi tambahan.
- Integrasikan halaman Pengaturan, tambah cepat dari form transaksi, dan onboarding sesuai keputusan Tahap 1.

### Tahap 4 — Pengujian dan dokumentasi pengguna

- Tambahkan serta jalankan test terfokus untuk alur pemasukan/transfer, validasi, otorisasi, kuota, saldo nol, dan rollback atomik.
- Perbarui `resources/content/tutorial.json` dan jalankan test tutorial terkait.
- Perbarui `FITUR_APLIKASI.md`, termasuk Skema database jika ada migrasi.

### Tahap 5 — Verifikasi akhir dan penyelesaian

- Jalankan test terkait dengan filter satu file dan `--parallel`; jangan menjalankan full suite lokal.
- Tinjau diff dan pastikan saldo hanya berubah melalui service transaksi, tidak ada jalur pembuatan yang terlewat, serta istilah UI memakai Sumber Dana.
- Periksa hasil build/format atau validasi statis yang relevan jika tersedia, lalu pastikan dokumentasi sesuai implementasi.

## Hasil Tahap 1 — Analisis alur dan keputusan produk

### Pemetaan jalur pembuatan entitas

| Jalur | Lokasi | Perilaku saat ini |
|---|---|---|
| Pengaturan > Kas | [`ListBukuKas`](app/Filament/Resources/BukuKasResource/Pages/ListBukuKas.php:61) + [`BukuKasFormSchema`](app/Filament/Forms/BukuKasFormSchema.php:133) | Form menerima `saldo`; setelah kas dibuat, `buatSaldoAwal` menambah kas dan **sumber dana utama** (Pemasukan, deskripsi "Kas baru dibuat"). Belum ada pilihan cara memperoleh saldo. |
| Pengaturan > Sumber Dana | [`ListSumberDana`](app/Filament/Resources/SumberDanaResource/Pages/ListSumberDana.php:52) + [`SumberDanaFormSchema`](app/Filament/Forms/SumberDanaFormSchema.php:42) | Form menerima `saldo` (default 0) dan **langsung menyimpan** nilai tersebut tanpa transaksi pasangan. Ini celah utama yang harus diperbaiki. |
| Tambah cepat dari form transaksi | [`HasTambahTransaksiAction`](app/Filament/Concerns/HasTambahTransaksiAction.php:144) | Kas baru: `buatSaldoAwal` memakai sumber dana utama, deskripsi "Kas baru dibuat". Sumber dana baru: [`buatDompetDariForm`](app/Filament/Concerns/HasTambahTransaksiAction.php:175) selalu saldo 0 (input saldo diabaikan). Hanya untuk non-admin dengan masa aktif berlaku. |
| Onboarding | [`Onboarding`](app/Filament/Pages/Onboarding.php:140) | Membuat kas dan sumber dana utama saldo 0, lalu `buatSaldoAwal` (Pemasukan) ke sumber dana utama. Tunggal, tanpa transaksi ganda. |

### Layanan saldo/transfer

- [`TransaksiService::buatSaldoAwal()`](app/Services/TransaksiService.php:17) — mencatat Pemasukan tanpa kategori ke kas dan sumber dana; validasi non-negatif; mengunci kedua baris `lockForUpdate` dalam satu `DB::transaction`.
- [`TransaksiService::buat()`](app/Services/TransaksiService.php:49) — pemasukan/pengeluaran biasa (kategori opsional).
- [`TransaksiService::transferBukuKas()`](app/Services/TransaksiService.php:100) — transfer antar-kas, pasangan terpisah, saldo sumber dana tidak berubah.
- [`TransferDompetService::transfer()`](app/Services/TransferDompetService.php:19) — transfer antar-sumber dana, pasangan terpisah, saldo kas tidak berubah.
- Kebijakan kecukupan: layanan transfer **tidak** memblokir saldo asal menjadi negatif (`decrement` langsung); [`DompetFeatureTest`](tests/Feature/DompetFeatureTest.php:123) menegaskan saldo kas negatif dibolehkan.

### Policy dan kuota

- `dapatMembuatBukuKas` / `dapatMembuatSumberDana`: admin, jumlah aktif < 2, atau masa aktif berlaku ([`User`](app/Models/User.php:228)).
- `dapatMengelolaTransaksiPadaSumberDana`: aktif + milik sendiri + (admin | utama | tambahan gratis | premium) ([`User`](app/Models/User.php:260)).
- Akses kas bersama mematuhi policy `dapatMengelolaTransaksiPada` (pemilik/editor/viewer); pilihan asal wajib dibatasi pada entitas yang dapat dikelola.

### Test yang sudah ada

- [`BukuKasCreateActionTest`](tests/Feature/Filament/BukuKasCreateActionTest.php:38) — membuat kas lewat Pengaturan dengan saldo 50.000 memakai sumber dana default; akan menegaskan perilaku baru.
- [`OnboardingTest`](tests/Feature/Filament/OnboardingTest.php) — saldo awal onboarding tercatat sebagai Pemasukan "Saldo awal".
- [`DompetFeatureTest`](tests/Feature/DompetFeatureTest.php) — `buatSaldoAwal`, transfer kas/dompet, penghapusan, dan saldo negatif.
- [`FormatNominalTest`](tests/Feature/FormatNominalTest.php:66) — field `saldo` pada kedua form schema memakai format Rp.
- [`TutorialTest`](tests/Feature/TutorialTest.php) — struktur topik tutorial; terdampak bila tutorial diubah.

### Keputusan produk Tahap 1

1. **Cara memperoleh saldo: pengguna memilih saat saldo > 0, default "Pemasukan baru".** Form menampilkan pilihan (Pemasukan baru / Pindahkan dari …) dan **wajib** menentukan asal; default "Pemasukan baru" agar alur paling umum tetap ringkas. Saldo nol tidak menampilkan pilihan asal.
   - Membuat kas → pemasukan memakai **sumber dana terpilih** (default: utama), bukan selalu sumber dana utama.
   - Membuat sumber dana → pemasukan memakai **kas terpilih** (default: kas utama).
2. **Pemasukan awal tetap tanpa kategori khusus.** `buatSaldoAwal` tidak menetapkan kategori dan tidak membuat kategori baru.
3. **Saldo asal tidak cukup mengikuti kebijakan transfer yang berlaku.** Jangan menambah penolakan kecukupan baru pada jalur "Pindahkan dari …"; saldo asal boleh negatif seperti transfer manual. Tidak mengubah aturan transfer maupun rumus pemeriksaan keseimbangan.
4. **Onboarding memakai alur yang sama secara konseptual tanpa mengubah wizard.** Nilai "saldo awal" onboarding dipetakan ke jalur Pemasukan ke sumber dana utama (perilaku `buatSaldoAwal` saat ini) sehingga tidak ada transaksi ganda dan wizard tetap satu langkah.

### Implikasi implementasi (untuk Tahap 2–3)

- Pengaturan > Sumber Dana menyimpan `saldo` tanpa transaksi → perlu diperbaiki: buat sumber dana saldo 0 lalu catat transaksi sesuai cara terpilih dalam satu `DB::transaction`.
- Jalur tambah cepat sudah atomik untuk kas; sumber dana dari form transaksi dibuat saldo 0 — dukungan saldo awal di jalur ini mengikuti keputusan di atas.
- Seluruh pembuatan entitas + transaksi awal wajib satu `DB::transaction` dengan `lockForUpdate` pada baris saldo (pola layanan saat ini), dan deskripsi transaksi diperjelas.

## Kriteria penerimaan

- Saldo awal nonnol wajib punya asal sah: pemasukan melalui entitas terpilih atau transfer dari entitas lain.
- Operasi berhasil/gagal secara utuh; transfer hanya mengubah dimensi saldo yang semestinya.
- Hak akses, kuota, status aktif, dan validasi server ditegakkan.
- Saldo nol tetap dapat dibuat tanpa transaksi; tutorial/rangkuman sesuai implementasi.

## Keputusan yang telah ditetapkan (hasil Tahap 1)

Keputusan yang sebelumnya terbuka kini ditetapkan pada bagian "Hasil Tahap 1 — Analisis alur dan keputusan produk" di atas:

- Cara memperoleh saldo: pilihan yang ditampilkan saat saldo > 0, default **Pemasukan baru**, dan asal wajib ditentukan.
- Pemasukan awal **tetap tanpa kategori** khusus.
- Batas saldo minimum transfer mengikuti service/test yang berlaku; saldo asal boleh menjadi negatif seperti transfer manual.
- Onboarding memakai alur yang sama secara konseptual tanpa mengubah wizard (tetap satu langkah, tanpa transaksi ganda).

---

Dokumen ini adalah rencana; source code dan test menjadi sumber kebenaran saat implementasi.
