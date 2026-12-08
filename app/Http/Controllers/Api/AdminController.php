<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PengajuanMustahik;
use App\Models\Penyaluran;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    private const BULAN = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    public function ringkasan(Request $request): JsonResponse
    {
        $peran = ['admin', 'petugas_verifikasi', 'petugas_penyaluran', 'pimpinan'];

        if (! in_array($request->user()->peran, $peran, true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        $disetujui = Transaksi::where('status', 'disetujui')
            ->get(['nominal', 'diverifikasi_pada', 'updated_at']);

        $perBulan = $disetujui
            ->groupBy(fn (Transaksi $t) => ($t->diverifikasi_pada ?? $t->updated_at)->format('Y-m'))
            ->map(fn ($kelompok) => (int) $kelompok->sum('nominal'));

        $grafik = [];
        for ($i = 5; $i >= 0; $i--) {
            $tanggal = now()->startOfMonth()->subMonths($i);
            $grafik[] = [
                'label' => self::BULAN[$tanggal->month - 1],
                'penerimaan' => $perBulan[$tanggal->format('Y-m')] ?? 0,
            ];
        }

        $totalTerima = (int) $disetujui->sum('nominal');
        $sudahSalur = Penyaluran::whereIn('status', ['dalam_proses', 'selesai']);
        $totalSalur = (int) (clone $sudahSalur)->sum('nominal');
        $salurBulanIni = (int) (clone $sudahSalur)
            ->whereYear('diputuskan_pada', now()->year)
            ->whereMonth('diputuskan_pada', now()->month)
            ->sum('nominal');

        return response()->json([
            'bulan' => self::BULAN[now()->month - 1].' '.now()->year,
            'penerimaan_bulan_ini' => $perBulan[now()->format('Y-m')] ?? 0,
            'penyaluran_bulan_ini' => $salurBulanIni,
            'saldo' => $totalTerima - $totalSalur,
            'grafik' => $grafik,
            'menunggu' => [
                'verifikasi_pembayaran' => Transaksi::where('status', 'menunggu_verifikasi')->count(),
                'pengajuan_penerima' => PengajuanMustahik::where('status', 'menunggu_verifikasi')->count(),
                'rencana_penyaluran' => Penyaluran::where('status', 'menunggu_pimpinan')->count(),
                'penyaluran_diproses' => Penyaluran::where('status', 'dalam_proses')->count(),
            ],
        ]);
    }
}