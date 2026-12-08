<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengaturanController extends Controller
{
    private function hanyaAdmin(Request $request): ?JsonResponse
    {
        if ($request->user()->peran !== 'admin') {
            return response()->json(['pesan' => 'Hanya Admin yang dapat mengubah pengaturan.'], 403);
        }

        return null;
    }

    public function pembayaran(): JsonResponse
    {
        return response()->json($this->bentuk());
    }

    public function simpanPembayaran(Request $request): JsonResponse
    {
        if ($tolak = $this->hanyaAdmin($request)) {
            return $tolak;
        }

        $data = $request->validate([
            'bank' => ['required', 'string', 'max:100'],
            'no_rekening' => ['required', 'string', 'max:50'],
            'atas_nama' => ['required', 'string', 'max:150'],
        ]);

        Pengaturan::simpan('bank', $data['bank']);
        Pengaturan::simpan('no_rekening', $data['no_rekening']);
        Pengaturan::simpan('atas_nama', $data['atas_nama']);

        return response()->json(array_merge(
            ['pesan' => 'Data rekening disimpan.'],
            $this->bentuk(),
        ));
    }

    public function unggahQris(Request $request): JsonResponse
    {
        if ($tolak = $this->hanyaAdmin($request)) {
            return $tolak;
        }

        $request->validate([
            'qris' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $lama = Pengaturan::ambil('qris_path');

        if ($lama) {
            Storage::disk('public')->delete($lama);
        }

        $path = $request->file('qris')->store('pengaturan', 'public');
        Pengaturan::simpan('qris_path', $path);

        return response()->json(array_merge(
            ['pesan' => 'Kode QRIS disimpan.'],
            $this->bentuk(),
        ));
    }

    public function qris()
    {
        $path = Pengaturan::ambil('qris_path');

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return response()->json(['pesan' => 'Kode QRIS belum tersedia.'], 404);
        }

        return Storage::disk('public')->response($path);
    }

    private function bentuk(): array
    {
        return [
            'bank' => Pengaturan::ambil('bank', 'Bank Contoh'),
            'no_rekening' => Pengaturan::ambil('no_rekening', '1234567890'),
            'atas_nama' => Pengaturan::ambil('atas_nama', 'Lembaga Zakat ZakatGo (contoh)'),
            'ada_qris' => Pengaturan::ambil('qris_path') !== null,
        ];
    }
}