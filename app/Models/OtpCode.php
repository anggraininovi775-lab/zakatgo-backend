<?php

namespace App\Models;

use App\Services\WhatsApp;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'kode', 'kedaluwarsa_pada', 'terpakai'])]
class OtpCode extends Model
{
    // Membuat OTP 6 digit, menyimpannya, lalu mencoba mengirim lewat WhatsApp.
    public static function buatDanKirim(User $user): array
    {
        $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        static::create([
            'user_id' => $user->id,
            'kode' => $kode,
            'kedaluwarsa_pada' => now()->addMinutes(5),
            'terpakai' => false,
        ]);

        $terkirim = WhatsApp::kirim(
            (string) $user->no_whatsapp,
            "ZakatGo: kode OTP Anda adalah {$kode}. Berlaku 5 menit. "
            .'Jangan bagikan kode ini kepada siapa pun.',
        );

        return ['kode' => $kode, 'terkirim' => $terkirim];
    }

    protected function casts(): array
    {
        return [
            'kedaluwarsa_pada' => 'datetime',
            'terpakai' => 'boolean',
        ];
    }
}