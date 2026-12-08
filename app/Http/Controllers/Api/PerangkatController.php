<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Perangkat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerangkatController extends Controller
{
    // Mendaftarkan alamat push (token FCM) HP yang sedang login.
    public function simpan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:20'],
        ]);

        $akses = $request->user()->currentAccessToken();

        Perangkat::updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'token_akses_id' => $akses->id ?? null,
                'platform' => $data['platform'] ?? 'android',
            ],
        );

        return response()->json(['pesan' => 'Perangkat terdaftar.']);
    }
}