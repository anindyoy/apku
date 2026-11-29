# Plan: Atribut Sumber Dana pada Utang/Piutang dan Pengaruhnya terhadap Saldo

## Tujuan

Setiap operasi tambah, ubah, dan hapus data utang maupun piutang wajib memiliki atribut **Sumber Dana** dan memberikan dampak yang konsisten terhadap kolom `saldo` pada tabel `sumber_dana`.

## Temuan kondisi saat ini

Implementasi Utang/Piutang berada pada:

- `app/Models/UtangPiutang.php`
- `app/Models/UtangPiutangDetail.php`
- `app/Filament/Resources/UtangResource/Pages/UtangDetail.php`
- `app/Filament/Resources/PiutangResource/Pages/PiutangDetail.php`
- `app/Observers/UtangPiutangObserver.php`

Kondisi terkini:

- `utang_piutang` menyimpan data induk dan nominal dihitung dari `utang_piutang_detail`.
- `utang_piutang_detail` mencatat aktivitas `tambah` dan `kurang`.
- Kolom `sambung_kas` sudah tersedia, tetapi belum digunakan.
- Belum ada relasi ke `sumber_dana`.
- Perubahan saldo `SumberDana` sudah ditangani oleh `TransaksiObserver`, tetapi belum oleh Utang/Piutang.
- Form tambah, ubah, dan hapus tersedia pada data induk maupun detail.
- Dokumentasi skema pada `FITUR_APLIKASI.md` dan tutorial pengguna perlu disesuaikan.

## Keputusan perilaku saldo

### Utang

Utang berarti pengguna menerima uang dari pihak lain.

| Aksi | Dampak saldo Sumber Dana |
|---|---:|
| Tambah utang | Saldo bertambah |
| Menambah nominal utang | Saldo bertambah |
| Membayar utang | Saldo berkurang |
| Mengubah nominal tambah | Saldo disesuaikan berdasarkan selisih |
| Mengubah pembayaran | Saldo disesuaikan berdasarkan selisih |
| Menghapus penambahan utang | Saldo berkurang kembali |
| Menghapus pembayaran utang | Saldo bertambah kembali |

### Piutang

Piutang berarti pengguna memberikan uang kepada pihak lain.

| Aksi | Dampak saldo Sumber Dana |
|---|---:|
| Tambah piutang | Saldo berkurang |
| Menambah nominal piutang | Saldo berkurang |
| Menerima pembayaran piutang | Saldo bertambah |
| Mengubah nominal tambah | Saldo disesuaikan berdasarkan selisih |
| Mengubah pembayaran | Saldo disesuaikan berdasarkan selisih |
| Menghapus penambahan piutang | Saldo bertambah kembali |
| Menghapus pembayaran piutang | Saldo berkurang kembali |

Dampak saldo dihitung berdasarkan **jenis data induk** (`utang` atau `piutang`) dan **jenis detail** (`tambah` atau `kurang`):

```text
dampak dasar:
- utang + tambah   = positif
- utang + kurang   = negatif
- piutang + tambah = negatif
- piutang + kurang = positif
```

## Rancangan data

### 1. Tambahkan `sumber_dana_id` pada tabel `utang_piutang`

Buat migration baru, misalnya:

```text
database/migrations/xxxx_xx_xx_xxxxxx_add_sumber_dana_id_to_utang_piutang_tables.php
```

Perubahan:

- Tambahkan `sumber_dana_id` pada `utang_piutang`.
- Foreign key ke `sumber_dana`.
- Gunakan `restrictOnDelete()` atau validasi aplikasi agar Sumber Dana yang masih digunakan Utang/Piutang tidak dapat dihapus sembarangan.
- Untuk data lama:
  - Isi dengan Sumber Dana default milik pengguna.
  - Jika tidak tersedia, buat atau gunakan Sumber Dana tunai utama sesuai pola yang sudah ada pada `Transaksi`.

### 2. Tambahkan `sumber_dana_id` pada tabel `utang_piutang_detail`

Kolom ini diperlukan agar setiap aktivitas memiliki sumber dana historisnya sendiri.

Alasannya:

- Satu Utang/Piutang dapat memiliki beberapa aktivitas.
- Sumber Dana dapat berubah setelah pencatatan awal.
- Penghapusan atau perubahan detail harus mengembalikan dampak ke Sumber Dana yang benar.
- Saldo tidak boleh dihitung berdasarkan Sumber Dana terbaru saja.

Migration perlu:

- Menambahkan `sumber_dana_id`.
- Backfill detail lama menggunakan `utang_piutang.sumber_dana_id`.
- Menjadikan kolom wajib setelah proses backfill.

### 3. Tambahkan relasi model

Pada `UtangPiutang`:

```php
public function sumberDana()
{
    return $this->belongsTo(SumberDana::class, 'sumber_dana_id');
}
```

Pada `UtangPiutangDetail`:

```php
public function sumberDana()
{
    return $this->belongsTo(SumberDana::class, 'sumber_dana_id');
}
```

Tambahkan validasi kepemilikan dan status aktif Sumber Dana agar pengguna tidak dapat memakai Sumber Dana milik pengguna lain atau yang tidak dapat dikelola.

## Rancangan logika saldo

### 4. Buat service khusus dampak Utang/Piutang

Buat file:

```text
app/Services/UtangPiutangSaldoService.php
```

Service bertanggung jawab untuk:

- Menghitung dampak saldo berdasarkan `tipe` induk dan detail.
- Menerapkan dampak saat detail dibuat.
- Membalik dampak lama dan menerapkan dampak baru saat detail diubah.
- Membalik dampak saat detail dihapus.
- Memindahkan dampak saldo jika Sumber Dana berubah.
- Menggunakan database transaction.
- Mengunci baris Sumber Dana dengan `lockForUpdate()` untuk mencegah saldo salah ketika ada proses bersamaan.

Operasi yang disediakan:

- `terapkanDetail(UtangPiutangDetail $detail)`
- `balikkanDetail(UtangPiutangDetail $detail)`
- `ubahDetail(UtangPiutangDetail $lama, array $data)`
- `hapusDetail(UtangPiutangDetail $detail)`

### 5. Tentukan satu mekanisme sumber perubahan saldo

Jangan mencampur beberapa mekanisme yang dapat menghitung saldo dua kali.

Pendekatan yang dipilih:

- Operasi Utang/Piutang melalui service menggunakan `Model::withoutEvents()`.
- Service menjadi satu-satunya jalur perubahan saldo.
- Observer `UtangPiutangObserver` hanya menjaga penghapusan detail terkait dan menjadi lapisan kompatibilitas, bukan penghitung saldo.
- Pendekatan service mengikuti pola yang sudah digunakan pada `TransaksiService`.

## Perubahan form pengguna

### 6. Form data induk Utang/Piutang

Pada `UtangPiutang::formSchema()` tambahkan:

- Select `sumber_dana_id`.
- Label: **Sumber Dana**.
- Opsi hanya Sumber Dana aktif yang dapat dikelola pengguna.
- Wajib diisi.
- Gunakan helper yang sudah ada:
  - `SelectKasDanSumberDana::terapkan(...)`
  - opsi dari helper sumber dana yang sesuai.

Perilaku:

- Saat membuat data induk: simpan `sumber_dana_id`, buat detail awal dengan Sumber Dana yang dipilih, lalu terapkan dampak saldo sesuai tipe Utang/Piutang.
- Saat mengubah data induk: tampilkan Sumber Dana saat ini. Perubahan Sumber Dana pada data induk memindahkan seluruh detail ke Sumber Dana baru **hanya jika semua detail memang masih menggunakan Sumber Dana lama**. Jika detail memiliki Sumber Dana berbeda, tampilkan peringatan dan minta perubahan dilakukan pada detail terkait.

### 7. Form tambah detail

Pada `UtangPiutangDetail::form()` tambahkan Select:

- Field: `sumber_dana_id`.
- Label: **Sumber Dana**.
- Wajib.
- Default ke Sumber Dana induk.
- Pengguna tetap dapat memilih Sumber Dana lain yang dapat dikelola.

Form ini digunakan untuk:

- Tambah nominal.
- Pembayaran utang.
- Penerimaan pembayaran piutang.

### 8. Form ubah detail

Pada aksi ubah detail di:

- `app/Filament/Resources/PiutangResource/Pages/PiutangDetail.php`
- `app/Filament/Resources/UtangResource/Pages/UtangDetail.php`

Tambahkan:

- Sumber Dana pada `fillForm()`.
- Sumber Dana pada form.
- Perbandingan nilai lama dan baru.
- Pembalikan dampak Sumber Dana lama.
- Penerapan dampak Sumber Dana baru.

Perubahan berikut semuanya harus memengaruhi saldo:

- nominal,
- Sumber Dana,
- dan data detail yang dihapus.

### 9. Hapus detail

Saat `DeleteAction` detail dijalankan:

1. Ambil detail dan Sumber Dana terkait.
2. Balikkan dampak saldo detail tersebut.
3. Hapus detail.
4. Jalankan dalam transaction.
5. Perbarui nominal induk melalui query agregat yang sudah ada.

### 10. Hapus data induk

Saat data induk Utang/Piutang dihapus:

1. Ambil snapshot seluruh detail beserta Sumber Dananya.
2. Balikkan dampak seluruh detail.
3. Hapus detail.
4. Hapus data induk.
5. Pastikan cascade database tidak menyebabkan detail terhapus lebih dahulu sebelum dampak saldo dikembalikan.

Jika tetap menggunakan `UtangPiutangObserver::deleted()`, observer harus menjalankan pembalikan saldo sebelum detail dihapus atau service penghapusan harus mengambil snapshot seluruh detail terlebih dahulu.

## Tampilan dan laporan

### 11. Tampilkan Sumber Dana

Tambahkan kolom atau informasi Sumber Dana pada:

- daftar Utang,
- daftar Piutang,
- halaman detail,
- tabel riwayat detail,
- widget ringkasan jika relevan.

Tambahkan filter Sumber Dana pada daftar Utang/Piutang bila kebutuhan pengguna mengharuskan melihat saldo berdasarkan sumber dana.

### 12. Perjelas ringkasan saldo

Pastikan:

- Total Utang/Piutang tetap menghitung sisa kewajiban/tagihan.
- Saldo setiap Sumber Dana sudah mencerminkan aktivitas Utang/Piutang.
- Widget Dashboard tidak menghitung ulang dampak saldo secara terpisah.
- Jika diperlukan, tambahkan ringkasan dampak Utang/Piutang per Sumber Dana.

## Migrasi data lama

### 13. Backfill data yang sudah ada

Untuk setiap `utang_piutang` lama:

1. Cari Sumber Dana default milik `user_id`.
2. Isi `utang_piutang.sumber_dana_id`.
3. Isi `utang_piutang_detail.sumber_dana_id` dengan Sumber Dana induk.
4. Jangan menerapkan dampak saldo ulang untuk data lama jika saldo saat ini sudah mencerminkan kondisi yang benar.
5. Tambahkan mekanisme pemeriksaan untuk memastikan migration tidak menggandakan saldo.

Berdasarkan kode saat ini, saldo belum pernah terpengaruh oleh Utang/Piutang, sehingga migrasi perlu memiliki strategi konsisten:

- **Opsi aman (dipilih):** backfill data lalu lakukan rekonsiliasi saldo satu kali agar saldo Sumber Dana mencerminkan seluruh data Utang/Piutang historis.
- **Opsi minimal:** backfill data saja dan dampak saldo mulai berlaku untuk perubahan setelah fitur diterapkan.

## Pengujian

### 14. Test model/service

Buat test terfokus:

```text
tests/Feature/Models/UtangPiutangSaldoTest.php
```

Skenario minimum:

1. Membuat Utang menambah saldo Sumber Dana.
2. Membuat Piutang mengurangi saldo Sumber Dana.
3. Membayar Utang mengurangi saldo.
4. Menerima pembayaran Piutang menambah saldo.
5. Mengubah nominal detail menyesuaikan selisih saldo.
6. Mengubah Sumber Dana memindahkan dampak dari Sumber Dana lama ke baru.
7. Menghapus detail membalikkan dampak saldo.
8. Menghapus data induk membalikkan seluruh detail.
9. Sumber Dana pengguna lain ditolak.
10. Sumber Dana tidak aktif ditolak.
11. Operasi gagal di tengah transaction tidak mengubah saldo sebagian.
12. Data lama setelah migrasi memiliki Sumber Dana.

### 15. Test form Filament

Perbarui test terkait:

- `tests/Feature/Filament/PiutangDetailActionsTest.php`
- `tests/Feature/Filament/UtangDetailActionsTest.php`
- test resource Utang/Piutang yang sudah tersedia.

Pastikan test memverifikasi:

- field Sumber Dana wajib,
- Sumber Dana tersimpan pada induk dan detail,
- aksi tambah/ubah/hapus mengubah saldo,
- pilihan Sumber Dana tidak bocor ke pengguna lain.

Sesuai aturan proyek, pengujian lokal dijalankan dengan filter satu file dan `--parallel`.

## Dokumentasi wajib

### 16. `FITUR_APLIKASI.md`

Perbarui:

- deskripsi fitur Utang/Piutang,
- alur pencatatan Sumber Dana,
- dampak saldo untuk Utang dan Piutang,
- skema tabel `utang_piutang`,
- skema tabel `utang_piutang_detail`,
- relasi foreign key dan perilaku penghapusan.

### 17. `resources/content/tutorial.json`

Perbarui topik Utang dan Piutang agar menjelaskan:

- pengguna wajib memilih Sumber Dana,
- Utang menambah saldo Sumber Dana,
- pembayaran Utang mengurangi saldo,
- Piutang mengurangi saldo Sumber Dana,
- pembayaran Piutang menambah saldo,
- pengubahan dan penghapusan data juga menyesuaikan saldo.

Tutorial harus tetap menggunakan istilah **Sumber Dana** dan mengikuti aturan istilah pada `AGENTS.md`.
## Menampilkan transaksi Utang/Piutang pada daftar Transaksi

### 18. Tentukan representasi transaksi

Daftar Transaksi saat ini menggunakan model `Transaksi` melalui:

- `app/Filament/Resources/TransaksiResource.php`;
- `app/Filament/Resources/TransaksiResource/Pages/ListTransaksis.php`;
- `app/Services/TransaksiService.php`.

Agar aktivitas Utang/Piutang dapat tampil di daftar yang sama, gunakan salah satu desain berikut:

- **Rekomendasi:** buat record `transaksi` turunan untuk setiap aktivitas Utang/Piutang dan tambahkan referensi teknis ke detail asal, misalnya `utang_piutang_detail_id` atau pasangan `sumber_tipe` dan `sumber_id`.
- Record turunan tersebut memakai `sumber_dana_id` yang sama dengan aktivitas asal, tanggal aktivitas, nominal, dan deskripsi yang jelas.
- Record turunan diberi penanda agar dapat dibedakan dari transaksi keuangan biasa, misalnya jenis baru `Utang`, `Pembayaran Utang`, `Piutang`, atau `Pembayaran Piutang`, atau metadata sumber yang tidak tampil sebagai istilah teknis.
- Pastikan desain tetap kompatibel dengan enum/validasi `jenis` yang saat ini dipakai oleh `Transaksi` dan `TransaksiService`.

Alternatif yang harus dihindari kecuali ada kebutuhan kuat adalah menggabungkan query `Transaksi` dan `UtangPiutangDetail` secara manual pada level tabel, karena akan menyulitkan pagination, sorting, pencarian, aksi ubah/hapus, perhitungan saldo berjalan, dan ekspor.

### 19. Cegah perhitungan saldo ganda

Aktivitas Utang/Piutang sudah memengaruhi `sumber_dana.saldo` melalui `UtangPiutangSaldoService`. Karena itu, record turunan yang ditampilkan di daftar Transaksi tidak boleh kembali memengaruhi saldo melalui `TransaksiObserver` atau `TransaksiService`.

Rancang salah satu mekanisme berikut:

- Tambahkan flag `pengaruhi_saldo = false` pada record turunan dan pastikan seluruh query saldo Transaksi menghormati flag tersebut; atau
- Simpan record turunan pada tabel transaksi dengan penanda sumber khusus, lalu kecualikan sumber tersebut dari seluruh proses dampak saldo Transaksi.

Mekanisme yang dipilih harus berlaku konsisten untuk pembuatan, perubahan, dan penghapusan. Saldo hanya boleh diubah satu kali oleh `UtangPiutangSaldoService`.

Jika record transaksi turunan menjadi representasi resmi aktivitas, perubahan pada Utang/Piutang harus memperbarui record tersebut dalam transaction yang sama. Jangan membuat record transaksi tambahan setiap kali detail diubah karena akan menghasilkan duplikasi pada daftar dan saldo.

### 20. Relasi dan sinkronisasi data

Tambahkan relasi yang jelas:

- `Transaksi` memiliki relasi ke `UtangPiutangDetail` atau ke sumber aktivitas generik.
- `UtangPiutangDetail` memiliki relasi ke record `Transaksi` representasinya.
- Foreign key menggunakan perilaku penghapusan yang sesuai agar record transaksi turunan tidak menjadi data yatim.

Pada alur tambah, ubah, dan hapus detail:

1. Simpan perubahan detail dan record transaksi representasinya dalam satu database transaction.
2. Gunakan Sumber Dana dan tanggal yang sama pada kedua record.
3. Untuk ubah nominal, tipe, tanggal, deskripsi, atau Sumber Dana, perbarui record transaksi yang sama.
4. Untuk hapus detail, hapus record transaksi representasinya setelah dampak saldo dibalikkan.
5. Jika proses gagal, rollback perubahan detail, saldo, dan record transaksi secara bersamaan.

### 21. Tampilkan pada UI daftar Transaksi

Perbarui `TransaksiResource::transactionColumns()` dan tampilan daftar transaksi agar:

- Aktivitas Utang/Piutang terlihat jelas sebagai transaksi terkait Utang atau Piutang.
- Deskripsi menyebut konteks yang mudah dipahami, misalnya nama pihak dan jenis aktivitas.
- Sumber Dana tetap ditampilkan melalui relasi `sumberDana`.
- Warna, ikon, dan label membedakan Utang, pembayaran Utang, Piutang, dan pembayaran Piutang dari transaksi Pemasukan/Pengeluaran biasa.
- Tanggal menggunakan tanggal aktivitas detail.
- Record representasi tidak menampilkan aksi ubah/hapus transaksi biasa yang dapat melewati aturan Utang/Piutang.
- Aksi pada record representasi mengarahkan pengguna ke detail Utang/Piutang terkait atau hanya menampilkan informasi bahwa perubahan dilakukan dari menu Utang/Piutang.

### 22. Filter, pencarian, saldo riwayat, dan ekspor

Tambahkan dukungan untuk:

- filter sumber aktivitas: semua, transaksi biasa, Utang, dan Piutang;
- filter Sumber Dana yang sama dengan filter transaksi saat ini;
- pencarian berdasarkan nama pihak, deskripsi, dan konteks Utang/Piutang;
- sorting berdasarkan tanggal aktivitas;
- perhitungan saldo riwayat yang tidak menggandakan dampak record representasi;
- ekspor yang membedakan transaksi biasa dan aktivitas Utang/Piutang tanpa menyamarkan sumbernya.

Tentukan secara eksplisit apakah record representasi ikut dihitung dalam saldo berjalan Kas. Rekomendasi: record tersebut hanya tampil pada riwayat Sumber Dana/Transaksi sebagai aktivitas informatif dan tidak mengubah saldo berjalan transaksi untuk kedua kalinya.

### 23. Migrasi dan data lama

Untuk detail Utang/Piutang yang sudah ada:

- Setelah Sumber Dana dan saldo historis direkonsiliasi, buat record transaksi representasi secara idempoten.
- Gunakan constraint unik berdasarkan `utang_piutang_detail_id` agar proses migrasi dapat dijalankan ulang tanpa duplikasi.
- Jika tabel transaksi belum dapat menampung tipe aktivitas baru, gunakan kolom sumber/metadata terlebih dahulu dan rencanakan perubahan enum secara aman.
- Catat aturan bahwa record representasi lama tidak boleh memengaruhi saldo ketika migrasi dijalankan.

### 24. Pengujian daftar Transaksi

Tambahkan atau perbarui test untuk memastikan:

1. Aktivitas tambah Utang tampil pada daftar Transaksi.
2. Aktivitas pembayaran Utang tampil pada daftar Transaksi.
3. Aktivitas tambah Piutang tampil pada daftar Transaksi.
4. Aktivitas penerimaan pembayaran Piutang tampil pada daftar Transaksi.
5. Nama pihak, tipe aktivitas, tanggal, nominal, dan Sumber Dana tampil benar.
6. Perubahan detail memperbarui record transaksi yang sama, bukan membuat duplikat.
7. Penghapusan detail menghapus record representasinya.
8. Record representasi tidak mengubah saldo dua kali.
9. Filter dan pencarian dapat menemukan aktivitas Utang/Piutang.
10. Aksi pada record representasi tidak membuka jalur perubahan yang melewati validasi UtangPiutangSaldoService.
11. Migrasi atau sinkronisasi dapat dijalankan ulang tanpa duplikasi.

Test yang relevan berada di sekitar `tests/Feature/Filament/TransaksiResourceTest.php`, `tests/Feature/Filament/TransaksiResourceListEditTest.php`, `tests/Feature/Filament/PiutangDetailActionsTest.php`, dan `tests/Feature/Filament/UtangDetailActionsTest.php`. Tambahkan file test khusus jika cakupan sinkronisasi tidak dapat diuji secara terfokus pada file yang sudah ada.

## Urutan implementasi

### Fase 1: Fondasi data dan migrasi

Fokus: perubahan skema database, backfill data lama, dan relasi model. Belum ada perubahan perilaku saldo.

1. Audit saldo dan perilaku data lama.
2. Tambahkan migration kolom `sumber_dana_id` pada `utang_piutang` dan `utang_piutang_detail` (bagian 1 dan 2).
3. Backfill data induk dan detail dengan metadata Sumber Dana saja, tanpa rekonsiliasi saldo historis (bagian 13 dan keputusan 1–2).
4. Tambahkan relasi `sumberDana()` pada `UtangPiutang` dan `UtangPiutangDetail` beserta validasi kepemilikan dan status aktif (bagian 3).

Pengujian fase 1:

- Jalankan migration dan rollback berulang pada database lokal agar perubahan skema bersih.
- Uji relasi `sumberDana()` mengembalikan data yang benar.
- Uji validasi Sumber Dana milik pengguna lain dan Sumber Dana tidak aktif ditolak.
- Uji backfill: seluruh `utang_piutang` dan `utang_piutang_detail` lama memiliki `sumber_dana_id`.
- Uji idempotensi backfill: menjalankan ulang migration tidak menggandakan data atau mengubah saldo.
- Pastikan test lama `tests/Feature/Models/ObserverTest.php`, `tests/Feature/Models/ModelRelationshipTest.php`, dan test resource Utang/Piutang masih lulus.

Hasil akhir fase: seluruh data Utang/Piutang memiliki Sumber Dana, skema dan `FITUR_APLIKASI.md` bagian skema database sudah diperbarui.

### Fase 2: Logika saldo dan service

Fokus: satu-satunya jalur perubahan saldo melalui service, sebelum menyentuh form pengguna.

1. Implementasikan `UtangPiutangSaldoService` lengkap dengan transaction dan `lockForUpdate()` (bagian 4).
2. Tetapkan observer hanya sebagai lapisan kompatibilitas, bukan penghitung saldo (bagian 5).
3. Buat test service `tests/Feature/Models/UtangPiutangSaldoTest.php` dan pastikan seluruh skenario bagian 14 lulus.

Pengujian fase 2:

- Jalankan seluruh skenario bagian 14: dampak utang/piutang, perubahan nominal, perpindahan Sumber Dana, pembalikan dampak saat hapus, penolakan Sumber Dana tidak valid, dan rollback transaction.
- Uji concurrency sederhana agar `lockForUpdate()` mencegah saldo salah.
- Uji bahwa observer tidak lagi mengubah saldo sehingga tidak ada perhitungan ganda.

Hasil akhir fase: logika dampak saldo teruji terprogram meskipun belum dipakai UI.

### Fase 3: Integrasi form dan aksi Filament

Fokus: seluruh alur tambah/ubah/hapus di UI memakai service dan field Sumber Dana.

1. Integrasikan service ke pembuatan data induk, tambah detail, ubah detail, serta hapus detail dan induk (bagian 6 sampai 10).
2. Tambahkan field Select Sumber Dana pada form induk, form tambah detail, dan form ubah detail (bagian 6 sampai 8).
3. Tampilkan Sumber Dana pada daftar, halaman detail, dan tabel riwayat (bagian 11 dan 12).
4. Perbarui test form Filament Utang/Piutang sesuai bagian 15.
5. Perbarui `resources/content/tutorial.json` untuk topik Utang dan Piutang (bagian 17).

Pengujian fase 3:

- Perbarui dan jalankan `tests/Feature/Filament/PiutangDetailActionsTest.php`, `tests/Feature/Filament/UtangDetailActionsTest.php`, serta test resource Utang/Piutang.
- Uji field Sumber Dana wajib pada form induk, form tambah detail, dan form ubah detail.
- Uji aksi tambah/ubah/hapus pada halaman detail mengubah saldo melalui service.
- Uji perubahan Sumber Dana pada data induk hanya memindahkan seluruh detail jika semua detail masih memakai Sumber Dana lama.
- Uji tampilan kolom Sumber Dana pada daftar, halaman detail, dan tabel riwayat.
- Uji opsi Sumber Dana tidak bocor antar pengguna.

Hasil akhir fase: fitur atribut Sumber Dana dan dampak saldo berfungsi penuh bagi pengguna.

### Fase 4: Tampilan pada daftar Transaksi

Fokus: aktivitas Utang/Piutang muncul di daftar Transaksi tanpa perhitungan saldo ganda.

1. Tambahkan referensi detail asal dan flag `pengaruhi_saldo = false` pada record transaksi representasi (bagian 18 dan 19).
2. Sinkronkan pembuatan, perubahan, dan penghapusan detail dengan record transaksi representasinya dalam satu transaction (bagian 20).
3. Tampilkan aktivitas Utang/Piutang pada daftar Transaksi beserta filter, pencarian, dan ekspornya (bagian 21 dan 22).
4. Buat record representasi data lama secara idempoten dengan constraint unik (bagian 23).
5. Tambahkan test daftar Transaksi sesuai bagian 24.

Pengujian fase 4:

- Buat atau perbarui test sekitar `tests/Feature/Filament/TransaksiResourceTest.php` dan `tests/Feature/Filament/TransaksiResourceListEditTest.php`.
- Jalankan seluruh skenario bagian 24: aktivitas tampil, data benar, perubahan detail memperbarui record yang sama, hapus detail menghapus representasi, dan tidak ada saldo ganda.
- Uji filter sumber aktivitas, filter Sumber Dana, dan pencarian nama pihak.
- Uji ekspor membedakan transaksi biasa dan aktivitas Utang/Piutang.
- Uji migrasi representasi data lama dapat dijalankan ulang tanpa duplikasi.
- Uji saldo berjalan pada daftar Transaksi tidak berubah karena record representasi.

Hasil akhir fase: transaksi Utang/Piutang tampil di daftar Transaksi dan tetap konsisten terhadap saldo.

### Fase 5: Dokumentasi dan verifikasi akhir

Fokus: penyelesaian dokumentasi dan validasi menyeluruh.

1. Perbarui `FITUR_APLIKASI.md` untuk fitur, skema, dan alur terbaru (bagian 16).
2. Periksa ulang pembaruan `resources/content/tutorial.json` agar konsisten dengan implementasi final (bagian 17).
3. Jalankan test terfokus dengan filter nama method test yang terdampak dan `--parallel`.
4. Periksa ulang pencarian istilah lama (`dompet`, `audit`) pada `app`, `resources/views`, `resources/content`, `lang`, dan `database/seeders`.
5. Verifikasi seluruh file yang berubah berfungsi sesuai ekspektasi.

Pengujian fase 5:

- Jalankan ulang test terfokus Utang/Piutang dan daftar Transaksi untuk memastikan tidak ada regresi.
- Verifikasi konten `resources/content/tutorial.json` tampil benar pada halaman tutorial.
- Periksa konsistensi skema pada `FITUR_APLIKASI.md` dengan migration terakhir.
- Verifikasi seluruh file yang berubah berfungsi sesuai ekspektasi.

Hasil akhir fase: seluruh pekerjaan selesai, terdokumentasi, dan teruji.

Catatan: pengujian di setiap fase dijalankan sesuai aturan proyek, yaitu filter nama method test yang terdampak dengan kombinasi `--filter` dan `--parallel`.

## Asumsi

- Utang adalah uang yang diterima pengguna, sehingga menambah saldo Sumber Dana.
- Piutang adalah uang yang diberikan pengguna, sehingga mengurangi saldo Sumber Dana.
- Setiap detail riwayat memiliki Sumber Dana sendiri agar perubahan dan penghapusan historis dapat dihitung dengan benar.
- Saldo Sumber Dana disimpan secara kumulatif pada kolom `sumber_dana.saldo`, bukan dihitung ulang setiap kali halaman dibuka.
- Aktivitas Utang/Piutang ditampilkan pada daftar Transaksi melalui record transaksi representasi, bukan melalui penggabungan query manual.
- Record transaksi representasi tidak mengubah saldo karena dampak saldo hanya diterapkan oleh `UtangPiutangSaldoService`.
- Nama pihak pada deskripsi aktivitas ditampilkan sebagai konteks transaksi, bukan sebagai entitas baru.

## Konfirmasi dan rekomendasi keputusan

### 1. Backfill Sumber Dana untuk data lama — dikonfirmasi

Data Utang/Piutang lama hanya diisi metadata `sumber_dana_id` menggunakan Sumber Dana default pengguna. Backfill tidak mengubah nilai saldo pada data lama.

### 2. Rekonsiliasi saldo historis — dikonfirmasi

Dampak saldo hanya berlaku ke depan sejak fitur diterapkan. Saldo historis tidak direkonstruksi dari seluruh data Utang/Piutang lama.

Konsekuensinya:

- Migration hanya mengisi relasi Sumber Dana.
- Perubahan atau penghapusan data lama setelah fitur aktif harus mengikuti aturan saldo baru.
- Test harus membedakan data hasil backfill yang tidak mengubah saldo dengan data baru yang mengubah saldo.

### 3. Perubahan Sumber Dana pada data induk — dikonfirmasi

Detail boleh memiliki Sumber Dana yang berbeda dari Sumber Dana pada data induk.

Implementasi yang disarankan:

- `utang_piutang.sumber_dana_id` diperlakukan sebagai Sumber Dana default untuk detail baru dan metadata induk.
- `utang_piutang_detail.sumber_dana_id` menjadi sumber kebenaran untuk dampak saldo masing-masing aktivitas.
- Mengubah Sumber Dana induk tidak memindahkan atau mengubah Sumber Dana detail yang sudah ada.
- Mengubah Sumber Dana detail tetap membalikkan dampak dari Sumber Dana lama dan menerapkannya ke Sumber Dana baru.

### 4. Tampilan pada daftar Transaksi — rekomendasi

Terapkan pada **Fase 4**, setelah atribut Sumber Dana, service saldo, dan alur form Utang/Piutang stabil.

Alasannya:

- Menghindari record representasi yang dibuat sebelum aturan saldo final.
- Mengurangi risiko saldo terhitung dua kali.
- Memudahkan pengujian karena sumber aktivitas dan relasi detail sudah tersedia.
- Fase 3 tetap dapat diselesaikan sebagai fitur Utang/Piutang yang berdampak ke saldo tanpa menunggu integrasi daftar Transaksi.

### 5. Penghapusan Sumber Dana yang masih dipakai — rekomendasi: tolak

Sumber Dana yang masih direferensikan oleh Utang/Piutang sebaiknya tidak dipindahkan otomatis.

Aturan yang disarankan:

- Tolak penghapusan jika masih digunakan oleh `utang_piutang` atau `utang_piutang_detail`.
- Minta pengguna mengubah Sumber Dana pada data terkait terlebih dahulu.
- Tetap gunakan soft delete dan pertahankan histori relasi.
- Perilaku ini lebih aman karena pemindahan otomatis dapat mengubah histori dan dampak saldo tanpa konfirmasi pengguna.

Perlu diselaraskan dengan alur penghapusan Sumber Dana yang sudah memiliki opsi pemindahan saldo. Pemindahan saldo tidak boleh otomatis memindahkan referensi Utang/Piutang tanpa aturan dan konfirmasi terpisah.

### 6. Hak akses pengguna — rekomendasi: ikuti aturan transaksi biasa

Gunakan aturan `dapatMengelolaTransaksiPadaDompet()`/Sumber Dana yang sudah berlaku:

- Pengguna hanya dapat memilih dan mengubah Sumber Dana yang dapat dikelolanya.
- Akun reguler mengikuti batas Sumber Dana yang tersedia untuk akun reguler.
- Akun Premium mengikuti akses Sumber Dana yang tersedia selama masa aktif.
- Admin tidak mengelola data pengguna pada alur publik.
- Validasi hak akses harus dilakukan kembali di server, bukan hanya menyaring opsi Select.

Dengan begitu, Utang/Piutang konsisten dengan transaksi biasa dan tidak membuka jalur akses baru.

### 7. Ekspor dan laporan — rekomendasi: ikut laporan dan ekspor

Aktivitas Utang/Piutang sebaiknya ikut tampil pada laporan serta ekspor PDF dan Excel setelah integrasi daftar Transaksi stabil.

Rekomendasi implementasi:

- Tambahkan penanda sumber aktivitas pada rincian laporan.
- Bedakan transaksi biasa dan aktivitas Utang/Piutang secara jelas.
- Jangan masukkan record representasi sebagai dampak saldo kedua kali.
- Tambahkan test ekspor untuk memastikan aktivitas tampil dan nilai saldo tidak berubah ganda.

Jika cakupan MVP perlu dipersempit, UI daftar Transaksi dapat diselesaikan lebih dahulu; ekspor menjadi sub-tugas lanjutan dalam Fase 4 tanpa mengubah model saldo.

### 8. Tipe aktivitas pada daftar Transaksi — rekomendasi: empat jenis

Gunakan empat label aktivitas yang jelas:

- **Utang** untuk aktivitas `tambah` pada induk bertipe utang.
- **Pembayaran Utang** untuk aktivitas `kurang` pada induk bertipe utang.
- **Piutang** untuk aktivitas `tambah` pada induk bertipe piutang.
- **Pembayaran Piutang** untuk aktivitas `kurang` pada induk bertipe piutang.

Empat label lebih mudah dipahami pengguna, lebih akurat untuk filter dan laporan, serta tetap dapat dikelompokkan menjadi Utang atau Piutang melalui filter sumber aktivitas.

## Dampak keputusan terhadap fase pengerjaan

- Fase 1: backfill hanya mengisi metadata Sumber Dana dan tidak mengubah saldo historis.
- Fase 2: service hanya menerapkan dampak pada operasi baru atau perubahan/penghapusan setelah fitur aktif.
- Fase 3: Sumber Dana induk menjadi default; Sumber Dana detail tetap independen.
- Fase 4: integrasi daftar Transaksi dan ekspor menggunakan empat label aktivitas serta tidak mengubah saldo dua kali.
- Fase 5: dokumentasi harus menjelaskan bahwa saldo historis tidak direkonstruksi dan penghapusan Sumber Dana yang masih direferensikan ditolak.


