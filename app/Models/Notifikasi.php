<?php

namespace App\Models;

use App\Services\Fcm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'judul', 'isi', 'jenis', 'dibaca'])]
class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    // Setiap notifikasi baru juga dikirim sebagai push ke perangkat pengguna.
    protected static function booted(): void
    {
        static::created(function (Notifikasi $n) {
            Fcm::kirimKeUser((int) $n->user_id, (string) $n->judul, (string) $n->isi);
        });
    }

    // Notifikasi hanya dibuat kalau pengguna mengaktifkan jenisnya.
    public static function keUser(int $userId, string $judul, string $isi, string $jenis = 'info'): void
    {
        $user = User::find($userId);

        if ($user === null) {
            return;
        }

        if ($jenis === 'info' && ! $user->notif_info) {
            return;
        }

        if ($jenis === 'tindak' && ! $user->notif_tindak) {
            return;
        }

        static::create([
            'user_id' => $userId,
            'judul' => $judul,
            'isi' => $isi,
            'jenis' => $jenis,
        ]);
    }

    public static function kePeran(array $peran, string $judul, string $isi, string $jenis = 'tindak'): void
    {
        foreach (User::whereIn('peran', $peran)->pluck('id') as $id) {
            static::keUser((int) $id, $judul, $isi, $jenis);
        }
    }

    // Memberi tahu semua admin dan petugas verifikasi.
    public static function kePengelola(string $judul, string $isi, string $jenis = 'tindak'): void
    {
        static::kePeran(['admin', 'petugas_verifikasi'], $judul, $isi, $jenis);
    }

    protected function casts(): array
    {
        return [
            'dibaca' => 'boolean',
        ];
    }
}