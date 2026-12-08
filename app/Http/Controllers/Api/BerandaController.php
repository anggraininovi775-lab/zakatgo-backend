<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Penyaluran;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BerandaController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        // Transaksi yang melewati batas unggah 24 jam otomatis kedaluwarsa.
        Transaksi::where('user_id', $user->id)
            ->where('status', 'menunggu_pembayaran')
            ->where('batas_unggah', '<', now())
            ->update(['status' => 'kedaluwarsa']);

        $totalTahunIni = (int) Transaksi::where('user_id', $user->id)
            ->where('status', 'disetujui')
            ->whereYear('created_at', now()->year)
            ->sum('nominal');

        $terima = (int) Transaksi::where('status', 'disetujui')->sum('nominal');
        $salur = (int) Penyaluran::whereIn('status', ['dalam_proses', 'selesai'])->sum('nominal');

        $terbaru = Transaksi::where('user_id', $user->id)
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Transaksi $t) => [
                'id' => $t->id,
                'kode_trx' => $t->kode_trx,
                'jenis_zakat' => $t->jenis_zakat,
                'nominal' => $t->nominal,
                'status' => $t->status,
            ]);

        return response()->json([
            'total_zakat_tahun_ini' => $totalTahunIni,
            'transparansi' => [
                'terima' => $terima,
                'salur' => $salur,
                'saldo' => $terima - $salur,
            ],
            'transaksi_terbaru' => $terbaru,
        ]);
    }
}