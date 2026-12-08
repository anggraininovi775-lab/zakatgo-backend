<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GantiNomor;
use App\Models\User;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class NomorController extends Controller
{
    // 1 permintaan awal + 3 kirim ulang dalam satu jam.
    private const BATAS_PER_JAM = 4;

    // Varian penulisan nomor yang sama (0812..., 62812..., +62812...).
    private function varian(string $nomor): array
    {
        $norm = WhatsApp::normalisasi($nomor);
        $daftar = [$nomor, $norm, '+'.$norm];

        if (str_starts_with($norm, '62')) {
            $daftar[] = '0'.substr($norm, 2);
        }

        return array_values(array_unique($daftar));
    }

    // Langkah 1: kirim kode OTP ke nomor baru.
    public function minta(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nomor_baru' => ['required', 'string', 'max:25'],
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            return response()->json(['pesan' => 'Kata sandi salah.'], 422);
        }

        $nomor = preg_replace('/\D+/', '', $data['nomor_baru']) ?? '';

        if (strlen($nomor) < 9 || strlen($nomor) > 15) {
            return response()->json(['pesan' => 'Nomor WhatsApp tidak valid.'], 422);
        }

        $varian = $this->varian($nomor);

        if (in_array((string) $user->no_whatsapp, $varian, true)) {
            return response()->json(['pesan' => 'Nomor baru sama dengan nomor saat ini.'], 422);
        }

        if (User::where('id', '!=', $user->id)->whereIn('no_whatsapp', $varian)->exists()) {
            return response()->json(['pesan' => 'Nomor WhatsApp sudah dipakai akun lain.'], 422);
        }

        $dalamSejam = GantiNomor::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($dalamSejam >= self::BATAS_PER_JAM) {
            return response()->json([
                'pesan' => 'Batas permintaan kode tercapai. Silakan coba lagi dalam 1 jam.',
            ], 429);
        }

        $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        GantiNomor::create([
            'user_id' => $user->id,
            'nomor_baru' => $nomor,
            'kode' => $kode,
            'kedaluwarsa_pada' => now()->addMinutes(5),
            'terpakai' => false,
        ]);

        $terkirim = WhatsApp::kirim(
            $nomor,
            "ZakatGo: kode verifikasi nomor baru Anda adalah {$kode}. "
            .'Berlaku 5 menit. Jangan bagikan kode ini kepada siapa pun.',
        );

        $respons = [
            'pesan' => $terkirim
                ? 'Kode verifikasi dikirim ke nomor baru melalui WhatsApp.'
                : 'Kode verifikasi belum dapat dikirim melalui WhatsApp.',
            'otp_terkirim' => $terkirim,
        ];

        if (! $terkirim && config('app.debug')) {
            $respons['otp_debug'] = $kode;
        }

        return response()->json($respons);
    }

    // Langkah 2: kode benar, nomor di akun diganti.
    public function verifikasi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        $baris = GantiNomor::where('user_id', $user->id)
            ->where('kode', $data['kode'])
            ->where('terpakai', false)
            ->where('kedaluwarsa_pada', '>', now())
            ->latest()
            ->first();

        if (! $baris) {
            return response()->json(['pesan' => 'Kode salah atau sudah kedaluwarsa.'], 422);
        }

        // Pastikan nomor itu belum diambil akun lain sejak kode diminta.
        if (User::where('id', '!=', $user->id)
            ->whereIn('no_whatsapp', $this->varian($baris->nomor_baru))
            ->exists()) {
            return response()->json(['pesan' => 'Nomor WhatsApp sudah dipakai akun lain.'], 422);
        }

        $user->update(['no_whatsapp' => $baris->nomor_baru]);

        GantiNomor::where('user_id', $user->id)
            ->where('terpakai', false)
            ->update(['terpakai' => true]);

        return response()->json([
            'pesan' => 'Nomor WhatsApp berhasil diubah.',
            'no_whatsapp' => $baris->nomor_baru,
        ]);
    }
}