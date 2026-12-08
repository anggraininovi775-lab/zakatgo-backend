<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LaporanSah;
use App\Models\Pengaturan;
use App\Models\Penyaluran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PimpinanController extends Controller
{
    // Aktivitas terakhir pimpinan: persetujuan penyaluran dan pengesahan laporan.
    public function aktivitas(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->peran !== 'pimpinan') {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        $keputusan = Penyaluran::where('diputuskan_oleh', $user->id)
            ->whereNotNull('diputuskan_pada')
            ->latest('diputuskan_pada')
            ->limit(10)
            ->get()
            ->map(function (Penyaluran $p) {
                $disetujui = $p->status !== 'ditolak';

                return [
                    'jenis' => $disetujui ? 'penyaluran_disetujui' : 'penyaluran_ditolak',
                    'judul' => $disetujui ? 'Menyetujui penyaluran' : 'Menolak penyaluran',
                    'keterangan' => ($p->kode_dst ?? 'Rencana penyaluran')
                        .' • Rp '.number_format($p->nominal, 0, ',', '.'),
                    'waktu' => $p->diputuskan_pada->toIso8601String(),
                ];
            });

        $pengesahan = LaporanSah::where('disahkan_oleh', $user->id)
            ->latest('disahkan_pada')
            ->limit(10)
            ->get()
            ->map(fn (LaporanSah $l) => [
                'jenis' => 'laporan_disahkan',
                'judul' => 'Mengesahkan laporan',
                'keterangan' => $l->dari->format('d/m/Y').' - '.$l->sampai->format('d/m/Y'),
                'waktu' => $l->disahkan_pada->toIso8601String(),
            ]);

        $gabung = $keputusan->concat($pengesahan)
            ->sortByDesc('waktu')
            ->take(10)
            ->values();

        return response()->json([
            'lembaga' => Pengaturan::ambil('atas_nama', 'Lembaga Zakat ZakatGo (contoh)'),
            'jumlah_keputusan' => Penyaluran::where('diputuskan_oleh', $user->id)->count(),
            'jumlah_pengesahan' => LaporanSah::where('disahkan_oleh', $user->id)->count(),
            'aktivitas' => $gabung,
        ]);
    }
}