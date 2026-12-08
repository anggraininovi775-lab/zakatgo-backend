<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\PengajuanMustahik;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class MustahikController extends Controller
{
    private const ASNAF = [
        'fakir', 'miskin', 'amil', 'muallaf',
        'riqab', 'gharimin', 'fisabilillah', 'ibnu_sabil',
    ];

    public function ajukan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'digits:16', 'unique:users,nik'],
            'no_kk' => ['required', 'digits:16'],
            'no_whatsapp' => ['required', 'string', 'max:20', 'unique:users,no_whatsapp'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'alamat' => ['required', 'string', 'max:500'],
            'kategori_asnaf' => ['required', Rule::in(self::ASNAF)],
            'kondisi_ekonomi' => ['required', 'string', 'max:500'],
            'ktp' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'kk' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'surat' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $user = User::create([
                'name' => $data['name'],
                'nik' => $data['nik'],
                'no_whatsapp' => $data['no_whatsapp'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'peran' => 'mustahik',
                'status_akun' => 'aktif',
            ]);

            PengajuanMustahik::create([
                'user_id' => $user->id,
                'no_kk' => $data['no_kk'],
                'alamat' => $data['alamat'],
                'kategori_asnaf' => $data['kategori_asnaf'],
                'kondisi_ekonomi' => $data['kondisi_ekonomi'],
                'ktp_path' => $request->file('ktp')->store('pengajuan/ktp', 'public'),
                'kk_path' => $request->file('kk')->store('pengajuan/kk', 'public'),
                'surat_path' => $request->file('surat')->store('pengajuan/surat', 'public'),
            ]);
        });

        Notifikasi::kePengelola(
            'Pengajuan penerima baru',
            $data['name'].' mengajukan diri sebagai penerima zakat.',
        );

        return response()->json([
            'pesan' => 'Pengajuan terkirim. Masuk dengan email dan kata sandi Anda untuk melihat statusnya.',
        ], 201);
    }

    public function status(Request $request): JsonResponse
    {
        $p = PengajuanMustahik::where('user_id', $request->user()->id)
            ->latest()
            ->first();

        if (! $p) {
            return response()->json(['pesan' => 'Tidak ada pengajuan.'], 404);
        }

        return response()->json([
            'data' => [
                'status' => $p->status,
                'kategori_asnaf' => $p->kategori_asnaf,
                'kode_mst' => $p->kode_mst,
                'catatan' => $p->catatan,
                'dibuat_pada' => $p->created_at?->toIso8601String(),
                'diputuskan_pada' => $p->diputuskan_pada?->toIso8601String(),
            ],
        ]);
    }
}