<?php

namespace App\Http\Controllers;

use App\Filament\Widgets\AdminOverview;
use App\Models\User;
use App\Services\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardApiController extends Controller
{
    /**
     * Data ringkasan dashboard admin, sama seperti widget AdminOverview
     * (agregat administrasi tanpa rincian keuangan pribadi pengguna).
     */
    public function ringkasan(Request $request): JsonResponse
    {
        // Sanctum sudah menjamin autentikasi token; di sini hanya membatasi ke admin.
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        // Cache yang sama dengan widget agar angka konsisten dan beban DB rendah.
        $data = DashboardCache::remember('admin', $request->user()->id, function () {
            // Statistik diambil dari getStats() widget agar logika tetap satu sumber.
            $method = new \ReflectionMethod(AdminOverview::class, 'getStats');
            $method->setAccessible(true);

            $stats = $method->invoke(app(AdminOverview::class));

            return collect($stats)->mapWithKeys(fn ($stat) => [
                // Label widget dipakai sebagai kunci agar selaras dengan UI.
                $stat->getLabel() => $stat->getValue(),
            ])->all();
        });

        return response()->json([
            'data' => [
                'pengguna' => $data['Pengguna'] ?? null,
                'premium_aktif' => $data['Premium aktif'] ?? null,
                'menunggu_verifikasi' => $data['Menunggu verifikasi'] ?? null,
                'trial_aktif' => $data['Trial aktif'] ?? null,
                'total_trial' => $data['Total trial'] ?? null,
            ],
        ]);
    }

    /**
     * Daftar pengguna terdaftar: hanya atribut ringan, urut terbaru (id desc).
     */
    public function pengguna(Request $request): JsonResponse
    {
        // Sanctum sudah menjamin autentikasi token; di sini hanya membatasi ke admin.
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        $pengguna = User::query()
            // Hanya atribut yang diminta agar payload ringkas dan tidak membocorkan data pribadi.
            ->select(['id', 'created_at', 'email_verified_at', 'last_login_at', 'masa_aktif'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 50))
            ->withQueryString();

        return response()->json([
            'data' => collect($pengguna->items())->map(fn (User $user) => [
                'id' => $user->id,
                'registered_at' => $user->created_at?->toISOString(),
                'verified_at' => $user->email_verified_at?->toISOString(),
                'last_login_at' => $user->last_login_at?->toISOString(),
                // Masa aktif langganan dalam format tanggal (Y-m-d); null bila tidak berlangganan.
                'masa_aktif' => $user->masa_aktif?->toDateString(),
            ])->all(),
            'meta' => [
                'current_page' => $pengguna->currentPage(),
                'last_page' => $pengguna->lastPage(),
                'per_page' => $pengguna->perPage(),
                'total' => $pengguna->total(),
            ],
        ]);
    }
}
