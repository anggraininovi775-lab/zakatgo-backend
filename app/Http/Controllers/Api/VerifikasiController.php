<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class VerifikasiController extends Controller
{
    // Hanya admin dan petugas verifikasi yang boleh memakai jalur ini.
    private function dilarang(Request $request): ?JsonResponse
    {
        if (! in_array($request->user()->peran, ['admin', 'petugas_verifikasi'], true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        return null;
    }

    public function index(Request $request): JsonResponse
    {
        if ($tolak = $this->dilarang($request)) {
            return $tolak;
        }

        $daftar = Transaksi::where('status', 'menunggu_verifikasi')
            ->oldest()
            ->get()
            ->map(fn (Transaksi $t) => $this->ringkas($t));

        return response()->json(['data' => $daftar]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->dilarang($request)) {
            return $tolak;
        }

        $transaksi = Transaksi::findOrFail($id);

        return response()->json(['data' => $this->ringkas($transaksi)]);
    }

    public function bukti(Request $request, int $id)
    {
        if ($tolak = $this->dilarang($request)) {
            return $tolak;
        }

        $transaksi = Transaksi::findOrFail($id);

        if (! $transaksi->bukti_path || ! Storage::disk('public')->exists($transaksi->bukti_path)) {
            return response()->json(['pesan' => 'Bukti tidak ditemukan.'], 404);
        }

        return Storage::disk('public')->response($transaksi->bukti_path);
    }

    public function setujui(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->dilarang($request)) {
            return $tolak;
        }

        $transaksi = Transaksi::findOrFail($id);

        if ($transaksi->status !== 'menunggu_verifikasi') {
            return response()->json([
                'pesan' => 'Transaksi ini tidak sedang menunggu verifikasi (status: '.$transaksi->status.').',
            ], 422);
        }

        $transaksi->update([
            'status' => 'disetujui',
            'catatan_penolakan' => null,
            'diverifikasi_oleh' => $request->user()->id,
            'diverifikasi_pada' => now(),
        ]);

        return response()->json([
            'pesan' => 'Pembayaran disetujui.',
            'data' => $this->ringkas($transaksi->refresh()),
        ]);
    }

    public function tolak(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->dilarang($request)) {
            return $tolak;
        }

        $data = $request->validate([
            'catatan' => ['required', 'string', 'max:500'],
        ]);

        $transaksi = Transaksi::findOrFail($id);

        if ($transaksi->status !== 'menunggu_verifikasi') {
            return response()->json([
                'pesan' => 'Transaksi ini tidak sedang menunggu verifikasi (status: '.$transaksi->status.').',
            ], 422);
        }

        $transaksi->update([
            'status' => 'ditolak',
            'catatan_penolakan' => $data['catatan'],
            'diverifikasi_oleh' => $request->user()->id,
            'diverifikasi_pada' => now(),
        ]);

        return response()->json([
            'pesan' => 'Pembayaran ditolak dengan catatan.',
            'data' => $this->ringkas($transaksi->refresh()),
        ]);
    }

    private function ringkas(Transaksi $t): array
    {
        $muzakki = User::find($t->user_id);

        return [
            'id' => $t->id,
            'kode_trx' => $t->kode_trx,
            'muzakki' => $muzakki?->name,
            'kode_id_muzakki' => $muzakki?->kode_id,
            'jenis_zakat' => $t->jenis_zakat,
            'nominal' => $t->nominal,
            'metode' => $t->metode,
            'status' => $t->status,
            'catatan_penolakan' => $t->catatan_penolakan,
            'dibuat_pada' => $t->created_at?->toIso8601String(),
        ];
    }
}