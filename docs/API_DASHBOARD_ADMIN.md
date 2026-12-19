# Dokumentasi API Dashboard Admin

API untuk mengambil data ringkasan yang tampil pada Dashboard Admin (widget **Ringkasan administrasi**). Data bersifat agregat dan tidak memuat rincian keuangan pribadi pengguna.

## Endpoint

```
GET /api/admin/dashboard
```

## Autentikasi

Endpoint ini **wajib** diakses menggunakan bearer token Laravel Sanctum (personal access token) milik pengguna admin.

| Kondisi | Hasil |
|---|---|
| Tanpa header `Authorization` | `401 Unauthorized` |
| Token valid tapi tanpa ability `admin-dashboard` | `403 Forbidden` |
| Token milik pengguna non-admin | `403 Forbidden` |
| Token admin dengan ability `admin-dashboard` | `200 OK` |

### Membuat token

Token dibuat sekali dari akun admin, misalnya lewat `php artisan tinker`:

```php
$admin = User::where('role', 'admin')->first();
$token = $admin->createToken('monitoring', ['admin-dashboard']);
$token->plainTextToken; // simpan nilai ini, hanya tampil sekali
```

> Catatan: token yang dibuat tanpa ability memiliki `["*"]` dan lolos semua pemeriksaan ability. Selalu tentukan ability secara eksplisit (`['admin-dashboard']`) saat membuat token untuk API ini.

### Cara memanggil

```bash
curl -H "Authorization: Bearer <TOKEN>" https://domain-anda/api/admin/dashboard
```

## Respons

### 200 OK

```json
{
    "data": {
        "pengguna": 12,
        "premium_aktif": 3,
        "menunggu_verifikasi": 1,
        "trial_aktif": 2,
        "total_trial": 9
    }
}
```

| Kolom | Tipe | Keterangan |
|---|---|---|
| `pengguna` | integer | Jumlah pengguna non-admin. |
| `premium_aktif` | integer | Akun non-admin dengan masa aktif berlaku hari ini. |
| `menunggu_verifikasi` | integer | Langganan dengan status menunggu verifikasi pembayaran. |
| `trial_aktif` | integer | Trial Premium berstatus aktif. |
| `total_trial` | integer | Seluruh trial Premium yang pernah dibuat. |

Angka identik dengan widget Dashboard Admin karena keduanya membaca cache `DashboardCache` yang sama; perubahan data pengguna, langganan, atau trial otomatis membatalkan cache terkait.

### Respons error

```json
// 401 tanpa token
{"message": "Unauthenticated."}

// 403 token tanpa ability atau bukan admin
{"message": "This action is unauthorized."}
```

## Contoh pemakaian

### PHP (Laravel HTTP client)

```php
$response = Http::withToken(config('services.apku.token'))
    ->get('https://domain-anda/api/admin/dashboard');

$data = $response->json('data');
```

### Python

```python
import requests

resp = requests.get(
    "https://domain-anda/api/admin/dashboard",
    headers={"Authorization": "Bearer <TOKEN>"},
    timeout=15,
)
resp.raise_for_status()
print(resp.json()["data"])
```

## Endpoint daftar pengguna terdaftar

```
GET /api/admin/pengguna
```

Autentikasi identik dengan endpoint dashboard: bearer token admin dengan ability `admin-dashboard`.

### Parameter query (opsional)

| Parameter | Default | Keterangan |
|---|---|---|
| `per_page` | 50 | Jumlah baris per halaman. |
| `page` | 1 | Nomor halaman. |

### Respons 200

Data diurutkan berdasarkan `id` terbesar (terbaru) lebih dulu.

```json
{
    "data": [
        {
            "id": 42,
            "registered_at": "2026-12-16T09:00:00.000000Z",
            "verified_at": "2026-12-17T10:30:00.000000Z",
            "last_login_at": "2026-12-19T08:12:00.000000Z",
            "masa_aktif": "2027-01-19"
        }
    ],
    "meta": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 50,
        "total": 1
    }
}
```

| Kolom | Keterangan |
|---|---|
| `id` | ID pengguna. |
| `registered_at` | Waktu pendaftaran (`created_at`, ISO-8601 UTC). |
| `verified_at` | Waktu verifikasi email; `null` bila belum terverifikasi. |
| `last_login_at` | Waktu login terakhir; `null` bila belum pernah login. |
| `masa_aktif` | Tanggal berakhirnya masa aktif langganan (Y-m-d); `null` bila tidak berlangganan. |

Contoh:

```bash
curl -H "Authorization: Bearer <TOKEN>" "https://domain-anda/api/admin/pengguna?per_page=25&page=2"
```

## Catatan respons

Semua permintaan ke `/api/*` (termasuk endpoint ini) selalu memperoleh respons JSON — tanpa header `Accept: application/json` sekalipun. Redirect ke halaman login tidak pernah terjadi pada route API.

## Keterangan teknis

- Route: `routes/api.php`, controller `App\Http\Controllers\AdminDashboardApiController`.
- Middleware: `auth:sanctum` dan `ability` (`CheckAbilities`, alias didaftarkan di `bootstrap/app.php`).
- Token disimpan pada tabel `personal_access_tokens` (bawaan Sanctum), hanya hash token yang disimpan.
- Cache statistik memakai `DashboardCache::remember('admin', ...)` dengan dependensi tabel `users`, `langganans`, dan `trial_premium`.

## Test

Test endpoint berada di `tests/Feature/Api/AdminDashboardApiTest.php` dan dijalankan dengan:

```bash
php artisan test --filter=AdminDashboardApiTest --parallel
```
