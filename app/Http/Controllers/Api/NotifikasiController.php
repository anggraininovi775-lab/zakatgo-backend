<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $daftar = Notifikasi::where('user_id', $userId)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (Notifikasi $n) => [
                'id' => $n->id,
                'judul' => $n->judul,
                'isi' => $n->isi,
                'jenis' => $n->jenis,
                'baru' => ! $n->dibaca,
                'dibuat_pada' => $n->created_at?->toIso8601String(),
            ]);

        // Setelah daftar diambil, semua notifikasi ditandai sudah dibaca.
        Notifikasi::where('user_id', $userId)
            ->where('dibaca', false)
            ->update(['dibaca' => true]);

        return response()->json(['data' => $daftar]);
    }
}