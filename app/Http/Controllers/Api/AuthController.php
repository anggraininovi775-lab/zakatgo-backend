<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    // Maksimal kirim ulang OTP per jam (di luar OTP pertama saat mendaftar).
    private const BATAS_KIRIM_ULANG = 3;

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'digits:16', 'unique:users,nik'],
            'no_whatsapp' => ['required', 'string', 'max:20', 'unique:users,no_whatsapp'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'setuju' => ['accepted'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'nik' => $data['nik'],
            'no_whatsapp' => $data['no_whatsapp'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'peran' => 'muzakki',
            'status_akun' => 'menunggu_otp',
        ]);

        return response()->json(array_merge(
            [
                'user_id' => $user->id,
                'sisa_kirim_ulang' => self::BATAS_KIRIM_ULANG,
            ],
            $this->kirimOtp($user, 'Registrasi berhasil.'),
        ), 201);
    }

    public function kirimUlangOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $user = User::findOrFail($data['user_id']);

        if ($user->status_akun !== 'menunggu_otp') {
            return response()->json(['pesan' => 'Akun ini sudah aktif.'], 422);
        }

        // OTP pertama ikut dihitung: 1 OTP awal + 3 kirim ulang = 4 dalam satu jam.
        $dalamSejam = OtpCode::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($dalamSejam >= self::BATAS_KIRIM_ULANG + 1) {
            return response()->json([
                'pesan' => 'Batas kirim ulang OTP ('.self::BATAS_KIRIM_ULANG
                    .' kali) tercapai. Silakan coba lagi dalam 1 jam.',
                'sisa_kirim_ulang' => 0,
            ], 429);
        }

        $respons = $this->kirimOtp($user, 'Kode OTP baru dibuat.');
        $respons['sisa_kirim_ulang'] = max(
            0,
            self::BATAS_KIRIM_ULANG + 1 - ($dalamSejam + 1),
        );

        return response()->json($respons);
    }

    public function verifikasiOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'kode' => ['required', 'digits:6'],
        ]);

        $user = User::findOrFail($data['user_id']);

        if ($user->status_akun !== 'menunggu_otp') {
            return response()->json(['pesan' => 'Akun ini sudah aktif.'], 422);
        }

        $otp = OtpCode::where('user_id', $user->id)
            ->where('kode', $data['kode'])
            ->where('terpakai', false)
            ->where('kedaluwarsa_pada', '>', now())
            ->latest()
            ->first();

        if (! $otp) {
            return response()->json(['pesan' => 'Kode OTP salah atau sudah kedaluwarsa.'], 422);
        }

        $otp->update(['terpakai' => true]);

        $awalan = 'MZK-'.now()->format('ym').'-';
        $urutan = User::where('kode_id', 'like', $awalan.'%')->count() + 1;

        $user->update([
            'kode_id' => $awalan.str_pad((string) $urutan, 4, '0', STR_PAD_LEFT),
            'status_akun' => 'aktif',
        ]);

        return response()->json([
            'pesan' => 'Akun aktif.',
            'kode_id' => $user->kode_id,
            'token' => $user->createToken('mobile')->plainTextToken,
        ]);
    }

    // Membuat dan mengirim OTP. Kode hanya ditampilkan di respons saat mode debug
    // dan pengiriman WhatsApp tidak berhasil (misalnya belum dipasang).
    private function kirimOtp(User $user, string $awal): array
    {
        $otp = OtpCode::buatDanKirim($user);

        $respons = [
            'pesan' => $otp['terkirim']
                ? $awal.' Kode OTP dikirim melalui WhatsApp.'
                : $awal.' Kode OTP belum dapat dikirim melalui WhatsApp.',
            'otp_terkirim' => $otp['terkirim'],
        ];

        if (! $otp['terkirim'] && config('app.debug')) {
            $respons['otp_debug'] = $otp['kode'];
        }

        return $respons;
    }
}