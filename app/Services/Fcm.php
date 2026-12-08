<?php

namespace App\Services;

use App\Models\Perangkat;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Fcm
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private static function jalurKredensial(): ?string
    {
        $jalur = (string) config('firebase.credentials');

        if ($jalur === '') {
            return null;
        }

        $mutlak = str_starts_with($jalur, '/') || preg_match('/^[A-Za-z]:/', $jalur) === 1;

        return $mutlak ? $jalur : base_path($jalur);
    }

    public static function aktif(): bool
    {
        $jalur = self::jalurKredensial();

        return filled(config('firebase.project_id')) && $jalur !== null && is_file($jalur);
    }

    private static function tokenAkses(): string
    {
        return Cache::remember('fcm_token_akses', 3000, function () {
            $kredensial = new ServiceAccountCredentials(
                self::SCOPE,
                json_decode((string) file_get_contents((string) self::jalurKredensial()), true),
            );

            return (string) $kredensial->fetchAuthToken()['access_token'];
        });
    }

    // Pengecekan manual: apakah pengaturan Firebase di server sudah benar?
    public static function cek(): string
    {
        if (! self::aktif()) {
            return 'BELUM siap: FIREBASE_PROJECT_ID kosong atau file kredensial tidak ditemukan.';
        }

        try {
            Cache::forget('fcm_token_akses');
            self::tokenAkses();

            return 'OK: token akses Firebase berhasil diperoleh.';
        } catch (\Throwable $e) {
            return 'GAGAL: '.$e->getMessage();
        }
    }

    // Diagnosis: kirim langsung ke semua perangkat milik akun dan tampilkan jawaban Firebase.
    public static function uji(string $email): string
    {
        $user = \App\Models\User::where('email', $email)->first();

        if (! $user) {
            return 'Akun tidak ditemukan.';
        }

        if (! self::aktif()) {
            return 'Firebase belum siap. Jalankan Fcm::cek() dan periksa .env.';
        }

        $daftar = Perangkat::where('user_id', $user->id)->get();

        if ($daftar->isEmpty()) {
            return 'Akun ini belum punya perangkat terdaftar. Buka aplikasi di HP, login dengan akun ini, dan izinkan notifikasi.';
        }

        $hasil = [];

        try {
            $akses = self::tokenAkses();
            $url = 'https://fcm.googleapis.com/v1/projects/'
                .config('firebase.project_id').'/messages:send';

            foreach ($daftar as $p) {
                $sesi = DB::table('personal_access_tokens')
                    ->where('id', $p->token_akses_id)
                    ->exists();

                $respons = Http::withToken($akses)->timeout(8)->post($url, [
                    'message' => [
                        'token' => $p->token,
                        'notification' => ['title' => 'Uji langsung', 'body' => 'Halo dari server ZakatGo'],
                        'android' => ['priority' => 'HIGH'],
                    ],
                ]);

                $hasil[] = 'Perangkat #'.$p->id
                    .' | sesi_aktif='.($sesi ? 'ya' : 'TIDAK')
                    .' | Firebase: '.$respons->status().' '
                    .substr((string) preg_replace('/\s+/', ' ', $respons->body()), 0, 300);
            }
        } catch (\Throwable $e) {
            $hasil[] = 'Error: '.$e->getMessage();
        }

        return implode(PHP_EOL, $hasil);
    }

    // Kirim push ke perangkat milik pengguna yang sesinya masih aktif. Tidak pernah melempar error.
    public static function kirimKeUser(int $userId, string $judul, string $isi): void
    {
        if (! self::aktif()) {
            return;
        }

        try {
            $daftar = Perangkat::where('user_id', $userId)
                ->whereIn('token_akses_id', DB::table('personal_access_tokens')->select('id'))
                ->get();

            if ($daftar->isEmpty()) {
                return;
            }

            $akses = self::tokenAkses();
            $url = 'https://fcm.googleapis.com/v1/projects/'
                .config('firebase.project_id').'/messages:send';

            foreach ($daftar as $p) {
                $respons = Http::withToken($akses)->timeout(5)->post($url, [
                    'message' => [
                        'token' => $p->token,
                        'notification' => ['title' => $judul, 'body' => $isi],
                        'android' => ['priority' => 'HIGH'],
                    ],
                ]);

                if ($respons->successful()) {
                    continue;
                }

                if ($respons->status() === 404 || str_contains($respons->body(), 'UNREGISTERED')) {
                    $p->delete();
                } else {
                    Log::warning('Push FCM gagal', [
                        'status' => $respons->status(),
                        'respons' => $respons->body(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Push FCM error: '.$e->getMessage());
        }
    }
}