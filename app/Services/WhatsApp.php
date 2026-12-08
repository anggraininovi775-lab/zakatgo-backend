<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsApp
{
    public static function aktif(): bool
    {
        return (bool) config('whatsapp.aktif') && filled(config('whatsapp.token'));
    }

    // Mengubah nomor ke format 62xxxxxxxxxx (hanya angka).
    public static function normalisasi(string $nomor): string
    {
        $angka = preg_replace('/\D+/', '', $nomor) ?? '';

        if (str_starts_with($angka, '62')) {
            return $angka;
        }

        if (str_starts_with($angka, '0')) {
            return '62'.substr($angka, 1);
        }

        if (str_starts_with($angka, '8')) {
            return '62'.$angka;
        }

        return $angka;
    }

    // Mengembalikan true kalau pesan diterima gateway, false kalau tidak aktif atau gagal.
    public static function kirim(string $nomor, string $pesan): bool
    {
        if (! self::aktif()) {
            return false;
        }

        $target = self::normalisasi($nomor);

        if ($target === '') {
            return false;
        }

        try {
            $respons = Http::timeout(15)
                ->withHeaders(['Authorization' => (string) config('whatsapp.token')])
                ->asForm()
                ->post('https://api.fonnte.com/send', [
                    'target' => $target,
                    'message' => $pesan,
                ]);

            if ($respons->successful() && $respons->json('status') === true) {
                return true;
            }

            Log::warning('Pengiriman WhatsApp gagal', ['respons' => $respons->body()]);
        } catch (\Throwable $e) {
            Log::warning('Pengiriman WhatsApp error: '.$e->getMessage());
        }

        return false;
    }

    // Pengecekan manual: apakah Fonnte siap? Contoh hasil: status=connect | kuota=997 | berlaku sampai 1 Jan 2027
    public static function laporan(): string
    {
        if (! self::aktif()) {
            return 'BELUM siap: WHATSAPP_AKTIF belum true atau FONNTE_TOKEN kosong.';
        }

        try {
            $respons = Http::timeout(15)
                ->withHeaders(['Authorization' => (string) config('whatsapp.token')])
                ->post('https://api.fonnte.com/device');

            if ($respons->json('status') !== true) {
                return 'GAGAL: '.($respons->json('reason') ?? 'respons tidak dikenali');
            }

            return 'status='.$respons->json('device_status')
                .' | kuota='.$respons->json('quota')
                .' | berlaku sampai '.$respons->json('expired');
        } catch (\Throwable $e) {
            return 'GAGAL: '.$e->getMessage();
        }
    }
}