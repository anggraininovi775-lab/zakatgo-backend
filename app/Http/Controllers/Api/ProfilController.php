<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfilController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->bentuk($request));
    }

    public function perbarui(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);

        return response()->json(array_merge(
            ['pesan' => 'Profil diperbarui.'],
            $this->bentuk($request),
        ));
    }

    public function ubahKataSandi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password_lama' => ['required', 'string'],
            'password_baru' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();

        if (! Hash::check($data['password_lama'], $user->password)) {
            return response()->json(['pesan' => 'Kata sandi lama salah.'], 422);
        }

        $user->update(['password' => Hash::make($data['password_baru'])]);

        return response()->json(['pesan' => 'Kata sandi diperbarui.']);
    }

    public function unggahFoto(Request $request): JsonResponse
    {
        $request->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $user = $request->user();

        if ($user->foto_profil) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        $user->foto_profil = $request->file('foto')->store('foto-profil', 'public');
        $user->save();

        return response()->json(['pesan' => 'Foto profil diperbarui.']);
    }

    public function foto(Request $request)
    {
        $path = $request->user()->foto_profil;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return response()->json(['pesan' => 'Belum ada foto.'], 404);
        }

        return Storage::disk('public')->response($path);
    }

    public function simpanNotifikasi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'info' => ['required', 'boolean'],
            'tindak' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $user->notif_info = $data['info'];
        $user->notif_tindak = $data['tindak'];
        $user->save();

        return response()->json(array_merge(
            ['pesan' => 'Pengaturan notifikasi disimpan.'],
            $this->bentuk($request),
        ));
    }

    private function bentuk(Request $request): array
    {
        $u = $request->user()->fresh();

        $disetujui = Transaksi::where('user_id', $u->id)
            ->where('status', 'disetujui')
            ->whereYear('created_at', now()->year);

        return [
            'pengguna' => [
                'name' => $u->name,
                'kode_id' => $u->kode_id,
                'peran' => $u->peran,
                'status_akun' => $u->status_akun,
                'nik_samar' => $this->samarkanNik($u->nik),
                'no_whatsapp' => $u->no_whatsapp,
                'email' => $u->email,
                'terdaftar_sejak' => $u->created_at?->toIso8601String(),
                'ada_foto' => $u->foto_profil !== null,
            ],
            'notifikasi' => [
                'info' => (bool) $u->notif_info,
                'tindak' => (bool) $u->notif_tindak,
            ],
            'ringkasan' => [
                'tahun' => now()->year,
                'total_disetujui' => (int) (clone $disetujui)->sum('nominal'),
                'jumlah_transaksi' => (clone $disetujui)->count(),
            ],
        ];
    }

    private function samarkanNik(?string $nik): string
    {
        if (! $nik || strlen($nik) < 8) {
            return '-';
        }

        return substr($nik, 0, 4).' **** **** '.substr($nik, -4);
    }
}