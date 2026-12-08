<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SesiController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identitas' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['identitas'])
            ->orWhere('no_whatsapp', $data['identitas'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['pesan' => 'Email/nomor HP atau kata sandi salah.'], 401);
        }

        if ($user->status_akun !== 'aktif') {
            return response()->json(['pesan' => 'Akun belum aktif. Selesaikan verifikasi OTP terlebih dahulu.'], 403);
        }

        return response()->json([
            'pesan' => 'Login berhasil.',
            'token' => $user->createToken('mobile')->plainTextToken,
            'pengguna' => [
                'id' => $user->id,
                'name' => $user->name,
                'kode_id' => $user->kode_id,
                'peran' => $user->peran,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['pesan' => 'Logout berhasil.']);
    }
}