<?php

namespace App\Http\Controllers;

use App\Filament\Widgets\AdminOverview;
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
}
