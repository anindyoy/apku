n# Rangkuman Fitur Aplikasi APKu

APKu adalah aplikasi web untuk mencatat dan memantau keuangan pribadi melalui kas dan sumber dana. Aplikasi menyediakan pencatatan transaksi, laporan, pengelolaan utang-piutang, serta administrasi akun.

Dokumentasi dipisahkan berdasarkan tanggung jawab: backend mencakup aturan bisnis, hak akses, validasi, penyimpanan, dan proses server; frontend mencakup halaman, tampilan, navigasi, dan interaksi pengguna.

## Backend

Aturan bisnis dan pemrosesan data aplikasi.

### 1. Akun dan autentikasi

- Registrasi dan login pengguna, dengan verifikasi Cloudflare Turnstile Managed pada form dan validasi server hanya di environment production.
- Verifikasi alamat email.
- Lupa dan reset password.
- Email verifikasi akun, email reset kata sandi, pesan validasi formulir, status autentikasi, dan navigasi halaman bawaan Laravel ditampilkan dalam bahasa Indonesia. Tampilan email verifikasi akun menggunakan template HTML responsif dengan logo aplikasi APKu, aksen warna teal, sapaan nama penerima, tombol aksi verifikasi, catatan masa berlaku tautan 60 menit, tautan alternatif cadangan, dan versi teks polos (plain text).
- Pengingat perpanjangan masa aktif pada H-30 dan H-7 sebelum masa aktif berakhir. Pengguna dengan trial Premium aktif dilewati dari pengingat bawaan dan memakai pengingat khusus trial H-7 serta H-1.
- Akun admin awal dibuat saat migration menggunakan password dari `ADMIN_PASSWORD` pada environment.
- Penyimpanan perubahan profil pengguna: nama, email, nomor HP, penggunaan aplikasi, dan password.
- Pilihan paket dari landing page dibawa selama alur registrasi: tamu menyimpan `paket_dipilih_id` di session lewat `GET /beli/{paket}`, lalu hook registrasi memindahkannya ke kolom `users.paket_langganan_dipilih_id` setelah akun dibuat sehingga tetap terbawa melewati verifikasi email di perangkat atau browser lain. Akun lama yang masuk dengan session paket dipindahkan ke kolom yang sama oleh middleware onboarding. Hanya ID paket aktif yang disimpan; harga, voucher, dan total tetap dihitung ulang di server.

### 2. Onboarding pengguna baru

- Pengaturan awal hanya dapat diakses setelah alamat email pengguna terverifikasi; pengguna baru yang belum verifikasi email diarahkan ke prompt verifikasi email terlebih dahulu tanpa dialihkan paksa ke onboarding.
- Pengaturan awal disajikan dalam 1 halaman form yang mencakup pembuatan kas utama beserta deskripsi, sumber dana utama, saldo awal, serta kategori pemasukan dan pengeluaran yang sering digunakan.
- Saat mencatat saldo awal pada kas utama, pengguna memilih **Pemasukan baru** (saldo awal dicatat sebagai transaksi pemasukan pada kas utama dengan sumber dana utama) atau **Transfer dari kas lain** (saldo awal dipindahkan dari kas lain milik pengguna, menciptakan pasangan transfer kas). Pada sumber dana utama, opsi adalah **Pemasukan baru** (pada kas utama dengan sumber dana utama) atau **Transfer dari sumber dana lain** (pindahkan saldo dari sumber dana lain).
- Opsi default adalah **Pemasukan baru**; opsi transfer hanya muncul jika saldo awal lebih dari nol dan pengguna memiliki kas/sumber dana lain yang dapat dikelola.
- Setelah pengaturan awal selesai disimpan, pengguna dengan `paket_langganan_dipilih_id` yang masih aktif diarahkan ke halaman Langganan dengan modal Konfirmasi order terbuka (`Langganan?paket={id}`); tanpa pilihan valid, tujuan default dasbor dipakai. Paket yang dinonaktifkan selama onboarding diabaikan tanpa menggagalkan onboarding.

### 3. Pengelolaan transaksi

- Mencatat pemasukan dan pengeluaran.
- Legenda di atas tabel Transaksi menjelaskan ikon dan warna: Pengeluaran merah, Pemasukan hijau, Transfer antar kas biru, dan Transfer antar sumber dana kuning. Legenda mendukung mode terang/gelap dan membungkus pada layar sempit.
- Form transaksi menyediakan pembuatan kategori langsung dari pilihan Kategori untuk semua pengguna non-admin; kategori otomatis terhubung ke kas yang dipilih dan tipe awal mengikuti jenis transaksi.
- Pengguna Premium aktif dapat membuat kas dan sumber dana dari pilihan pada form transaksi. Kas baru dimulai dengan saldo nol dan seluruh kategori milik pemilik kas otomatis dihubungkan; sumber dana baru dimulai dengan saldo nol. Opsi ini tetap mematuhi kuota akun dan validasi nama unik.
- Transaksi baru memengaruhi saldo secara default. Transfer kas hanya memengaruhi saldo kas asal dan tujuan, sedangkan Sumber Dana pencatatannya tidak berubah; pengecualian tanpa dampak saldo tersedia untuk import riwayat.
- Aktivitas Utang/Piutang tampil pada daftar Transaksi melalui satu record representasi per detail. Label dan warnanya membedakan Utang, Pembayaran Utang, Piutang, dan Pembayaran Piutang dari Pemasukan/Pengeluaran biasa. Record representasi memakai `pengaruhi_saldo = false`, tidak menyediakan aksi Ubah/Hapus transaksi biasa, dan perubahannya tetap dilakukan dari menu Utang atau Piutang.
- Filter sumber aktivitas (semua, transaksi biasa, Utang, Piutang), filter Sumber Dana, serta pencarian nama pihak tersedia pada daftar Transaksi. Ekspor laporan menampilkan label aktivitas pada rincian tanpa menjadikan representasi dampak saldo kedua dalam ringkasan arus kas.
- Mengubah dan menghapus transaksi sesuai hak akses.
- Baris transaksi yang dapat dikelola membuka modal Ubah saat diklik; aksi Ubah pada baris tetap tersedia.
- Pada mode terang, latar baris pada daftar Transaksi, Pencarian Transaksi, dan transaksi terbaru di Dashboard dibedakan menurut tipe: pemasukan hijau, pengeluaran merah, transfer kas biru, dan transfer sumber dana kuning; teks data hitam. Pada mode gelap, latar baris bergantian hitam dan abu-abu, sedangkan teks mengikuti warna tipe transaksi.
- Tombol aksi transaksi tampil berbentuk pil dengan latar dan garis tepi berwarna sesuai aksi: peringatan kuning, Ubah biru, dan Hapus merah; garis tipis memisahkan setiap baris.
- Saldo per baris pada daftar transaksi mengikuti saldo kas dan sumber dana tersimpan serta dampak transaksi menurut tanggal; penghapusan transaksi di tengah riwayat memperbarui saldo baris berikutnya, termasuk saat daftar difilter.
- Filter periode, kas milik pengguna yang login, dan sumber dana pada daftar transaksi berada dalam panel Filter transaksi yang tertutup saat halaman pertama dibuka dan dapat dibuka sesuai kebutuhan. URL daftar transaksi dengan ID filter kas atau sumber dana yang tidak dapat diakses dialihkan ke `/app/transaksi` tanpa filter.
- Pada layar desktop, header dan isi tabel Transaksi serta transaksi terbaru di Dashboard sejajar: Tipe, Tanggal, Kas, Sumber dana, Kategori / rincian, dan Nominal. Transfer menampilkan asal → tujuan pada rincian dan tanda — pada Kas; transfer sumber dana juga menampilkan — pada Sumber dana, sedangkan transfer antar kas menampilkan - pada Sumber dana. Nominal pemasukan bertanda +, pengeluaran −, dan transfer tanpa tanda. Header dan isi tabel Pencarian Transaksi sejajar: Tipe, Tanggal, Kas, Kategori, dan Nominal. Kolom ringkasan Transaksi hanya tampil di layar kecil.
- Pada layar mobile, daftar Transaksi, hasil Pencarian Transaksi, dan lima transaksi terbaru di Dashboard menampilkan jenis, nominal, kategori, tanggal, deskripsi, kas, dan sumber dana secara ringkas tanpa perlu menggeser tabel. Transaksi biasa menampilkan baris atribut "Kas: … • Sumber dana: …", sedangkan atribut kas dan sumber dana disembunyikan pada kartu transfer. Pada kartu transfer mobile, jenis transaksi hanya tampil di baris atas dan baris kedua cukup menampilkan asal → tujuan beserta tanggal, tanpa mengulang jenis transaksinya. Transaksi pada kas kolaborasi diberi badge violet "Kas kolaborasi" berikon pengguna di samping jenis transaksi pada kartu mobile, dan keterangan "Kas kolaborasi" di bawah nama kas pada tampilan desktop (pada Pencarian Transaksi menyusul keterangan sumber dana). Badge tampil untuk transaksi pada kas milik pengguna lain yang dibagikan kepada pengguna yang login, siapa pun pencatatnya, serta transaksi yang dicatat pengguna lain pada kas milik pengguna yang login yang sedang atau pernah dikolaborasikan dengan akun lain. Kartu mobile juga menampilkan keterangan "Dicatat oleh: …" bila pencatatnya bukan pengguna yang login dan kas sedang atau pernah dikolaborasikan, selaras keterangan di bawah tanggal pada tampilan desktop. Jika filter kas atau sumber dana aktif, ringkasan mobile juga menampilkan saldo akhir untuk filter yang dipilih. Rincian lain tersedia melalui aksi Ubah jika hak akses memungkinkan.
- Daftar Transaksi, hasil Pencarian Transaksi, dan lima transaksi terbaru di Dashboard menyatukan pasangan transfer kas dan sumber dana berdasarkan `transfer_code` menjadi satu baris/kartu, baik di desktop maupun mobile. Baris keluar menjadi wakil; jika filter, pencarian, atau batas transaksi terbaru hanya cocok dengan sisi masuk, sisi masuk tetap tampil. Pencatatan saldo tetap memakai dua transaksi terpisah.
- Transfer saldo antar-kas.
- Pemindahan saldo antar-sumber dana.
- Import massal transaksi pemasukan dan pengeluaran melalui file CSV atau XLSX.
- Modal import transaksi menyediakan unduhan contoh template XLSX sebelum pengguna mengunggah file. Template memuat tiga baris data transaksi dengan deskripsi terisi maupun kosong; nilai buku kas dan sumber dananya sesuai opsi milik pengguna yang ditampilkan di kolom referensi setelah satu kolom pemisah, bersama kategori pemasukan/pengeluaran. Baris referensi tidak dihitung sebagai transaksi saat file diimpor.
- Kolom kategori pada import bersifat opsional; nilai kosong diimpor sebagai transaksi tanpa kategori. Kategori dicari pada kas di baris yang sama. Kategori yang belum tersedia dapat dibuat otomatis, dan kategori yang belum terhubung dapat dihubungkan ke kas pada baris transaksinya, setelah konfirmasi pengguna. Perubahan ini ikut dibatalkan jika import transaksi gagal.
- Seluruh baris import disimpan secara atomik. Pengguna dapat memilih apakah import memperbarui saldo kas dan sumber dana; pilihan aktif secara default. Riwayat yang diimpor tanpa dampak saldo tetap tampil sebagai transaksi dan tidak mengubah saldo saat diubah, dihapus, atau saat batch dibatalkan. Riwayat impor tanpa dampak saldo tetap terhitung pada pemasukan, pengeluaran, akumulasi, serta ringkasan dan rincian kategori halaman Laporan (termasuk ekspor), tetapi tidak mengubah saldo awal dan saldo akhir laporan; akibatnya pada periode yang berisi impor seperti itu, saldo awal ditambah akumulasi dapat berbeda dari saldo akhir sebesar akumulasi impor tersebut.
- Import mengikuti kepemilikan dan hak pengelolaan kas, sumber dana, serta kategori pengguna. File yang sama tidak dapat diimpor lebih dari sekali.
- Batch import yang masih lengkap dapat dibatalkan secara atomik. Seluruh transaksi dalam batch dihapus dan dampaknya pada saldo kas serta sumber dana dipulihkan jika opsi pembaruan saldo diaktifkan.
- File dari batch yang sudah dibatalkan dapat diimpor kembali tanpa membuat catatan batch duplikat.
- File hingga 1.000 baris diproses langsung, sedangkan file 1.001–10.000 baris diproses melalui antrean privat.
- File import dibatasi maksimal 10 MB dan berkas antrean dihapus dari penyimpanan privat setelah selesai atau gagal diproses.
- Worker antrean memprioritaskan queue `import-transaksi`; batas retry disetel lebih panjang daripada batas waktu job agar batch yang masih berjalan tidak diproses ganda.
- Import belum mendukung transfer saldo antar-kas atau pemindahan saldo antar-sumber dana.
- Beberapa pengguna dapat mencatat transaksi pada kas yang sama melalui peran Editor.
- Setiap transaksi menyimpan identitas pengguna yang mencatatnya.
- Editor menggunakan sumber dana miliknya sendiri dan kategori milik kas bersama, dapat mengelola kategori kas tersebut, serta hanya dapat mengubah atau menghapus transaksi buatannya.
- Informasi sumber dana anggota lain disamarkan pada daftar transaksi, pencarian, laporan, dan hasil ekspor.
- Transfer kas menentukan sumber dana pencatatan secara otomatis tanpa mengubah saldo sumber dana, sedangkan transfer sumber dana menentukan kas pencatatan secara otomatis tanpa mengubah saldo kas. Transaksi pada kas terbatas tidak dapat diubah atau dihapus.
- File import divalidasi sebelum disimpan.
- Header file import dibaca otomatis dan mendukung pemetaan nama kolom yang berbeda ke kolom transaksi.

### 4. Kas

- Membuat, melihat, dan mengubah kas.
- Tipe kas terdiri dari **Kas Biasa** (`is_tabungan = false`) dan **Kas Tabungan** (`is_tabungan = true`). Fitur Kas Tabungan hanya dapat dibuat atau diubah oleh pengguna dengan status akun Premium aktif (termasuk masa trial). Pengguna akun reguler atau yang masa aktifnya telah kedaluwarsa hanya dapat membuat atau memperbarui kas sebagai Kas Biasa.
- Kas Tabungan mendukung penetapan target nominal tabungan (`goal`) minimal Rp 10.000 dan tenggat waktu pencapaian (`tanggal_goal`) pada hari ini atau di masa mendatang.
- Pengguna dapat mengubah tipe kas sewaktu-waktu meskipun kas sudah memiliki transaksi. Saat Kas Tabungan diubah menjadi Kas Biasa, nilai target dan tenggat waktu tetap tersimpan di database tetapi disembunyikan dari form dan tampilan antarmuka.
- Kas utama/default selalu ditempatkan pada urutan pertama di dalam kelompoknya. Pada daftar resource Kas, seluruh kas milik sendiri ditampilkan lebih dahulu, kemudian kas kolaborasi; di dalam masing-masing kelompok tetap mengutamakan Kas Biasa sebelum Kas Tabungan dan diurutkan berdasarkan abjad nama kas (`urutanTabungan`). Dashboard dan dropdown pilihan kas tetap memakai urutan kas yang sesuai konteks aksesnya.
- Daftar kas menyediakan filter Kepemilikan kas untuk menampilkan hanya kas milik sendiri atau hanya kas kolaborasi yang dibagikan oleh pengguna lain; tanpa filter, kedua jenis kas ditampilkan.
- Kas milik pengguna dapat dinonaktifkan hanya jika bukan kas utama, saldonya Rp0, dan tidak memiliki produk tabungan emas. Kas nonaktif tetap terlihat pada daftar tetapi tidak tersedia untuk transaksi atau tabungan emas; kas harus diaktifkan kembali sebelum digunakan. Pemilihan kas utama tersedia pada menu aksi, dan kas utama harus diganti sebelum kas tersebut dapat dinonaktifkan.
- Kuota Reguler menghitung kas aktif saja. Kas bersama tidak dihitung; mengaktifkan kembali kas tidak diblokir ketika kuota aktif telah penuh.
- Pada daftar kas dan kartu kas di dashboard, Kas Tabungan menampilkan badge penanda, persentase pencapaian saldo terhadap target nominal, progres bar visual, serta status tenggat waktu (**Tercapai** jika saldo telah mencapai atau melampaui target, **Terlewat** jika melewati batas tanggal tenggat, **Mendekati** jika tersisa 14 hari atau kurang, atau **Berjalan** jika masih dalam periode normal dengan estimasi kebutuhan tabungan per bulan). Jika masa aktif Premium pengguna berakhir, progres tabungan tidak dihitung dan status tenggat tidak ditampilkan.
- Pengguna dapat mengatur apakah saldo Kas Tabungan diikutsertakan dalam akumulasi Total Saldo Kas atau dipisahkan melalui aksi modal Pengaturan Tampilan di halaman Kas (`hitung_tabungan_di_total`, default aktif). Saat dinonaktifkan, label total saldo pada dashboard dan ringkasan transaksi beralih menjadi "Total saldo kas biasa" dan total saldo hanya menjumlahkan kas biasa milik pengguna.
- Pengguna dapat mengaktifkan **Pemeriksaan keseimbangan saldo** secara manual di Setting > Akun Saya (default nonaktif). Dashboard membandingkan total saldo kas milik pengguna dengan total saldo sumber dana miliknya; cakupan kas mengikuti pengaturan apakah Kas Tabungan ikut dihitung. Dashboard menampilkan status seimbang atau selisih dan tautan ke Cocokkan Saldo. Pemeriksaan hanya membaca saldo tersimpan dan tidak mengubah transaksi atau saldo.
- Menentukan kas utama/default.
- Menghapus kas kosong secara langsung.
- Memindahkan seluruh transaksi dan saldo ke kas lain sebelum menghapus kas yang masih berisi transaksi.
- Saat pemindahan, kategori yang belum terhubung ke kas tujuan dipetakan satu per satu ke kategori kas tujuan atau dikosongkan sesuai pilihan pengguna; kategori yang sudah terhubung ke kas tujuan dipertahankan.
- Form tambah dan ubah kas menyediakan daftar centang **Kategori** serta pilihan **Aktifkan di semua kategori** untuk menghubungkan atau menyesuaikan kategori yang dapat digunakan pada kas tersebut. Daftar centang kategori otomatis tersusun dalam 2 kolom jika pilihannya lebih dari 5 item agar formulir tetap ringkas. Pada form ubah, kategori yang sudah terhubung terisi otomatis, dan melepas kategori yang masih dipakai transaksi diblokir demi menjaga konsistensi data.
- Melalui fitur **Kolaborator Kas**, hanya pemilik dengan masa aktif premium yang masih berlaku dapat membuat kolaborasi kas, baik kepada pengguna APKu lain yang sudah terdaftar dan terverifikasi maupun melalui link publik. Tombol tambah tidak tersedia untuk akun reguler atau premium kedaluwarsa, dan pembuatan juga ditolak oleh otorisasi server. Kolaborasi yang sudah ada tetap dapat dikelola dan dicabut oleh pemilik.
- Email kolaborator boleh kosong untuk membuat link kas publik bertoken acak. Akses publik selalu **Viewer**, tanpa login, dan diperiksa pada setiap permintaan berdasarkan tanggal mulai serta berakhir. Mencabut akses langsung menonaktifkan link; kolaborasi dengan email tetap privat.
- Email kolaborator diketik melalui input teks tanpa daftar email pengguna. Setelah input ditinggalkan, status terdaftar ditampilkan berwarna hijau atau belum terdaftar berwarna kuning dengan keterangan akan dikirim undangan. Email terdaftar yang tidak dapat menjadi kolaborator (email sendiri, admin, atau belum terverifikasi) tetap ditolak validasi.
- Email yang belum terdaftar disimpan sebagai **undangan kolaborasi** pada tabel `undangan_kolaborasi` dan menerima email undangan berisi tautan pendaftaran bertoken acak. Tautan memprefill email pada form registrasi; akses kas baru aktif otomatis setelah penerima mendaftar dan memverifikasi email, dengan peran serta jangka waktu sesuai undangan. Setiap email hanya dapat diundang sekali per kas, dan undangan dihapus setelah diaktifkan sehingga token tidak dapat dipakai ulang.
- Kolaborator memiliki peran **Viewer** atau **Editor**, dengan masa akses yang dapat dijadwalkan atau dibatasi. Input **Mulai Berlaku** dan **Berakhir Pada** menggunakan tanggal saja tanpa jam; tanggal berakhir opsional dan harus setelah tanggal mulai.
- Viewer dapat melihat transaksi dan laporan buku bersama, sedangkan editor juga dapat mencatat transaksi.
- Kas bersama tidak dihitung sebagai kuota kas milik kolaborator.
- Pemilik dapat mengubah peran atau mencabut akses kolaborator kapan saja.
- Satu kas dapat memiliki beberapa tabungan emas logam mulia dengan label emas (contoh: Emas Antam), tanpa atribut kadar. Berat mendukung maksimal empat angka desimal dan saat pembuatan dicatat sebagai saldo awal tanpa modal. Saldo awal dapat dicatat oleh pemilik untuk tabungan yang beratnya masih nol.
- Layanan internal pembelian dan penjualan emas beserta riwayatnya tetap tersedia; pembelian mengurangi saldo rupiah kas dan sumber dana, sedangkan penjualan menambah saldo rupiah secara atomik.
- Modal emas mencakup harga dasar, biaya cetak, premium pecahan, administrasi, dan biaya transaksi.
- Pengguna dapat mengambil harga buyback emas dari endpoint publik, menggunakan snapshot terakhir ketika layanan gagal, atau menyimpan harga manual privat untuk kas terkait.
- Admin dapat mengubah URL API, URL sumber, timeout (1–60 detik), dan durasi cache harga emas (1–168 jam) melalui halaman **Harga Emas** di cluster Pengaturan. Nilai disimpan di database dan berlaku global; kolom kosong mengikuti default `services.harga_emas`. Perubahan pengaturan membatalkan cache harga terkait dan digunakan pada permintaan berikutnya.
- Admin dapat mengaktifkan atau menonaktifkan fitur tabungan emas bagi pengguna melalui saklar (toggle) di halaman Setting (**General Setting** dan **Harga Emas**) pada cluster Pengaturan, dengan status awal nonaktif (default inactive). Saat nonaktif, submenu Tabungan Emas serta aksi cek nilai emas dan harga emas manual pada kas disembunyikan dan diblokir dari pengguna non-admin.
- Admin dapat menyimpan nomor WhatsApp kontak admin (format internasional tanpa `+`, contoh: `628xxx`) melalui halaman **General Setting** di cluster Pengaturan. Nomor disimpan di `application_settings` (key `kontak`) dan ditampilkan bersama pertanyaan kendala/masalah verifikasi email sebagai tombol bantuan WA pada halaman verifikasi email. Jika nomor belum diisi, tombol WA tidak ditampilkan.
- Kestabilan endpoint harga emas dipantau setiap hari oleh scheduler Laravel melalui command `harga-emas:pantau`, yang memvalidasi ketersediaan, waktu respons, struktur data, dan kesegaran harga buyback. Kegagalan pemantauan mengirim notifikasi melalui Telegram jika kredensial tersedia. Workflow GitHub Actions tetap dapat dijalankan manual untuk smoke test endpoint.
- Setelah pemantauan berhasil, workflow menghapus run sukses sebelumnya agar daftar GitHub Actions tidak menumpuk. Run terbaru dan seluruh run gagal tetap disimpan; kegagalan pembersihan tidak menggagalkan hasil pemantauan.
- Kas yang masih memiliki emas hanya dapat dihapus setelah tabungan emasnya ikut dipindahkan ke kas lain milik pengguna yang sama.
- Tanggal pembelian tabungan emas menggunakan `created_at` dan tidak boleh di masa depan. Total gram per kas tetap menghitung seluruh tabungan dalam kas saat pencarian atau pergantian halaman.
- Perhitungan nilai emas tidak mencatat perubahan harga sebagai transaksi.
- Saat membuat kas baru dengan saldo awal lebih dari nol, pengguna memilih cara pencatatan saldo awal: **Pemasukan baru** (saldo awal dicatat sebagai transaksi pemasukan pada kas baru dengan sumber dana yang dipilih, default sumber dana utama) atau **Transfer dari kas lain** (saldo awal dipindahkan dari kas lain milik pengguna, menciptakan pasangan transfer kas asal dan kas baru). Opsi transfer hanya tersedia jika pengguna memiliki kas lain yang dapat dikelola.
- Kas yang dibuat dari form transaksi maupun halaman Kas mencatat saldo awal sebagai transaksi dengan deskripsi **Kas baru dibuat** untuk opsi Pemasukan baru, atau menciptakan pasangan transfer untuk opsi Transfer dari kas lain.

### 5. Sumber Dana

- Membuat dan mengubah sumber dana sebagai tempat uang disimpan, misalnya uang tunai, rekening bank, atau saldo e-wallet. Form menjelaskan arti sumber dana, memberi contoh nama seperti Tunai di rumah, BCA, dan GoPay, serta menyediakan input saldo hanya saat membuat baru. Pada form ubah, input saldo dinonaktifkan dengan keterangan agar penyesuaian saldo dilakukan melalui Cocokkan saldo. Pilihan jenis ditampilkan sebagai Tunai, Rekening bank, E-wallet, dan Lainnya.
- Nama sumber dana harus unik di antara sumber dana aktif milik pengguna yang sama; nama dari sumber dana yang sudah dihapus dapat digunakan kembali.
- Menjadikan sumber dana tertentu sebagai sumber dana default.
- Sumber dana default selalu ditempatkan pada urutan pertama di daftar dan pilihan sumber dana; sumber dana lainnya diurutkan berdasarkan abjad.
- Sumber dana non-utama dapat dinonaktifkan saat saldonya tepat Rp0. Sumber dana nonaktif tetap terlihat di daftar, tidak tersedia pada pilihan transaksi, dan dapat diaktifkan kembali; sumber dana utama harus diganti terlebih dahulu. Kuota Reguler hanya menghitung sumber dana aktif, dan pengaktifan kembali tidak diblokir oleh kuota.
- Memindahkan saldo ke sumber dana lain sebelum menghapus sumber dana. Sumber dana yang masih direferensikan oleh Utang/Piutang ditolak, baik penghapusan tanpa transfer maupun setelah pemindahan saldo; pengguna harus mengubah Sumber Dana pada data terkait terlebih dahulu. Penghapusan tetap memakai soft delete agar histori relasi tersedia.
- Pencocokan baru dapat dibuat melalui tombol **Tambah pencocokan** pada daftar Cocokkan Saldo, tombol **Cocokkan saldo** di setiap kartu Sumber Dana, atau tombol pencocokan massal pada header halaman Sumber Dana. Form menjelaskan bahwa pengguna membandingkan saldo tercatat di APKu dengan jumlah uang yang benar-benar dimiliki. Pencocokan dari kartu hanya mencakup sumber dana tersebut dan pilihan kas dibatasi pada kas yang memiliki transaksinya. Pencocokan dari header memungkinkan memilih satu kas dan memeriksa semua sumber dana yang memiliki transaksi pada kas tersebut.
- Pencocokan menyimpan snapshot saldo aplikasi, saldo riil, selisih, tanggal, kas pencatatan, dan catatan pencocokan opsional. Catatan lama pada rincian pencocokan tetap dipertahankan.
- Form pencocokan menempatkan kas pencatatan, tanggal, dan catatan pencocokan dalam grid tiga kolom pada layar lebar; catatan pencocokan bersifat opsional.
- Pada tiap rincian pencocokan, input sumber dana, saldo aplikasi, dan saldo riil tersusun dalam tiga kolom pada layar lebar dan satu kolom pada layar sempit. Toggle **Tampilkan form hitung uang kas** berada di bawah input tersebut, hanya tampil pada baris sumber dana berjenis **Tunai**, serta menyimpan pilihan secara terpisah untuk setiap pengguna; nilai awal nonaktif. Form pencocokan tidak menyediakan input catatan sumber dana. Saat toggle aktif, input saldo riil dinonaktifkan dan nilainya diabaikan; total pecahan dihitung langsung pada form dan digunakan sebagai saldo riil saat pencocokan disimpan, termasuk Rp0 bila tidak ada pecahan yang dihitung. Input pecahan uang kertas tersusun dalam dua kolom pada layar lebar. Total kas dan tombol **Ulangi** berdampingan dalam dua kolom pada layar lebar. Toggle **Uang Logam** menampilkan atau menyembunyikan pecahan koin dan nonaktif secara default. Tombol ulangi mengembalikan hitungan ke awal. Saat penghitung tidak digunakan, saldo riil dapat dimasukkan manual; sumber dana jenis lain selalu menggunakan input manual.
- Selisih positif pencocokan dicatat sebagai pemasukan dan selisih negatif sebagai pengeluaran tanpa kategori pada kas yang dipilih. Transaksi ini dikenali dari relasinya ke pencocokan dan tampil dengan label **Penyesuaian Saldo** pada daftar, laporan, dan ekspor.
- Sumber dana tanpa selisih tetap tercatat dalam riwayat pencocokan tanpa membuat transaksi penyesuaian.
- Seluruh penyesuaian dalam satu pencocokan disimpan secara atomik dan dibatalkan jika saldo berubah selama proses pencocokan.
- Transaksi penyesuaian saldo dapat diubah dan dihapus langsung seperti transaksi biasa. Menghapus penyesuaian turut menghapus rincian pencocokannya dari riwayat; snapshot saldo aplikasi pada induk pencocokan tetap tersimpan. Koreksi saldo juga tetap dapat dilakukan melalui pencocokan baru.
- Saat membuat sumber dana baru dengan saldo awal lebih dari nol, pengguna memilih cara pencatatan saldo awal: **Pemasukan baru** (saldo awal dicatat sebagai transaksi pemasukan pada kas utama dengan sumber dana baru) atau **Transfer dari sumber dana lain** (saldo awal dipindahkan dari sumber dana lain milik pengguna, menciptakan pasangan transfer sumber dana asal dan sumber dana baru). Opsi transfer hanya tersedia jika pengguna memiliki sumber dana lain yang dapat dikelola.
- Sumber dana yang dibuat dari form transaksi maupun halaman Sumber Dana mencatat saldo awal sebagai transaksi dengan deskripsi **Sumber dana baru dibuat** untuk opsi Pemasukan baru, atau menciptakan pasangan transfer untuk opsi Transfer dari sumber dana lain.

### 6. Kategori transaksi

- Menggunakan kategori sebagai klasifikasi transaksi yang opsional dan bahan ringkasan laporan. Transaksi tanpa kategori tampil sebagai **Tanpa kategori**; transfer kas dan transfer sumber dana selalu tanpa kategori.
- Kategori terikat pada kas melalui tabel `kategori_kas`: transaksi hanya dapat memakai kategori yang terhubung ke kasnya, dan satu kategori dapat dipakai di beberapa kas milik pemilik yang sama.
- Kategori dimiliki pemilik kas (`user_id`) dan mencatat pembuatnya (`dibuat_oleh`). Pemilik dan Editor aktif dapat menambah, mengubah, melepas, dan menghapus kategori kas; Editor hanya dapat mengubah atau menghapus kategori yang seluruh kasnya dapat ia sunting. Viewer hanya melihat.
- Opsi kategori pada form transaksi disimpan dalam cache per kas dan dibersihkan saat kategori atau hubungannya dengan kas berubah.
- Kolom `tipe` menerima **Pemasukan**, **Pengeluaran**, atau **Semua** (berlaku untuk kedua jenis transaksi). Setiap pengguna memiliki pengaturan pisah/gabung tipe yang hanya mengatur tampilan: memfilter dropdown kategori pada form transaksi sesuai jenisnya atau menampilkan semuanya, serta menentukan tipe default saat membuat kategori baru. Mengalihkan pengaturan ini tidak mengubah data kategori yang sudah ada. Kategori bertipe Semua selalu ikut tampil pada dropdown walau difilter sesuai tipe transaksi.

### 7. Laporan keuangan

- Ekspor laporan ke PDF berformat lanskap.
- Ekspor laporan ke Excel (`.xlsx`).
- Perhitungan laporan mengikuti periode harian, bulanan, tahunan, atau rentang tanggal khusus serta filter kas dan sumber dana. Data mencakup saldo awal, pemasukan, pengeluaran, akumulasi, saldo akhir, rincian transaksi, dan ringkasan per kategori beserta persentasenya.

### 8. Utang dan piutang

- Menyimpan nama pihak terkait, Sumber Dana wajib, nominal awal, tanggal pencatatan, dan tanggal jatuh tempo opsional.
- Daftar Utang dan Piutang tampil sebagai kartu pada mobile dan tabel pada desktop. Padding vertikal isi kartu dibuat rapat agar lebih padat. Setiap kartu memuat status, tanggal, pembaruan terakhir, pihak terkait, jatuh tempo jika tersedia, deskripsi, nominal tersisa, serta aksi Detail dan Hapus.
- Menambah nominal utang/piutang atau mencatat pembayaran. Utang menambah saldo Sumber Dana, pembayaran Utang menguranginya, Piutang menguranginya, dan penerimaan pembayaran Piutang menambahnya.
- Sumber Dana pada data induk menjadi default untuk detail baru. Sumber Dana yang dipilih pada detail menjadi sumber kebenaran dampak saldo; mengubah Sumber Dana detail membalik dampak lama dan menerapkan dampak baru dalam satu transaksi.
- Mengubah atau menghapus catatan dan detail riwayat membalik dampak saldo lama. Penghapusan induk menghapus seluruh detail beserta dampak saldonya secara atomik. Backfill Sumber Dana pada data lama hanya mengisi metadata dan tidak merekonstruksi saldo historis; aturan saldo ini berlaku untuk operasi setelah fitur aktif.
- Setiap detail memiliki satu record transaksi representasi pada daftar Transaksi. Perubahan nama pihak, nominal, tanggal, deskripsi, atau Sumber Dana memperbarui record yang sama tanpa duplikasi; penghapusan detail atau induk menghapus representasinya. Representasi tidak mengubah saldo karena saldo hanya diubah oleh `UtangPiutangSaldoService`.

### 9. Hak akses dan tipe akun

- Data pengguna biasa dibatasi otomatis agar hanya menampilkan data miliknya.
- Akun reguler tetap dapat mengelola kas utama, satu kas tambahan gratis, sumber dana utama, dan satu sumber dana tambahan gratis.
- Akun dengan masa aktif premium dapat membuat dan mengelola kas serta sumber dana tambahan.
- Admin memiliki akses lintas data untuk kebutuhan pemantauan dan administrasi.

### 10. Administrasi pengguna

Fitur berikut hanya tersedia untuk admin:

- Membuat, mengubah, dan menghapus pengguna.
- Tipe akun ditampilkan di UI (tabel dan form) menggunakan huruf kapital di awal. Pada halaman edit pengguna, email, masa aktif, tipe akun, dan waktu verifikasi email hanya ditampilkan dan tidak dapat diubah admin (dikunci juga di sisi server); nilai tersebut berubah lewat alur masing-masing, misalnya verifikasi email manual, persetujuan langganan, atau aktivasi trial. Saat membuat pengguna baru, admin tetap dapat mengisi nilai awalnya.
- Memverifikasi alamat email pengguna secara manual (individual maupun massal).
- Melihat waktu login terakhir setiap pengguna pada daftar pengguna; nilai diperbarui otomatis oleh listener event `Login` setiap pengguna berhasil login dan ditampilkan sebagai deskripsi pada kolom status verifikasi (teks "Login terakhir: ..." atau "Belum pernah login" untuk pengguna yang belum pernah login).
- Pada environment `local`, admin dapat memakai aksi **Masuk sebagai pengguna** di daftar pengguna untuk meninjau aplikasi sebagai akun non-admin. Aksi tidak tersedia di environment lain dan akun admin tidak dapat menjadi target.
- API dashboard admin pada `GET /api/admin/dashboard` mengembalikan agregat statistik administrasi yang sama dengan widget Dashboard Admin (jumlah pengguna non-admin, premium aktif, langganan menunggu verifikasi, trial aktif, dan total trial). Endpoint wajib diakses dengan bearer token Sanctum (personal access token) milik admin yang memiliki ability `admin-dashboard`; token tanpa ability atau milik non-admin ditolak dengan status 403, tanpa token 401.

### 11. Fitur pendukung

- Opsi input pilihan yang berasal dari data master disimpan dalam cache selama 3 hari dan otomatis diperbarui ketika entitas terkait ditambah, diubah, atau dihapus.
- Pencatatan log dan debugging melalui Laravel Telescope serta Debugbar pada lingkungan yang sesuai.
- Notifikasi otomatis ke Telegram untuk exception yang dilaporkan pada lingkungan production apabila kredensial bot dan chat telah dikonfigurasi.

### 12. Langganan premium dan coba gratis

- Akun baru Reguler yang belum pernah memiliki `masa_aktif` maupun langganan disetujui dapat memulai **Coba Premium gratis mengikuti durasi setting** (default 30 hari, batas 1–90) dari Dashboard, halaman Langganan (tombol aksi pada header di samping tombol Buat order maupun kartu ajakan trial), atau tombol pada kartu Premium di landing page. Syaratnya email terverifikasi, nomor HP terisi, dan saklar program `trial.aktif` menyala. Tombol landing memakai label dinamis `Coba Premium gratis {durasi} hari`; tamu diarahkan ke registrasi sedangkan pengguna login diarahkan ke halaman Langganan, dan tombol disembunyikan bila program nonaktif. Aktivasi memakai kunci baris user agar klik ganda atau permintaan paralel hanya membuat satu trial, lalu akun menjadi Premium dengan `masa_aktif` inklusif (hari ini + durasi - 1). Catatan trial dipertahankan walau akun dihapus sehingga HP atau email yang sama tidak dapat dipakai ulang.
- Tombol aksi header, kartu CTA, dan seluruh informasi untuk memulai trial hanya tampil bagi pengguna yang memenuhi syarat mengambil trial; pengguna lain tidak melihat ajakan atau alasan ketidaklayakan. Modal konfirmasi menyebut manfaat, durasi, tanggal berakhir, serta peringatan kas/sumber dana tambahan akan terkunci setelah trial. Banner ajakan tampil di header Dashboard agar langsung terlihat tanpa membuka tab Langganan; banner status trial aktif tetap tampil di Dashboard (kuning pada H-7, merah pada H-1) plus badge Trial pada nama pengguna, sedangkan Akun Saya menampilkan status dan tanggal berakhir trial.
- Perintah harian `trial-premium:proses` (08:15 Asia/Jakarta) mengirim pengingat H-7 dan H-1 lalu menutup trial yang lewat `berakhir_pada` menjadi `berakhir`; akun kembali Reguler bila masa aktif tidak diperpanjang berbayar, tanpa menghapus data. Notifikasi H0, H-7, H-1, dan berakhir dikirim via email sekaligus dalam aplikasi, termasuk jumlah kas/sumber dana yang terkunci pada email penutup.
- Persetujuan langganan saat trial aktif menandai trial sebagai `dikonversi` beserta `langganan_id` dan `dikonversi_pada`; sisa trial ikut ditambahkan ke masa aktif paket karena perhitungan mulai dari masa aktif yang masih berlaku. Admin dapat membatalkan trial aktif yang mencurigakan sehingga akses Premium dari trial langsung dicabut bila belum ada masa aktif berbayar.
- Admin mengelola paket langganan yang terdiri dari label, harga minimal Rp1, durasi dalam hari, dan status aktif.
- Migration menyediakan pilihan awal aktif 1 Tahun (365 hari, Rp192.000), 9 Bulan (270 hari, Rp153.000), 6 Bulan (180 hari, Rp108.000), 3 Bulan (90 hari, Rp57.000), dan 1 Bulan (30 hari, Rp20.000) dengan basis Rp20.000 per 30 hari sehingga tingkatan hematnya 20%/15%/10%/5%/0% dari acuan 1 Bulan. Paket dengan label yang sudah ada tidak ditimpa; rollback mempertahankan data paket.
- Seeder data demo mempertahankan kelima paket bawaan tersebut saat membersihkan data demo, sehingga pilihan awal tidak hilang ketika database diseed ulang; hanya paket demo yang dihapus dan dibuat ulang.
- Admin mengelola rekening atau metode pembayaran manual, termasuk bank, dompet digital, QR, dan instruksi transfer.
- User dapat membuat beberapa order aktif dengan memilih paket dan metode pembayaran yang tersedia. Pintu masuk publik `GET /beli/{paket}` (nama `beli-paket`, `throttle:60,1`) memvalidasi paket aktif lalu mengarahkan tamu ke registrasi (pilihan disimpan di session), pengguna login yang sudah onboarding ke `Langganan?paket={id}`, pengguna login yang belum onboarding ke onboarding dengan pilihan disimpan di kolom users, dan admin ke dasbor admin tanpa order. Paket tidak valid kembali ke `/#harga` dengan pesan paket tidak tersedia.
- Modal Konfirmasi order dapat terbuka otomatis untuk paket terpilih dari query `paket` atau kolom `users.paket_langganan_dipilih_id`. Kolom dibersihkan saat modal pertama kali terbuka (termasuk saat pilihan basi), sehingga tidak muncul berulang. Paket nonaktif menampilkan notifikasi paket tidak tersedia tanpa membuka modal.
- Setelah order dibuat, invoice dibuka otomatis di tab baru dan tetap dapat dibuka ulang lewat aksi Lihat invoice pada daftar langganan. Halaman invoice hanya dapat diakses pemilik order atau admin. Nomor tujuan pada invoice ditampilkan besar, tebal, dan dapat disalin lewat tombol Salin. Pengguna non-admin juga secara otomatis dikirimi email invoice dengan rincian pembayaran lengkap dan tombol aksi Lihat Invoice.
- Detail paket, harga, durasi, dan tujuan pembayaran disimpan sebagai snapshot agar riwayat lama tidak berubah ketika data master diperbarui.
- Bukti pembayaran disimpan secara privat dan hanya dapat dilihat oleh pemilik order atau admin.
- Admin dapat menyetujui verifikasi pembayaran melalui modal konfirmasi biasa tanpa form input keterangan, atau menolak pembayaran dengan alasan penolakan pada order yang menunggu verifikasi. Pengguna non-admin menerima email notifikasi: saat disetujui, email memuat rincian paket, durasi, dan tanggal aktif baru; saat ditolak, email memuat alasan penolakan dari admin beserta tautan bantuan WhatsApp admin.
- Notifikasi email pembayaran dijalankan asynchronous pada antrean `email` dengan retry progresif (3 kali coba, backoff 1, 5, dan 15 menit), serta pelaporan peringatan kegagalan permanen ke Telegram admin tanpa membocorkan isi email atau data sensitif.
- Persetujuan mengaktifkan akun Premium atau memperpanjang masa aktif tanpa menghilangkan sisa masa aktif yang masih tersedia.
- Riwayat user hanya menampilkan order miliknya, sedangkan admin dapat melihat seluruh order.
- Order tidak kedaluwarsa otomatis. Paket dan metode pembayaran yang tidak lagi digunakan dinonaktifkan, bukan dihapus.
- Admin dapat mengelola voucher berisi label, tanggal kedaluwarsa opsional, persentase diskon, dan ketentuan pemakaian berulang.
- Satu voucher dapat memiliki banyak kode unik. Kode voucher berulang dapat dipakai berkali-kali oleh user mana pun, sedangkan kode non-berulang hanya dapat dipakai pada satu order yang tidak dibatalkan. Untuk voucher yang dapat dipakai berulang, label voucher secara otomatis diselaraskan sebagai kode voucher dan dapat langsung digunakan sebagai kode klaim saat order langganan tanpa harus membuat kode manual di modal kelola kode.
- Kode voucher, persentase, nominal diskon, dan total pembayaran disimpan sebagai snapshot order.
- Validasi bukti pembayaran menerima format JPG, JPEG, PNG, atau WebP dengan ukuran maksimal 3 MB; PDF dan SVG ditolak.

### 13. Dashboard pengguna

- Lima transaksi terbaru milik pengguna diurutkan berdasarkan tanggal transaksi, dengan ID terbaru sebagai pembeda apabila tanggal sama.
- Pengaturan visibilitas dan urutan bagian dashboard disimpan per akun dan tetap berlaku ketika halaman dibuka kembali.

### Catatan implementasi

Hook Git yang diaktifkan melalui `core.hooksPath=.githooks` menjalankan `composer update --no-interaction` jika pull/merge/rebase mengubah `composer.json` atau `composer.lock`, kemudian `php artisan migrate --force --no-interaction` jika file di `database/migrations` berubah. Kegagalan Composer menghentikan migrasi otomatis. Panduan aktivasi dan penanganan kegagalan tersedia di [docs/git-hooks.md](docs/git-hooks.md).

Seeder demo menyediakan 1–2 tabungan emas dengan saldo awal tanpa modal dan dua kolaborator kas aktif (Viewer dan Editor) untuk setiap pengguna non-admin. Setiap pengguna juga menerima akses ke dua kas pengguna lain.

Transfer kas, pemindahan saldo sumber dana, dan import transaksi pada kas bersama hanya tersedia bagi pemilik kas pada versi awal fitur kolaborasi.

## Frontend

Tampilan dan alur interaksi pengguna aplikasi.

### 1. Akun dan autentikasi

- Pengaturan profil melalui halaman **Akun Saya**, meliputi nama, nomor HP, penggunaan aplikasi, perubahan password, serta toggle personal fitur opsional Tabungan Emas dan Pemeriksaan Keseimbangan Saldo. Email ditampilkan tetapi tidak dapat diubah dari halaman ini.
- Tampilan tipe akun dengan huruf awal kapital dan masa aktif akun premium dalam format tanggal tahun-bulan-tanggal (`YYYY-MM-DD`).
- Notifikasi di dalam aplikasi.
- Halaman registrasi dengan Cloudflare Turnstile Managed hanya di production, login, verifikasi email, lupa password, dan reset password.
- Halaman verifikasi email (`/app/email-verification/prompt`) menampilkan tautan **Kembali ke halaman utama**, tombol **Hubungi admin via WhatsApp** (hanya jika nomor WA admin sudah diatur di Setting, dengan pesan otomatis yang menyertakan email pendaftar agar mudah diperiksa), dan tombol **Keluar dari akun ini** agar pengguna yang salah memasukkan email saat registrasi tidak terjebak di halaman ini.

### 2. Onboarding pengguna baru

Pengguna baru diarahkan ke form pengaturan awal 1 halaman sebelum menggunakan fitur utama. Proses ini mencakup:

- Pembuatan kas utama beserta deskripsinya.
- Pembuatan sumber dana utama.
- Pencatatan saldo awal dengan pilihan **Pemasukan baru** (default, saldo awal dicatat sebagai pemasukan pada kas utama dengan sumber dana utama) atau **Transfer dari kas lain** (untuk kas) / **Transfer dari sumber dana lain** (untuk sumber dana) jika pengguna sudah memiliki entitas lain. Opsi transfer hanya tampil jika saldo awal > 0 dan entitas lain tersedia.
- Pembuatan kategori pemasukan yang sering digunakan.
- Pembuatan kategori pengeluaran yang sering digunakan.
- Setelah form selesai disimpan, pengguna dengan pilihan paket tersimpan yang masih aktif diarahkan ke halaman Langganan dengan modal Konfirmasi order terbuka; tanpa pilihan valid, tujuan default dasbor dipakai.

### 3. Pengelolaan transaksi

- Menentukan tanggal, kas, sumber dana, nominal, dan deskripsi transaksi. Kategori opsional; pilihannya mengikuti kas yang dipilih dan dikosongkan jika tidak terhubung ke kas baru.
- Kas yang dibuat dari form transaksi maupun halaman Kas mencatat saldo awal dengan pilihan **Pemasukan baru** (default, saldo awal dicatat sebagai pemasukan pada kas baru dengan sumber dana utama) atau **Transfer dari kas lain** (saldo awal dipindahkan dari kas lain milik pengguna, menciptakan pasangan transfer kas asal dan kas baru). Opsi transfer hanya tersedia jika pengguna memiliki kas lain yang dapat dikelola. Deskripsi transaksi pemasukan adalah **Kas baru dibuat**, deskripsi transfer mengikuti nama kas asal.
- Sumber dana yang dibuat dari form transaksi mencatat saldo awal dengan pilihan **Pemasukan baru** (default, saldo awal dicatat sebagai pemasukan pada kas utama dengan sumber dana baru) atau **Transfer dari sumber dana lain** (saldo awal dipindahkan dari sumber dana lain milik pengguna, menciptakan pasangan transfer sumber dana asal dan sumber dana baru). Opsi transfer hanya tersedia jika pengguna memiliki sumber dana lain yang dapat dikelola. Deskripsi transaksi pemasukan adalah **Sumber dana baru dibuat**, deskripsi transfer mengikuti nama sumber dana asal.
- Mencatat beberapa transaksi berurutan melalui aksi **Tambah yang lain**.
- Tombol **Tambah transaksi** tetap tersedia selama pengguna memiliki kas yang dapat dikelola, termasuk ketika daftar difilter ke kas terbatas. Pilihan kas di modal hanya memuat kas yang dapat dikelola; aksi ubah dan hapus tidak tersedia untuk transaksi pada kas terbatas.
- Pemasukan, pengeluaran, transfer kas, dan transfer sumber dana dicatat melalui satu modal **Tambah transaksi**; pilihan pertama dan jenis awal form adalah Pengeluaran, lalu jenis transaksi menentukan field serta warna form. Form tersusun satu kolom pada layar sempit dan dua kolom pada layar lebar; pilihan jenis transaksi tetap memakai grid dua kolom pada semua ukuran layar, termasuk mobile agar tidak meluap ke samping. Seluruh input dan tombol submit dinonaktifkan sementara ketika perubahan jenis sedang diproses. Transfer kas hanya meminta kas asal dan tujuan, sedangkan transfer sumber dana hanya meminta sumber dana asal dan tujuan.
- Seluruh input nominal rupiah pada form aplikasi (transaksi, buku kas, sumber dana, onboarding, paket langganan, tabungan emas, utang/piutang, serta pencocokan saldo) menggunakan separator ribuan titik saat ditulis maupun ditampilkan di UI, tanpa menampilkan dua digit desimal di belakang koma.
- Modal **Ubah transaksi** pada daftar transaksi, dashboard, dan pencarian memakai dua kolom pada layar yang cukup lebar serta satu kolom pada layar sempit. Deskripsi menggunakan lebar penuh, dan input nominal menampilkan prefix **Rp** seperti form Tambah.
- Pada modal **Ubah transaksi**, kas dan sumber dana dapat diganti. Transfer kas menampilkan kas asal, kas tujuan, dan sumber dana pencatatan; transfer sumber dana menampilkan kas, sumber dana asal, dan sumber dana tujuan. Perubahan memperbarui pasangan transfer dan saldo yang dipindahkan secara atomik; transfer kas hanya mengubah saldo kas dan transfer sumber dana hanya mengubah saldo sumber dana. Kas dan sumber dana ketiga dan seterusnya tetap terlihat tetapi tidak dapat dipilih saat masa Premium tidak berlaku; aturan hak akses juga diperiksa saat penyimpanan.
- Menampilkan saldo berjalan untuk kas atau sumber dana yang sedang dipilih.
- Penanda visual pada ikon dan teks record: pemasukan berwarna hijau, pengeluaran berwarna merah, transfer kas berwarna biru, dan transfer sumber dana berwarna kuning.
- Nama kategori pada daftar transaksi selalu ditampilkan dengan huruf awal kapital.
- Tabel transaksi menggunakan lima kolom utama; informasi pencatat ditampilkan di bawah tanggal hanya pada kas yang sedang atau pernah dikolaborasikan dengan akun lain (termasuk setelah kedaluwarsa atau dicabut, tidak termasuk tautan publik) jika pencatat bukan pengguna yang sedang login, sedangkan sumber dana ditampilkan di bawah kas. Saat filter kas atau sumber dana aktif, saldo berjalan ditampilkan di bawah nominal.
- Filter transaksi berdasarkan bulan, tahun, kas milik pengguna yang login, dan sumber dana; kontrol menggunakan latar, teks, ikon, dan batas yang kontras pada tema terang maupun gelap. Periode, sumber dana, lalu kas dan tombol reset disusun pada baris terpisah; pilihan kas tampil tanpa label terpisah. Pilihan bulan dan tahun dibuat lebih ringkas dan chevron filter lebih jelas. Opsi kas mengikuti urutan daftar kas di Dashboard: kas milik sendiri lebih dulu, lalu kas kolaborasi milik pengguna lain di paling bawah dengan keterangan Kolaborasi beserta nama pemiliknya; kolaborasi yang berakhir atau belum berlaku tidak muncul.
- Opsi **Semua periode** pada pilihan bulan menampilkan transaksi lintas bulan tanpa batas periode; pilihan tahun dan navigasi periode disembunyikan saat opsi ini aktif, dan reset filter mengembalikan ke bulan berjalan.
- Navigasi cepat ke periode sebelumnya atau berikutnya.
- Pencarian berdasarkan deskripsi pada daftar transaksi.
- Template XLSX dapat diunduh dari halaman transaksi sebagai acuan format data; baris contohnya memakai tanggal `YYYY-MM-DD` tanpa waktu.
- Form import menyediakan pilihan **Perbarui saldo kas dan sumber dana** yang aktif secara default. Pilihan dapat dimatikan untuk riwayat lama agar saldo saat ini tidak berubah. Pilihan ini dan **Buat kategori yang belum tersedia** tampil dalam dua kolom pada layar lebar.
- Pratinjau import sebelum disimpan menampilkan jumlah baris, kesalahan, serta total pemasukan dan pengeluaran. Tanggal import menerima `YYYY-MM-DD` atau `YYYY-MM-DD HH:mm`; waktu yang tidak diisi menjadi `00:00`. Jika beberapa baris memiliki format tanggal salah, contoh kedua format ditampilkan sekali sebelum daftar masalah.
- Nilai kas atau sumber dana yang kosong pada baris import memakai kas atau sumber dana default pengguna yang dapat dikelola.
- Pengguna dapat mengunduh laporan error XLSX yang memuat nomor baris, data asli, dan alasan kegagalan untuk membantu memperbaiki file import.
- Pengguna dapat memetakan header file ke kolom transaksi dan melihat saran untuk nama kolom umum dalam Bahasa Indonesia dan Inggris.
- Pemetaan kolom pada modal import tersusun dalam tiga kolom di layar lebar dan menyesuaikan jumlah kolom pada layar lebih kecil.
- Riwayat import menampilkan nama file, waktu, jumlah transaksi, dampak saldo, dan status setiap batch milik pengguna.
- Riwayat Import tidak ditampilkan pada navbar; pengguna membukanya melalui aksi **Riwayat Import** pada halaman Transaksi.
- Pratinjau import menampilkan daftar kategori baru beserta kasnya, daftar kategori yang akan dihubungkan ke kas, dan konfirmasi untuk memprosesnya otomatis.
- Status, progres, dan pesan kegagalan pemrosesan antrean dapat dipantau pada riwayat import.

### 4. Pencarian transaksi global

- Mencari transaksi berdasarkan deskripsi, kategori, kas, sumber dana, tipe transaksi, nominal, atau pengguna.
- Memfilter hasil berdasarkan jenis transaksi, kas, dan sumber dana.
- Hasil pencarian memakai lima kolom dan format yang sama seperti daftar transaksi: pencatat berada di bawah tanggal hanya untuk kas dengan riwayat kolaborasi akun lain bila dicatat oleh pengguna lain, sumber dana di bawah kas, serta deskripsi di bawah kategori.
- Menampilkan tipe transaksi dan warna teks hasil sesuai tipe tersebut dengan pola yang sama seperti daftar transaksi.
- Pengguna dapat mengubah atau menghapus transaksi yang dapat dikelolanya langsung dari hasil pencarian.
- Menampilkan pengguna pemilik transaksi khusus untuk admin.
- Mengurutkan hasil berdasarkan transaksi terbaru.

### 5. Kas

- Daftar kas menggunakan card Filament responsif yang menampilkan nama dan deskripsi kas, akses dan kepemilikan, serta saldo dan jumlah transaksi dengan label yang jelas. Jumlah produk emas hanya tampil jika lebih dari nol. Data setiap halaman, pencarian, dan urutan list disimpan dalam cache hingga tiga hari dan diperbarui saat kas, transaksi, tabungan emas, atau akses bersama berubah. Pencarian tetap mencakup nama dan deskripsi kas; tanggal dibuat tersedia sebagai kolom opsional dan waktu diperbarui ditampilkan secara default.
- Aksi pada card `/app/buku-kas` dikelompokkan dalam menu **Aksi**, dengan pilihan yang mengikuti hak akses dan kondisi kas.
- Card kas menampilkan status **Aktif** atau **Nonaktif**. Pemilik dapat menonaktifkan kas non-utama hanya saat saldonya Rp0 dan tidak ada produk tabungan emas; kas utama harus diganti dahulu. Kas nonaktif tetap terlihat dan dapat diaktifkan kembali, tetapi tidak tersedia pada pilihan transaksi maupun tabungan emas.
- Daftar **Kolaborator Kas** tersedia di `/app/pengaturan/kolaborator-kas` sebagai card responsif: satu kolom di ponsel, dua di layar sedang, dan tiga di layar lebar. Setiap card menampilkan kas, nama dan email kolaborator atau penanda publik, hak akses, status, serta tanggal **Mulai** dan **Berlaku hingga**. Form tambah dan ubah kolaborator dibuka melalui modal; akses dapat dicabut melalui aksi pada card atau pilihan massal.
- Daftar kolaborator menyediakan tombol **Salin link** pada setiap kolaborator publik, dengan notifikasi keberhasilan atau kegagalan penyalinan, tanpa kolom URL terpisah. Tanggal mulai dan berakhir pada card ditampilkan tanpa jam. Halaman publik menampilkan saldo kas, transaksi berhalaman dengan ringkasan padat pada layar mobile, filter bulan, pencarian berdasarkan deskripsi/kategori/jenis transaksi, serta total pemasukan dan pengeluaran bulan tersebut (termasuk transfer), tanpa aksi perubahan data. Pasangan transfer sumber dana yang tercatat pada kas yang sama tampil satu baris; bila pencarian hanya cocok dengan sisi masuk, sisi masuk tetap tampil. Nama sumber dana dan identitas pengguna tidak ditampilkan. Saat kata pencarian diisi, pencarian mencakup seluruh tanggal pada kas tersebut tanpa dibatasi bulan terpilih dan tetap dipertahankan saat berpindah halaman. Menghapus pencarian mengembalikan filter bulan; ringkasan total bulanan tetap mengikuti bulan terpilih.
- Daftar tabungan emas dikelompokkan berdasarkan kas dengan total gram seluruh tabungan pada setiap grup, tanpa kolom Kas terpisah. Di mobile, setiap tabungan tampil sebagai kartu bertumpuk dengan label emas, berat, harga beli, keterangan, tanggal **Dibeli pada**, dan aksi sesuai hak akses; di desktop tetap berupa tabel. Tanggal pembelian dapat diisi saat membuat dan mengubah tabungan, dengan nilai awal waktu sekarang. Harga beli dan keterangan opsional. Berat ditampilkan tanpa nol desimal berlebih, misalnya `1` atau `0,5` gram; total modal tidak ditampilkan pada daftar.
- Aksi Beli emas, Jual emas, dan Histori tidak tersedia pada halaman tabungan emas.
- Aksi cek nilai emas menampilkan total nilai kas dalam ringkasan beraksen emas, kartu nilai emas dan saldo rupiah, rincian berat/harga/modal, serta estimasi untung/rugi berwarna sesuai hasil. Modal responsif mendukung mode gelap dan menampilkan status sumber harga serta waktu berlakunya. Label sumber harga API menjadi tautan ke URL sumber dari Setting, dengan default `services.harga_emas.source` (`HARGA_EMAS_SOURCE`), dan dibuka di tab baru; sumber manual tetap berupa teks.
- Form tabungan emas menempatkan berat gram setelah Kas, tanpa nilai default, dan menerima desimal koma seperti `0,5`. Aksi saldo awal tersedia untuk tabungan yang beratnya masih nol.
- Halaman kas menyediakan pembuatan, perubahan, pemilihan kas utama/default, dan penghapusan kas; kas berisi transaksi atau emas menyediakan alur pemindahan sebelum penghapusan.
- Daftar kas dan modal tambah menjelaskan sisa slot atau batas kuota kas aktif untuk pengguna Reguler dalam panel padat berisi satu kalimat. Panel berlatar kuning saat tersisa 1 slot dan merah saat batas tercapai, dengan dukungan mode gelap. Kas bersama dan kas nonaktif tidak mengisi kuota. Saat batas tercapai, daftar menampilkan pesan bahwa pengguna reguler tidak bisa menambah lagi karena kuota sudah terpenuhi dan aksi tambah disembunyikan; validasi server tetap berlaku. Kas nonaktif dapat diaktifkan kembali meskipun kuota aktif penuh. Premium aktif tidak menampilkan pesan kuota dan memiliki slot tidak terbatas, sedangkan Premium kedaluwarsa kembali mengikuti batas Reguler.
- Saat membuat kas baru dengan saldo awal > 0, modal tambah menampilkan pilihan radio **Cara saldo awal**: **Pemasukan baru** (default, saldo awal dicatat sebagai pemasukan pada kas baru dengan sumber dana yang dipilih, default sumber dana utama) dan **Transfer dari kas lain** (saldo awal dipindahkan dari kas lain milik pengguna, menciptakan pasangan transfer kas asal dan kas baru). Pilihan **Transfer dari kas lain** hanya muncul jika pengguna memiliki kas lain yang dapat dikelola. Pilihan sumber dana untuk Pemasukan baru menggunakan dropdown searchable; pilihan kas asal untuk Transfer menggunakan dropdown searchable.
- Kas yang dibuat dari form transaksi menggunakan pilihan yang sama: **Pemasukan baru** (default, dengan sumber dana utama) atau **Transfer dari kas lain** (jika tersedia). Deskripsi transaksi pemasukan adalah **Kas baru dibuat**, deskripsi transfer mengikuti nama kas asal.

### 6. Sumber Dana

- Daftar sumber dana menggunakan card Filament responsif yang menampilkan nama, tipe (Tunai, Rekening bank, E-wallet, atau Lainnya), saldo, status akses, deskripsi, dan status sumber dana utama dengan label **Utama** serta aksi **Jadikan utama**. Nama sumber dana memenuhi lebar kartu; detail lain tersusun satu kolom pada ukuran layar yang lebih kecil dan dua kolom mulai layar ekstra lebar agar pemakaian ruang lebih padat. Kisi menampilkan minimal dua kolom dan maksimal tiga: satu atau dua sumber dana memakai dua kolom, sedangkan tiga atau lebih memakai tiga kolom pada layar lebar. Data setiap halaman, pencarian, dan urutan list disimpan dalam cache hingga tiga hari dan diperbarui saat data sumber dana berubah.
- Card sumber dana menampilkan kondisi **Aktif** atau **Nonaktif**. Sumber dana non-utama hanya dapat dinonaktifkan saat saldonya Rp0; sumber dana utama harus diganti dahulu. Item nonaktif tetap tampil dan dapat diaktifkan kembali, tetapi tidak tersedia pada pilihan transaksi.
- Tetap menampilkan nama sumber dana yang sudah dihapus pada riwayat transaksi dan laporan.
- Pengguna dapat mencocokkan saldo seluruh sumber dana yang dapat dikelola dengan memasukkan saldo riil hasil pengecekan di luar aplikasi.
- Halaman sumber dana menyediakan pembuatan, perubahan nama, jenis, dan deskripsi, pemilihan sumber dana utama, serta pemindahan saldo sebelum penghapusan. Perubahan saldo sumber dana hanya dilakukan melalui Cocokkan saldo agar selalu ada jejak pencocokan.
- Daftar sumber dana dan modal tambah menjelaskan sisa slot atau batas kuota sumber dana aktif untuk pengguna Reguler dalam panel padat berisi satu kalimat. Panel berlatar kuning saat tersisa 1 slot dan merah saat batas tercapai, dengan dukungan mode gelap. Sumber dana nonaktif tidak mengisi kuota dan dapat diaktifkan kembali meskipun kuota aktif penuh. Saat batas tercapai, daftar menampilkan pesan bahwa pengguna reguler tidak bisa menambah lagi karena kuota sudah terpenuhi dan aksi tambah disembunyikan; validasi server tetap berlaku. Premium aktif tidak menampilkan pesan kuota dan memiliki slot tidak terbatas, sedangkan Premium kedaluwarsa kembali mengikuti batas Reguler.
- Form pencocokan saldo memilih kas utama secara default dan menyediakan saldo riil, tanggal, serta catatan umum opsional. Semua sumber dana yang dapat dikelola ditampilkan, termasuk sumber dana tanpa transaksi. Saldo sumber dana selalu disesuaikan ke saldo riil yang disimpan, apa pun status saklar **Catat transaksi penyesuaian pada kas**. Saklar aktif secara default; saat aktif, kas pencatatan dapat dipilih dan transaksi penyesuaian dibuat untuk selisih. Saat dinonaktifkan, tidak ada transaksi penyesuaian atau perubahan saldo kas, tetapi saldo sumber dana tetap mengikuti saldo riil, termasuk hasil penghitung sumber dana Tunai. Kontrol pencatatan kas berada di bagian bawah form; input catatan sumber dana tidak ditampilkan.
- Form pencocokan hanya menyediakan penghitung uang kertas dan logam pada sumber dana berjenis **Tunai**; input saldo riil dinonaktifkan saat penghitung digunakan dan saldo riil mengikuti total pecahan saat disimpan, termasuk Rp0 bila tidak ada pecahan yang dihitung. Input pecahan uang kertas tersusun dalam dua kolom pada layar lebar. Total kas dan tombol **Ulangi** berdampingan dalam dua kolom pada layar lebar. Toggle **Uang Logam** menampilkan atau menyembunyikan pecahan koin dan nonaktif secara default. Tombol ulangi mengembalikan hitungan ke awal. Saat penghitung tidak digunakan, saldo riil dapat dimasukkan manual; sumber dana jenis lain selalu menggunakan input manual.
- Cocokkan Saldo tidak ditampilkan pada navbar. Akses pencocokan tersedia melalui tombol **Cocokkan saldo** dan **Riwayat pencocokan** pada halaman Sumber Dana; daftar riwayat tetap menyediakan tombol **Tambah pencocokan**.
- Saat membuat sumber dana baru dengan saldo awal > 0, modal tambah menampilkan pilihan radio **Cara saldo awal**: **Pemasukan baru** (default, saldo awal dicatat sebagai pemasukan pada kas utama dengan sumber dana baru) dan **Transfer dari sumber dana lain** (saldo awal dipindahkan dari sumber dana lain milik pengguna, menciptakan pasangan transfer sumber dana asal dan sumber dana baru). Pilihan **Transfer dari sumber dana lain** hanya muncul jika pengguna memiliki sumber dana lain yang dapat dikelola. Pilihan kas untuk Pemasukan baru menggunakan dropdown searchable (default kas utama); pilihan sumber dana asal untuk Transfer menggunakan dropdown searchable.
- Sumber dana yang dibuat dari form transaksi menggunakan pilihan yang sama: **Pemasukan baru** (default, dengan kas utama) atau **Transfer dari sumber dana lain** (jika tersedia). Deskripsi transaksi pemasukan adalah **Sumber dana baru dibuat**, deskripsi transfer mengikuti nama sumber dana asal.

### 7. Kategori transaksi

- Kategori bertipe Pemasukan, Pengeluaran, atau Semua dikelola dalam satu tabel berisi nama, tipe, dan kas yang terhubung, dengan filter kas dan tipe.
- Daftar kategori menampilkan jumlah transaksi sebagai keterangan di bawah nama (misalnya **4 transaksi**), tanpa kolom jumlah terpisah. Nama panjang dapat turun baris. Kategori kas bersama menampilkan nama pemiliknya.
- Form tambah dan ubah memuat nama, tipe, checkbox **Aktifkan di semua kas**, dan daftar centang kas. Daftar centang kas otomatis tersusun dalam 2 kolom jika pilihannya lebih dari 5 item agar formulir tetap ringkas. Checkbox ini memilih atau mengosongkan seluruh kas sekaligus tanpa mengunci pilihan, sehingga pengguna tetap dapat mengubah centang masing-masing kas setelahnya. Semua kas yang dipilih harus milik pemilik yang sama. Tipe default kategori baru mengikuti pengaturan tampilan pengguna.
- Tombol **Pengaturan tampilan** pada header halaman membuka toggle untuk memisahkan atau menggabungkan tipe kategori pada dropdown transaksi; pengaturan ini tidak mengubah data kategori yang sudah ada.
- Melepas kategori dari kas yang transaksinya masih memakainya diblokir. Aksi **Lepas dari kas** menyediakan pilihan untuk mengosongkan kategori pada transaksi kas tersebut terlebih dahulu.
- Menghapus kategori yang masih dipakai menawarkan kategori pengganti yang terhubung ke semua kas terkait; tanpa pengganti, transaksinya menjadi tanpa kategori.
- Menambah, mengubah, dan menghapus kategori.
- Pengguna dapat menambahkan kategori langsung dari form transaksi; kategori baru otomatis terhubung ke kas transaksi dan tersedia untuk jenis transaksi yang dipilih atau tipe Semua.

### 8. Laporan keuangan

- Grup menu **Laporan** berada tepat di bawah grup **Utang Piutang** pada navigasi.
- Laporan harian, bulanan, tahunan, atau rentang tanggal khusus.
- Filter laporan berdasarkan kas dan sumber dana. Secara default laporan hanya menghitung kas milik sendiri (sama seperti dashboard); pengguna yang menerima kas kolaborasi milik orang lain dapat mengaktifkan toggle **Tampilkan kas kolaborasi milik orang lain** agar kas kolaborasi ikut dihitung dan muncul pada pilihan kas.
- Ringkasan saldo awal, total pemasukan, total pengeluaran, akumulasi, dan saldo akhir.
- Ringkasan pemasukan dan pengeluaran per kategori beserta persentasenya, termasuk baris **Tanpa kategori** pada ringkasan, rincian, PDF, dan Excel.
- Tab kategori yang mengelompokkan rincian transaksi pemasukan dan pengeluaran berdasarkan kategori dalam daftar yang dapat dibuka dan ditutup, dengan rincian tertutup secara default.
- Data laporan dimuat otomatis setelah halaman dan filter tampil; query transaksi serta perhitungan ringkasan ditunda hingga permintaan berikutnya. Indikator Memuat laporan... tampil sejak halaman dibuka sampai data tersedia.
- Indikator loading ditampilkan rata kiri pada baris tersendiri di bawah tab dan di atas isi laporan ketika memproses perubahan filter, periode, tab, navigasi, atau ekspor.
- Rincian transaksi pada periode yang dipilih.
- Navigasi ke periode sebelum atau sesudah periode aktif.
- Aksi ekspor laporan ke PDF lanskap dan Excel (`.xlsx`).

### 9. Utang dan piutang

- Pencatatan utang dan piutang pada menu terpisah.
- Aksi tabel **Detail** dan **Hapus** pada daftar utang dan piutang ditampilkan dengan ikon beserta label teks.
- Menampilkan total utang atau piutang dan status selesai/belum selesai.
- Halaman detail berisi riwayat penambahan dan pembayaran.
- Riwayat Utang/Piutang juga tampil pada daftar Transaksi dengan empat label aktivitas dan warna yang membedakannya dari transaksi biasa. Panel Filter transaksi menyediakan pilihan sumber aktivitas, dan pencarian menemukan nama pihak terkait.
- Baris representasi hanya menampilkan informasi akses; Ubah dan Hapus transaksi biasa disembunyikan agar perubahan tetap melalui validasi Utang/Piutang.
- Menampilkan saldo tersisa secara berjalan pada setiap riwayat.
- Pencarian berdasarkan nama pihak terkait.

### 10. Hak akses dan tipe akun

- Status akses sumber dana ditampilkan sebagai **Aktif** atau **Terbatas**.
- Menu data keuangan pribadi disembunyikan dari navigasi admin agar paparan data diminimalkan; rincian navigasi tersedia pada bagian Administrasi pengguna.

### 11. Administrasi pengguna

Fitur berikut hanya tersedia untuk admin:

- Melihat daftar pengguna.
- Melihat status verifikasi email, menyaring daftar berdasarkan status verifikasi (Terverifikasi/Belum terverifikasi), serta memverifikasi email pengguna secara manual baik melalui aksi tabel per baris maupun aksi massal (bulk action).
- Melihat waktu login terakhir pada daftar pengguna sebagai deskripsi di kolom status verifikasi, berisi waktu yang diperbarui otomatis setiap pengguna berhasil login, atau teks **Belum pernah login** untuk pengguna yang belum pernah login.
- Dashboard admin menjadi halaman utama setelah login dan hanya menampilkan data agregat: jumlah pengguna, jumlah akun premium aktif, jumlah pembayaran yang menunggu verifikasi, serta statistik trial (trial aktif, trial berakhir minggu ini, total trial, jumlah konversi, dan persentase konversi).
- Daftar pengguna tidak menampilkan jumlah kas, transaksi, atau utang-piutang. Pada environment `local`, admin dapat memakai aksi **Masuk sebagai pengguna** untuk meninjau pengalaman akun non-admin; aksi tidak tersedia di environment lain.
- Navigasi admin difokuskan pada dashboard, pengguna, operasional langganan, dan Setting. Menu transaksi, pencarian transaksi, laporan, kas, sumber dana, kategori, utang, piutang, dan Akun Saya disembunyikan untuk admin.
- Admin dapat membuat, mengubah, dan menghapus pengguna; pada halaman edit pengguna, email, masa aktif, tipe akun, dan waktu verifikasi email tidak dapat diubah admin.
- Submenu **Harga Emas** (`/app/pengaturan/setting`) pada halaman Setting khusus admin menyediakan form pengaturan harga emas serta saklar aktivasi fitur tabungan emas pengguna (default inactive). Nilai default harga emas ditampilkan sebagai placeholder; kosongkan kolom dan simpan untuk kembali memakai default.
- Submenu **General Setting** (`/app/pengaturan/general-setting`) pada halaman Setting khusus admin menyediakan form kontak admin (WhatsApp) serta saklar aktivasi fitur tabungan emas pengguna (default inactive).
- Submenu **Pengaturan Trial** pada halaman Setting khusus admin menyediakan saklar program trial dan durasi 1-90 hari (default 30). Mematikan saklar hanya menutup pendaftaran baru tanpa mengganggu trial berjalan.
- Dashboard admin menampilkan statistik trial: trial aktif, trial berakhir minggu ini, total trial, jumlah konversi, dan persentase konversi. Resource baca-saja **Trial Premium** pada grup Langganan menampilkan pengguna, email, tanggal mulai/berakhir, status, dan konversi beserta filter status serta aksi Batalkan untuk trial aktif.
- Resource baca-saja **Log Aktivitas** pada grup Langganan menampilkan riwayat perubahan data dari paket `spatie/laravel-activitylog`: pengguna (causer), jenis aktivitas (Dibuat/Diperbarui/Dihapus sebagai badge berwarna), objek yang berubah (nama class dan ID), detail perubahan atribut, serta waktu kejadian, dengan filter jenis aktivitas. Setiap baris memiliki aksi **Lihat** yang membuka halaman detail (`/app/log-aktivitas/{id}`) berisi kartu Detail aktivitas (pengguna, jenis aktivitas, objek, ID objek, nama log, event, waktu, tipe pengguna) dan kartu Perubahan atribut yang menampilkan atribut baru beserta nilai lama. Log dicatat otomatis pada model Sumber Dana, Buku Kas, Kategori, Transaksi, dan Utang/Piutang setiap dibuat, diperbarui, atau dihapus; resource tidak menyediakan aksi tambah, ubah, atau hapus.
- Entri log aktivitas yang berumur lebih dari 3 bulan (90 hari) dihapus otomatis setiap hari oleh scheduler Laravel melalui command `activitylog:clean` (`--days 90 --force`), sehingga tabel `activity_log` tidak menumpuk data lama.

### 12. Fitur pendukung

- Tombol aksi pada kartu daftar Kas, Sumber Dana, dan Langganan turun ke baris berikutnya ketika ruang sempit, termasuk saat subnavigasi Setting terbuka, sehingga tetap berada di dalam kartu.

- Menu **Setting** (/app/pengaturan) menggantikan grup Pengaturan pada navbar dan menggunakan Filament Cluster untuk membuka halaman pertama yang dapat diakses dengan subnavigasi bawaan pada setiap halaman anggota. URL halaman anggota memakai awalan `/app/pengaturan/`, dan breadcrumb Setting kembali ke halaman pertama yang tersedia. Reguler dan Premium melihat Kas, Sumber Dana, Kategori, Kolaborator Kas, Tabungan Emas (bila diaktifkan oleh masing-masing user pada halaman Akun Saya), dan Akun Saya; admin melihat Pengguna, Harga Emas, Pengaturan Trial, dan General Setting. Submenu mengikuti otorisasi halaman tujuan. Cocokkan Saldo dan riwayatnya tetap diakses dari Sumber Dana.

- Antarmuka berbahasa Indonesia.
- Halaman publik `/` menampilkan landing page APKu dengan ringkasan fitur, perbandingan akun Reguler dan Premium (termasuk penawaran Coba Premium gratis mengikuti durasi setting dengan tombol dinamis pada kartu Premium; tombol disembunyikan bila `trial.aktif` mati), daftar harga paket Premium aktif (label, harga, harga per bulan, teks hemat, dan penanda Paling hemat memakai perhitungan yang sama dengan halaman Langganan; saat kosong tampil pesan Belum ada paket Premium yang tersedia), logo aplikasi, serta tautan ke registrasi, login, dan tutorial. Pada layar mobile tautan Fitur, Pilihan akun, Harga, Tutorial, Masuk, dan Daftar gratis tersedia melalui menu yang dapat dibuka; pada layar lebar tautan tampil langsung. Route `/` memakai `HomeController` yang memuat paket aktif dari database beserta `trialDurasi` dan `trialAktif` dari setting trial. Setiap bar ringkasan paket menautkan ke `GET /beli/{paket}`; label tamu **Daftar untuk membeli** dan label pengguna login **Beli paket**, dengan pesan `paket_gagal` pada bagian harga bila paket tidak tersedia. Tombol `data-coba-premium` pada kartu Premium memakai durasi setting; tamu ke registrasi dan pengguna login ke halaman Langganan.
- Warna utama panel Filament dan halaman tutorial menggunakan palet teal yang sama dengan warna utama landing page. Brand di atas menu sidebar admin memakai logo wordmark dompet `logo-options/apku-dompet-wordmark.svg` yang sama dengan landing page, dengan favicon dompet `logo-options/apku-dompet.svg`.
- Nominal rupiah ditampilkan tanpa digit desimal, termasuk total langganan, harga paket, pencocokan saldo, dan harga beli emas. Perubahan format tampilan tidak mengubah nilai tersimpan atau presisi berat emas.
- Halaman publik **Tutorial Penggunaan** di `/tutorial` dapat dibaca tanpa login, dengan 20 topik fitur pengguna non-admin (Reguler, Premium, kas bersama, dan trial Premium), langkah bernomor, contoh, serta catatan hak akses. Penyebutan fitur pada pengantar, langkah, contoh, dan catatan otomatis tertaut ke topik tutorial terkait. Konten dikelola melalui `resources/content/tutorial.json` dan ditampilkan sebagai kartu responsif dengan dukungan tema gelap, daftar isi tanpa nomor topik, serta bab berdasarkan halaman fitur yang dapat dibuka dan ditutup sebagai accordion. Hero satu kolom penuh berisi judul, deskripsi, dan pencarian tanpa panel ringkasan. Pencarian hanya menampilkan bab berisi hasil. Tautan tersedia pada halaman login dan navigasi pengguna non-admin, serta tombol berikon tanda tanya di sisi kanan topbar panel untuk pengguna yang sudah login, termasuk admin. Menu Tutorial Penggunaan pada sidebar membuka daftar tutorial di tab baru. Tombol tutorial di topbar membuka panduan di tab baru dan langsung menuju topik sesuai URL halaman pengguna saat diklik, termasuk halaman detail/tambah dan perpindahan navigasi panel; bab tujuan otomatis terbuka. Sidebar tutorial menampilkan posisi topik dari jumlah hasil yang ditampilkan dan penanda aktif yang mengikuti tautan topik serta scroll. Topik tujuan ditandai secara visual; halaman tanpa pemetaan membuka daftar tutorial.
- Input pilihan kas dan sumber dana menggunakan pencarian (searchable) dan pramuat (preload) jika opsinya ada lebih dari 7, termasuk pada formulir transaksi, pencocokan saldo, kolaborator kas, tabungan emas, dan tujuan pemindahan sebelum penghapusan; jika opsi 7 atau kurang, pilihan tampil sebagai dropdown tanpa pencarian.
- Pencarian cepat menu melalui Spotlight.
- Login cepat akun pengembangan pada lingkungan lokal. Saat `APP_DEMO=true`, akun admin tidak ditampilkan dalam pilihan login cepat.

### 13. Langganan premium

- Grup menu **Langganan** berada paling bawah pada navigasi, setelah menu **Setting**.

- User dapat membandingkan benefit akun Reguler dan Premium melalui tabel responsif dengan kolom Fitur, Free (Reguler), dan Premium di atas daftar kartu langganan, dengan aksen Premium dan dukungan mode gelap. Baris Jumlah kas dan Jumlah Sumber Dana menampilkan Maksimal 2 untuk Free dan Tidak terbatas untuk Premium aktif. Lebar bagian perbandingan dibatasi maksimal 52rem; status ditampilkan sebagai ceklis hijau atau silang merah dengan label aksesibel, sedangkan kuota dan ketentuan tetap berupa teks. Tabel mencakup 9 fitur: jumlah kas, jumlah sumber dana, import transaksi, laporan/ekspor, utang/piutang, cocokkan saldo, tabungan emas, pembuatan kolaborasi kas, dan pembuatan link kas publik. Reguler mencakup kas utama + 1 kas tambahan gratis dan sumber dana utama + 1 sumber dana tambahan gratis; Premium aktif membuka penambahan kas/sumber dana serta pembuatan kolaborasi privat atau link publik. Tabel dan catatan hak akses menjelaskan bahwa kolaborasi lama tetap dapat dikelola/dicabut pemilik, kedua akun dapat menerima akses kas bersama tanpa mengurangi kuota kas sendiri, dan setelah Premium berakhir batas Reguler kembali berlaku. Akses pencatatan Editor mengikuti ketersediaan pengelolaan kas oleh pemilik. Laporan, ekspor, serta utang/piutang tersedia untuk kedua akun.
- Bagian Pilih paket menampilkan grid kartu paket aktif dengan harga, harga per bulan, harga coret, dan teks hemat per bulan; satu kartu paling hemat (jika ada yang lebih murah dari acuan) ditandai Paling hemat. Grid memakai 1 kolom di ponsel, 2 kolom mulai 481px, 3 kolom di layar lebar, dan 5 kolom di layar ekstra lebar, mendukung mode gelap. Perhitungan hemat memakai acuan paket aktif terpendek dan dihitung di server; jika belum ada paket aktif tampil pesan Belum ada paket yang tersedia.
- Form pengiriman bukti pembayaran mendukung JPG, JPEG, PNG, atau WebP dengan ukuran maksimal 3 MB; PDF dan SVG ditolak.
- User dan admin menerima notifikasi dalam aplikasi saat pembayaran dikonfirmasi, disetujui, atau ditolak sesuai perannya. Selain notifikasi dalam aplikasi, pengguna non-admin menerima notifikasi email otomatis untuk penerbitan invoice order baru, konfirmasi pembayaran disetujui (dengan masa aktif baru), dan pemberitahuan pembayaran ditolak (disertai alasan penolakan dan tombol bantuan WhatsApp).
- Pengguna membuat order lewat tombol Beli paket pada kartu pilihan, lalu modal Konfirmasi order berisi pilihan metode pembayaran aktif, input kode voucher dengan tombol Terapkan dan pesan validasi spesifik, serta ringkasan paket, harga, hemat, potongan voucher, dan total bayar. Modal dapat ditutup lewat tombol Batal, tombol tutup, atau Esc dan mengembalikan fokus ke tombol Beli. Total final dihitung ulang di server dari harga paket dan voucher saat order dibuat; tombol nonaktif selama proses untuk mencegah order ganda. Setelah order disimpan, tabel riwayat disegarkan otomatis, invoice dibuka otomatis di tab baru, dan notifikasi sukses menyediakan tombol Lihat invoice bila tab otomatis diblokir peramban. Nomor tujuan pada invoice tampil besar, tebal, dan dapat disalin lewat tombol Salin. Modal juga dapat terbuka otomatis untuk paket terpilih dari landing page (query `paket` atau kolom users); kolom pilihan dibersihkan saat modal pertama kali terbuka dan paket nonaktif hanya menampilkan notifikasi tanpa modal.
- Riwayat order pengguna menampilkan order miliknya; admin dapat melihat seluruh order dan menyetujui verifikasi pembayaran melalui modal konfirmasi biasa tanpa form input keterangan, atau menolak pembayaran yang menunggu verifikasi. Setiap kartu menyediakan aksi Lihat invoice yang membuka halaman invoice di tab baru.
- Riwayat langganan ditampilkan sebagai daftar kartu dengan dua kartu per baris dan isi setiap kartu juga dua kolom mulai layar tablet; kedua grid menjadi satu kolom di ponsel, mendukung mode gelap. Setiap kartu memuat kode dan tanggal order, paket serta harga tanpa atribut durasi, total pembayaran, voucher (hanya jika terisi), diskon, detail pembayaran, status, masa aktif, dan catatan admin. Identitas user hanya ditampilkan bagi admin. Pencarian, filter status, pengurutan, paginasi, dan aksi invoice, pembayaran, atau verifikasi tetap tersedia sesuai hak akses.
- Admin memiliki halaman pengelolaan paket langganan, rekening atau metode pembayaran manual, serta voucher dan kode uniknya.
- Form tambah dan edit voucher, metode pembayaran, serta paket langganan dibuka sebagai modal langsung dari halaman daftar masing-masing. Edit kode voucher juga menggunakan modal.
- Kode voucher dikelola melalui modal **Kelola kode** pada resource Voucher, tanpa halaman atau menu Kode Voucher terpisah. Untuk voucher berulang, label voucher otomatis diselaraskan menjadi kode voucher sehingga dapat langsung dipakai untuk klaim order tanpa harus membuka modal kelola kode. Form tambah kode tersedia langsung di atas tabel dengan tombol **Buat kode baru**, tanpa membuka modal tambahan. Form otomatis menggunakan voucher yang dipilih, menolak kode kosong atau duplikat, dan dikosongkan setelah berhasil disimpan. Edit kode tetap menggunakan modal. Jumlah kode pada daftar voucher diperbarui setelah penambahan atau penghapusan. Kode yang sudah dipakai pada order tidak dapat dihapus.

### 14. Dashboard pengguna

- Dashboard menjadi halaman utama pengguna biasa setelah login dan onboarding.
- Data kartu, lima transaksi terbaru, pengaturan tampilan, dan ringkasan admin menggunakan cache 30 menit yang dipisahkan per pengguna. Perubahan tabel model terkait membatalkan cache bagian yang bergantung padanya, termasuk query massal atau penulisan tanpa event model. Invalidasi berlaku untuk seluruh pengguna pada bagian terkait; data di dalam transaksi database dibaca langsung dan invalidasi diulang setelah commit. Status langganan diperbarui saat berganti tanggal.
- Dashboard menggunakan kartu berikon untuk Kas, Sumber Dana, Utang & Piutang, Transaksi, dan Langganan. Pada layar lebar kartu tersusun dalam grid 12 kolom: kartu kas, sumber dana, utang, dan langganan masing-masing memakai 6 kolom, kartu transaksi memakai seluruh lebar; kartu langganan berada di bawah kartu transaksi pada urutan bawaan. Pada layar sempit, semua kartu tersusun satu kolom. Setiap kartu memiliki tinggi independen sehingga membuka satu kartu tidak membuat kartu lain ikut memanjang, bahkan jika datanya kosong. Kartu dapat dibuka atau ditutup satu per satu maupun sekaligus; secara default saat halaman dimuat seluruh kartu dalam keadaan tertutup dan tetap menampilkan ringkasan (kartu transaksi menampilkan satu transaksi terakhir saat ditutup). Ikon tombol pembuka kartu menunjuk ke bawah saat tertutup dan ke atas saat terbuka. Kartu utang menampilkan kedua bagiannya berdampingan pada layar lebar dan bertumpuk pada layar sempit. Tampilan panel dan padding vertikal tabel tetap padat; transaksi mobile tetap berupa ringkasan satu kolom.
- Menampilkan seluruh kas dan sumber dana milik pengguna beserta saldo masing-masing, termasuk yang akses pengelolaannya terbatas. Kartu kas tabungan menampilkan badge tipe, persentase capaian target nominal, dan status tenggat waktu. Setiap kartu menampilkan total saldo dan jumlah entitas; total saldo kas mengikuti pengaturan pengguna (`hitung_tabungan_di_total`) apakah menggabungkan kas tabungan atau hanya mengakumulasikan kas biasa ("Total saldo kas biasa"), dengan ikon dan dukungan tema gelap. Jika data kas atau sumber dana masing-masing berjumlah lebih dari 5, tersedia input pencarian untuk menyaring daftar kas atau sumber dana tersebut secara instan. Jika Pemeriksaan Keseimbangan Saldo aktif, kartu Kas menampilkan satu kalimat status ringkas (seimbang atau tidak cocok) beserta tombol Selengkapnya. Detail perhitungan ditampilkan dalam modal saat tombol Selengkapnya ditekan. Modal menampilkan total kas, total utang, total piutang, sumber dana yang diharapkan, sumber dana aktual, selisih, dan tautan ke Cocokkan Saldo. Sumber dana yang diharapkan dihitung dari total kas ditambah total utang dikurangi total piutang; selisih adalah sumber dana aktual dikurangi sumber dana yang diharapkan. Perhitungan hanya mencakup entitas milik pengguna dan tidak membuat penyesuaian otomatis.
- Nama dan saldo pada setiap baris kas maupun sumber dana dapat diklik untuk membuka daftar Transaksi dengan filter sesuai kas atau sumber dana yang dipilih.
- Kartu Kas menyediakan toggle **Tampilkan kas kolaborasi milik orang lain** (default nonaktif) yang hanya tampil bagi pengguna yang menerima akses kolaborasi aktif pada kas milik pengguna lain. Saat diaktifkan, kas kolaborasi tersebut ditampilkan pada daftar dengan badge **Kolaborasi** beserta nama pemiliknya; total saldo dan jumlah kas pada kartu tetap hanya menghitung kas milik sendiri. Kolaborasi yang dicabut atau berakhir otomatis menghilang dari daftar.
- Menampilkan total sisa utang dan piutang setelah pembayaran, masing-masing disertai tiga catatan dengan pembaruan terbaru.
- Menampilkan status langganan premium, tanggal akhir masa aktif, dan sisa hari; akun tanpa langganan atau kedaluwarsa ditampilkan sebagai Reguler.
- Tabel menampilkan lima transaksi terbaru milik pengguna dengan definisi kolom yang sama dengan daftar transaksi: tipe, tanggal dan pencatat (hanya kas dengan riwayat kolaborasi akun lain bila dicatat oleh pengguna lain), kas dan sumber dana, kategori dan deskripsi, serta nominal.
- Melalui **Atur dashboard**, pengguna dapat menampilkan atau menyembunyikan setiap bagian individual serta mengubah urutannya dengan geser atau tombol urutan. Kas dan Sumber Dana ditampilkan pada kartu terpisah; utang/piutang tetap dikelompokkan di kartu yang sama. Urutan kartu mengikuti urutan bagian yang dipilih, dengan urutan awal Kas, Sumber Dana, Utang & Piutang, Transaksi, lalu Langganan.
- Baris transaksi yang tidak dapat dikelola menampilkan aksi informasi berwarna kuning, misalnya **Kas tidak aktif**, **Sumber dana tidak aktif**, atau **Transaksi penyesuaian saldo**. Klik penanda untuk membaca alasan dan langkah yang dapat dilakukan; aturan ubah/hapus tetap berlaku. Penanda tersedia di dashboard dan daftar transaksi.
- Baris tabel transaksi dashboard menyediakan aksi **Ubah** dan **Hapus** yang sama dengan daftar transaksi, sesuai hak pengelolaan pengguna. Aksi tersebut tidak tersedia untuk transaksi penyesuaian saldo.
- Bagian kas, sumber dana, utang, piutang, dan langganan menyediakan tombol **Kelola** yang membuka daftar resource masing-masing, termasuk ketika belum memiliki data. Tombol kas berada pada kartu **Kas**; tombol sumber dana berada pada kartu **Sumber Dana**; tombol utang dan piutang berada pada kartu **Utang & Piutang**.
- Kartu transaksi menyediakan tombol rata kanan di atas tabel: **Tambah** untuk membuka modal pencatatan yang sama dengan daftar transaksi (mengikuti hak akses kas), dan **Lihat lengkap** untuk menuju daftar transaksi.
- Gunakan tombol pada judul kartu untuk membuka atau mentutup panel; tombol **Buka semua** dan **Tutup semua** mengubah semua kartu sekaligus. Setiap tombol terhubung secara aksesibel dengan panelnya. Perubahan data atau aksi Livewire mempertahankan keadaan buka/tutup selama pengaturan urutan/visibilitas tidak berubah.
- Dashboard admin tetap hanya berisi statistik agregat administrasi.

### 15. Skema database

- Ringkasan ini mencerminkan hasil akhir seluruh migrasi pada `database/migrations` per 28 November 2026. Migrasi tetap menjadi sumber kebenaran; perbarui bagian ini setiap ada migrasi baru, diubah, atau dihapus.
- Konvensi: `FK users` berarti foreign key ke tabel pengguna dengan `cascadeOnUpdate`; perilaku `onDelete` ditulis eksplisit bila bukan cascade.

#### Akun dan sesi

- `users`: `id`, `name`, `email` unik, `hp(100)` nullable, `penggunaan(100)` nullable, `email_verified_at` nullable, `last_login_at` timestamp nullable, `provinsi(30)` nullable, `kota(30)` nullable, `masa_aktif` date nullable, `password`, `role(20)` default `user` (`user`, `admin`), `type` enum `reguler`/`premium` default `reguler`, `dashboard_settings` JSON nullable, `pisahkan_tipe_kategori` boolean default true, `paket_langganan_dipilih_id` FK `paket_langganans` nullable null on delete, `tabungan_emas_aktif` boolean default false, `pemeriksaan_saldo_aktif` boolean default false, `hitung_tabungan_di_total` boolean default true, `tampilkan_hitung_uang_kas` boolean default false, `rememberToken`, `timestamps`.
- `password_reset_tokens`: `email` PK, `token`, `created_at` nullable.
- `sessions`: `id` string PK, `user_id` FK users nullable cascade delete, `ip_address(45)` nullable, `user_agent` text nullable, `payload` longText, `last_activity` integer terindeks.
- `notifications`: `id` UUID PK, `type`, `notifiable_type` + `notifiable_id` (morph), `data` text, `read_at` nullable, `timestamps`.

#### Kas, kolaborasi, dan sumber dana

- `buku_kas`: `id`, `user_id` FK users cascade delete, `nama_buku`, `saldo` integer, `is_default` boolean default false, `is_active` boolean default true, `is_tabungan` boolean default false, `goal` integer nullable, `tanggal_goal` date nullable, `description(200)` nullable, `pernah_dikolaborasikan` boolean default false, `timestamps`, unik `[user_id, nama_buku]`, indeks `[user_id, is_tabungan, nama_buku]`.
- `share_buku`: `id`, `buku_kas_id` FK `buku_kas` cascade delete, `user_id` FK users nullable cascade delete (kosong untuk link publik), `privilege` enum `viewer`/`editor`, `berlaku_mulai` datetime nullable, `berlaku_sampai` datetime nullable, `invited_by_user_id` FK users nullable null on delete, `public_token(64)` nullable unik, `timestamps`, unik `[buku_kas_id, user_id]`, indeks `[user_id, berlaku_mulai, berlaku_sampai]`.
- `undangan_kolaborasi`: `id`, `buku_kas_id` FK `buku_kas` cascade delete, `invited_by_user_id` FK users nullable null on delete, `email(255)` dinormalisasi huruf kecil, `privilege` enum `editor`/`viewer`, `token(64)` unik, `berlaku_mulai` datetime nullable, `berlaku_sampai` datetime nullable, `timestamps`, unik `[buku_kas_id, email]`.
- `sumber_dana` (dompet): `id`, `user_id` FK users cascade delete, `nama_dompet(50)`, `nama_dompet_aktif(50)` kolom virtual berisi nama hanya jika sumber dana belum dihapus, `jenis(20)` default `tunai` terindeks, `saldo` bigInteger default 0, `is_default` boolean default false, `is_active` boolean default true, `description(200)` nullable, `timestamps` + `deleted_at` (soft delete), unik `[user_id, nama_dompet_aktif]` agar nama unik pada sumber dana aktif dan bisa digunakan kembali setelah dihapus, indeks `[user_id, is_default]`.

#### Kategori

- `kategori`: `id`, `user_id` FK users cascade delete (pemilik), `dibuat_oleh` FK users nullable null on delete (pencatat), `nama`, `tipe` enum `Pemasukan`/`Pengeluaran`/`Semua`, `timestamps`, unik `[user_id, nama, tipe]`.
- `kategori_kas` (pivot tanpa timestamps): `id`, `kategori_id` FK `kategori` cascade delete, `buku_kas_id` FK `buku_kas` cascade delete, unik `[kategori_id, buku_kas_id]`.

#### Transaksi dan import

- `transaksi`: `id`, `buku_kas_id` FK `buku_kas` cascade delete, `sumber_dana_id` FK `sumber_dana` restrict delete (wajib diisi), `dompet_id` nullable terindeks untuk kompatibilitas dan disinkronkan dua arah ke `sumber_dana_id` via trigger `trg_transaksi_sync_dompet_bi`/`bu`, `user_id` FK users cascade delete (pencatat), `import_transaksi_id` FK `import_transaksi` nullable null on delete, `audit_saldo_dompet_detail_id` FK `audit_saldo_dompet_detail` nullable restrict delete, `utang_piutang_detail_id` FK `utang_piutang_detail` nullable unik cascade delete (representasi aktivitas), `kategori_id` FK `kategori` nullable null on delete, `tanggal` datetime, `nominal` integer, `jenis` enum `Pemasukan`/`Pengeluaran`/`Transfer Pemasukan`/`Transfer Pengeluaran`, `transfer_code(36)` nullable, `tipe_transfer(20)` nullable, `tujuan_buku_tabungan_id` FK `buku_kas` nullable null on delete, `asal_buku_tabungan_id` FK `buku_kas` nullable null on delete, `pengaruhi_saldo` boolean default true (representasi Utang/Piutang memakai false), `timestamps`.
- `import_transaksi`: `id`, `user_id` FK users cascade delete, `nama_file`, `hash_file(64)`, `path_file` nullable, `pemetaan` JSON nullable, `buat_kategori_otomatis` boolean default false, `jumlah_baris` unsigned, `jumlah_diproses` unsigned default 0, `status(20)` default `berhasil`, `pesan_error` text nullable, `pengaruhi_saldo` boolean default true, `dibatalkan_at` nullable, `mulai_diproses_at` nullable, `selesai_diproses_at` nullable, `timestamps`, unik `[user_id, hash_file]`.

#### Audit saldo

- `audit_saldo_dompet`: `id`, `user_id` FK users cascade delete, `buku_kas_id` FK `buku_kas` restrict delete, `tanggal` datetime, `catatan` text nullable, `total_saldo_aplikasi`/`total_saldo_riil`/`total_selisih` bigInteger, `timestamps`, indeks `[user_id, tanggal]`.
- `audit_saldo_dompet_detail`: `id`, `audit_saldo_dompet_id` FK `audit_saldo_dompet` cascade delete, `sumber_dana_id` FK `sumber_dana` restrict delete, `nama_sumber_dana(50)`, `saldo_aplikasi`/`saldo_riil`/`selisih` bigInteger, `catatan` text nullable, `timestamps`, unik `[audit_saldo_dompet_id, sumber_dana_id]`.

#### Emas

- `tabungan_emas`: `id`, `buku_kas_id` FK `buku_kas` restrict delete, `label`, `berat_gram` decimal(12,4) default 0, `total_modal` unsigned default 0, `harga_beli` unsigned nullable, `keterangan` text nullable, `timestamps`.
- `transaksi_emas`: `id`, `tabungan_emas_id` FK `tabungan_emas` restrict delete, `user_id` FK users restrict delete, `transaksi_id` FK `transaksi` nullable null on delete, `jenis(20)`, `tanggal` datetime, `berat_gram` decimal(12,4), `harga_per_gram` unsigned nullable, `biaya_tambahan` unsigned default 0, `total_rupiah` unsigned nullable, `catatan` text nullable, `timestamps`.
- `harga_emas`: `id`, `buku_kas_id` FK `buku_kas` nullable cascade delete, `user_id` FK users nullable null on delete, `provider(100)`, `sumber(20)`, `jenis_harga(20)` default `buyback`, `harga_per_gram` unsigned, `berlaku_pada` datetime, `diambil_pada` datetime, `metadata` JSON nullable, `timestamps`, indeks `[sumber, jenis_harga, berlaku_pada]` dan `[buku_kas_id, sumber, berlaku_pada]`.

#### Utang piutang

- `utang_piutang`: `id`, `code(30)` nullable, `user_id` FK users cascade delete, `sumber_dana_id` FK `sumber_dana` wajib restrict delete (default untuk detail baru), `tipe` enum `utang`/`piutang`, `kepada(150)`, `deskripsi` nullable, `sambung_kas` boolean default false, `tempo` date nullable, `timestamps`.
- `utang_piutang_detail`: `id`, `utang_piutang_id` FK `utang_piutang` cascade delete, `sumber_dana_id` FK `sumber_dana` wajib restrict delete (sumber kebenaran dampak saldo), `nominal` integer, `tipe` enum `tambah`/`kurang`, `deskripsi` nullable, `timestamps`; relasi `transaksiRepresentasi` hasOne ke `transaksi.utang_piutang_detail_id` yang ikut terhapus saat detail dihapus.

#### Langganan dan voucher

- `paket_langganans`: `id`, `label`, `harga` unsigned, `durasi_hari` unsigned, `is_active` boolean default true terindeks, `timestamps`; seed awal aktif 1 Tahun/365/Rp192.000, 9 Bulan/270/Rp153.000, 6 Bulan/180/Rp108.000, 3 Bulan/90/Rp57.000, 1 Bulan/30/Rp20.000.
- `metode_pembayarans`: `id`, `label`, `jenis(50)`, `nama_penyedia`, `nomor_tujuan` nullable, `nama_pemilik` nullable, `instruksi` text nullable, `gambar_qr_path` nullable, `is_active` boolean default true terindeks, `urutan` unsigned default 0, `timestamps`.
- `langganans`: `id`, `kode_order` unik, `user_id` FK users cascade delete, `paket_langganan_id` FK nullable null on delete, `metode_pembayaran_id` FK nullable null on delete, `voucher_code_id` FK `voucher_codes` nullable null on delete, `label_paket`, `harga` unsigned, `durasi_hari` unsigned, `label_metode_pembayaran`, `detail_pembayaran` JSON, `kode_voucher` nullable, `persentase_diskon` unsigned tiny default 0, `nominal_diskon` unsigned default 0, `total_pembayaran` unsigned default 0, `status` string default menunggu pembayaran terindeks, `bukti_pembayaran_path` nullable, `tanggal_konfirmasi` nullable, `catatan_user`/`catatan_admin` text nullable, `diverifikasi_oleh` FK users nullable null on delete, `tanggal_verifikasi` nullable, `masa_aktif_mulai`/`masa_aktif_sampai` date nullable, `timestamps`, indeks `[user_id, created_at]`.
- `vouchers`: `id`, `label`, `masa_aktif` date nullable terindeks, `jumlah_diskon` unsigned tiny (persen), `dapat_dipakai_berulang` boolean default false, `timestamps`; voucher berulang otomatis menyelaraskan labelnya ke tabel `voucher_codes`.
- `voucher_codes`: `id`, `voucher_id` FK `vouchers` cascade delete, `code` unik, `timestamps`.
- `trial_premium`: `id`, `user_id` FK users nullable unik null on delete, `hp_normal(30)` unik, `email_normal(255)` unik, `mulai_pada` date, `berakhir_pada` date, `status(20)` default `aktif` terindeks (`aktif`/`berakhir`/`dikonversi`), `langganan_id` FK `langganans` nullable null on delete, `dikonversi_pada` nullable, `timestamps`, indeks `[status, berakhir_pada]`.

#### Log aktivitas

- `activity_log`: `id`, `log_name(255)` nullable terindeks, `description` text, `subject_type(255)` nullable + `subject_id` nullable terindeks (morph), `event(255)` nullable, `causer_type(255)` nullable + `causer_id` nullable terindeks (morph), `attribute_changes` JSON nullable, `properties` JSON nullable, `timestamps`. Diisi otomatis oleh trait `LogsActivity` pada model Sumber Dana, Buku Kas, Kategori, Transaksi, dan Utang/Piutang.

#### Pengaturan dan tabel framework

- `application_settings`: `key` string PK, `value` JSON, `timestamps`; dipakai untuk pengaturan global harga emas, trial, kontak admin, dan aktivasi tabungan emas. Key yang digunakan: `harga_emas` (override URL/source/timeout/cache), `trial` (`aktif` boolean default true, `durasi_hari` 1-90 default 30), `kontak` (`wa` nomor WhatsApp internasional tanpa `+`, default `628567851359` disisipkan via migration), dan `tabungan_emas` (`aktif` boolean default false untuk aktivasi fitur tabungan emas user).
- `personal_access_tokens`: tabel bawaan Laravel Sanctum untuk token API (`tokenable` morph, `name`, `token` hash unik, `abilities` JSON, `last_used_at`, `expires_at`); dipakai autentikasi bearer token pada `GET /api/admin/dashboard`.
- `cache`/`cache_locks`, `jobs`/`job_batches`/`failed_jobs`, `telescope_entries`/`telescope_entries_tags`/`telescope_monitoring` mengikuti bawaan Laravel/Telescope dan tidak menyimpan data bisnis.

Rangkuman ini dibuat berdasarkan implementasi yang tersedia di source code proyek pada 5 September 2026. Struktur dokumentasi dipisahkan menjadi backend dan frontend pada 12 September 2026. Skema database ditambahkan pada 10 Oktober 2026.
