<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'kode_trx', 'user_id', 'jenis_zakat', 'nominal', 'metode', 'status',
    'bukti_path', 'batas_unggah', 'catatan_penolakan',
    'diverifikasi_oleh', 'diverifikasi_pada',
])]
class Transaksi extends Model
{
    protected $table = 'transaksi';

    protected static function booted(): void
    {
        static::created(function (Transaksi $t) {
            self::kirim(
                $t,
                'Transaksi dibuat',
                $t->kode_trx.' menunggu pembayaran. Unggah bukti dalam 24 jam.',
                'tindak',
            );
        });

        static::updated(function (Transaksi $t) {
            if (! $t->wasChanged('status')) {
                return;
            }

            $pesan = match ($t->status) {
                'menunggu_verifikasi' => [
                    'Bukti diterima',
                    $t->kode_trx.' sedang diverifikasi admin.',
                    'info',
                ],
                'disetujui' => [
                    'Pembayaran disetujui',
                    $t->kode_trx.' telah disetujui. Jazakumullahu khairan.',
                    'info',
                ],
                'ditolak' => [
                    'Pembayaran ditolak',
                    $t->kode_trx.' ditolak. Catatan: '.($t->catatan_penolakan ?? '-'),
                    'tindak',
                ],
                default => null,
            };

            if ($pesan === null) {
                return;
            }

            [$judul, $isi, $jenis] = $pesan;
            self::kirim($t, $judul, $isi, $jenis);

            if ($t->status === 'menunggu_verifikasi') {
                Notifikasi::kePengelola(
                    'Pembayaran menunggu verifikasi',
                    $t->kode_trx.' menunggu diverifikasi.',
                );
            }
        });
    }

    // Notifikasi hanya dibuat kalau pengguna mengaktifkan jenisnya.
    private static function kirim(Transaksi $t, string $judul, string $isi, string $jenis): void
    {
        $user = User::find($t->user_id);

        if ($user === null) {
            return;
        }

        if ($jenis === 'info' && ! $user->notif_info) {
            return;
        }

        if ($jenis === 'tindak' && ! $user->notif_tindak) {
            return;
        }

        Notifikasi::create([
            'user_id' => $t->user_id,
            'judul' => $judul,
            'isi' => $isi,
            'jenis' => $jenis,
        ]);
    }

    protected function casts(): array
    {
        return [
            'batas_unggah' => 'datetime',
            'diverifikasi_pada' => 'datetime',
            'nominal' => 'integer',
        ];
    }
}