<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class LupaSandiController extends Controller
{
    // Langkah 1: pengguna memasukkan email atau nomor HP, sistem mengirim OTP.
    public function minta(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identitas' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['identitas'])
            ->orWhere('no_whatsapp', $data['identitas'])
            ->first();

        if (! $user) {
            return response()->json(['pesan' => 'Akun tidak ditemukan.'], 404);
        }

        $otp = OtpCode::buatDanKirim($user);

        $respons = [
            'pesan' => $otp['terkirim']
                ? 'Kode OTP dikirim melalui WhatsApp.'
                : 'Kode OTP belum dapat dikirim melalui WhatsApp.',
            'user_id' => $user->id,
            'otp_terkirim' => $otp['terkirim'],
        ];

        if (! $otp['terkirim'] && config('app.debug')) {
            $respons['otp_debug'] = $otp['kode'];
        }

        return response()->json($respons);
    }

    // Langkah 2: OTP benar, kata sandi diganti.
    public function aturUlang(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'kode' => ['required', 'digits:6'],
            'password_baru' => ['required', 'confirmed', Password::min(8)],
        ]);

        $otp = OtpCode::where('user_id', $data['user_id'])
            ->where('kode', $data['kode'])
            ->where('terpakai', false)
            ->where('kedaluwarsa_pada', '>', now())
            ->latest()
            ->first();

        if (! $otp) {
            return response()->json([
                'pesan' => 'Kode OTP salah atau sudah kedaluwarsa.',
            ], 422);
        }

        $otp->update(['terpakai' => true]);

        $user = User::findOrFail($data['user_id']);
        $user->update(['password' => Hash::make($data['password_baru'])]);

        // Semua sesi lama dikeluarkan supaya akun aman.
        $user->tokens()->delete();

        return response()->json([
            'pesan' => 'Kata sandi berhasil diatur ulang. Silakan masuk.',
        ]);
    }
}