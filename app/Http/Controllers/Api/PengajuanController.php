<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\PengajuanMustahik;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PengajuanController extends Controller
{
    // Admin dan petugas verifikasi boleh melihat pengajuan dan dokumennya.
    private function bolehLihat(Request $request): ?JsonResponse
    {
        if (! in_array($request->user()->peran, ['admin', 'petugas_verifikasi'], true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        return null;
    }

    // Hanya admin yang boleh menetapkan layak atau tolak.
    private function bolehPutuskan(Request $request): ?JsonResponse
    {
        if ($request->user()->peran !== 'admin') {
            return response()->json([
                'pesan' => 'Hanya Admin yang dapat menetapkan kelayakan.',
            ], 403);
        }

        return null;
    }

    public function index(Request $request): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $daftar = PengajuanMustahik::where('status', 'menunggu_verifikasi')
            ->oldest()
            ->get()
            ->map(fn (PengajuanMustahik $p) => $this->bentuk($p));

        return response()->json(['data' => $daftar]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $p = PengajuanMustahik::findOrFail($id);

        return response()->json(['data' => $this->bentuk($p)]);
    }

    public function dokumen(Request $request, int $id, string $jenis)
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $p = PengajuanMustahik::findOrFail($id);

        $path = match ($jenis) {
            'ktp' => $p->ktp_path,
            'kk' => $p->kk_path,
            'surat' => $p->surat_path,
            default => null,
        };

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return response()->json(['pesan' => 'Dokumen tidak ditemukan.'], 404);
        }

        return Storage::disk('public')->response($path);
    }

    // Petugas Verifikasi menandai dokumen sudah diperiksa.
    public function cek(Request $request, int $id): JsonResponse
    {
        if ($request->user()->peran !== 'petugas_verifikasi') {
            return response()->json([
                'pesan' => 'Hanya Petugas Verifikasi yang dapat menandai pemeriksaan dokumen.',
            ], 403);
        }

        $p = PengajuanMustahik::findOrFail($id);

        if ($p->status !== 'menunggu_verifikasi') {
            return response()->json([
                'pesan' => 'Pengajuan ini tidak sedang menunggu verifikasi (status: '.$p->status.').',
            ], 422);
        }

        if ($p->dicek_pada !== null) {
            return response()->json(['pesan' => 'Dokumen ini sudah ditandai diperiksa.'], 422);
        }

        $p->update([
            'dicek_oleh' => $request->user()->id,
            'dicek_pada' => now(),
        ]);

        $nama = User::find($p->user_id)?->name ?? 'calon penerima';

        Notifikasi::kePeran(
            ['admin'],
            'Dokumen mustahik sudah diperiksa',
            'Dokumen '.$nama.' sudah diperiksa Petugas Verifikasi dan menunggu keputusan Anda.',
        );

        return response()->json([
            'pesan' => 'Dokumen ditandai sudah diperiksa.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    public function layak(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->bolehPutuskan($request)) {
            return $tolak;
        }

        $p = PengajuanMustahik::findOrFail($id);

        if ($p->status !== 'menunggu_verifikasi') {
            return response()->json([
                'pesan' => 'Pengajuan ini tidak sedang menunggu verifikasi (status: '.$p->status.').',
            ], 422);
        }

        $kode = '';

        DB::transaction(function () use ($p, $request, &$kode) {
            $awalan = 'MST-'.now()->format('ym').'-';
            $urutan = PengajuanMustahik::where('kode_mst', 'like', $awalan.'%')->count() + 1;
            $kode = $awalan.str_pad((string) $urutan, 4, '0', STR_PAD_LEFT);

            $p->update([
                'status' => 'layak',
                'kode_mst' => $kode,
                'catatan' => null,
                'diputuskan_oleh' => $request->user()->id,
                'diputuskan_pada' => now(),
            ]);

            User::where('id', $p->user_id)->update(['kode_id' => $kode]);
        });

        Notifikasi::keUser(
            $p->user_id,
            'Pengajuan dinyatakan layak',
            'Selamat, Anda terdaftar sebagai penerima zakat. Kode MST Anda: '.$kode.'.',
            'info',
        );

        return response()->json([
            'pesan' => 'Pengajuan dinyatakan layak. Kode MST: '.$kode.'.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    public function tolak(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->bolehPutuskan($request)) {
            return $tolak;
        }

        $data = $request->validate([
            'catatan' => ['required', 'string', 'max:500'],
        ]);

        $p = PengajuanMustahik::findOrFail($id);

        if ($p->status !== 'menunggu_verifikasi') {
            return response()->json([
                'pesan' => 'Pengajuan ini tidak sedang menunggu verifikasi (status: '.$p->status.').',
            ], 422);
        }

        $p->update([
            'status' => 'ditolak',
            'catatan' => $data['catatan'],
            'diputuskan_oleh' => $request->user()->id,
            'diputuskan_pada' => now(),
        ]);

        Notifikasi::keUser(
            $p->user_id,
            'Pengajuan ditolak',
            'Pengajuan Anda belum dapat disetujui. Catatan: '.$data['catatan'],
            'tindak',
        );

        return response()->json([
            'pesan' => 'Pengajuan ditolak dengan catatan.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    private function bentuk(PengajuanMustahik $p): array
    {
        $u = User::find($p->user_id);

        return [
            'id' => $p->id,
            'nama' => $u?->name,
            'nik' => $u?->nik,
            'no_kk' => $p->no_kk,
            'no_whatsapp' => $u?->no_whatsapp,
            'email' => $u?->email,
            'alamat' => $p->alamat,
            'kategori_asnaf' => $p->kategori_asnaf,
            'kondisi_ekonomi' => $p->kondisi_ekonomi,
            'status' => $p->status,
            'kode_mst' => $p->kode_mst,
            'catatan' => $p->catatan,
            'dibuat_pada' => $p->created_at?->toIso8601String(),
            'dicek_pada' => $p->dicek_pada?->toIso8601String(),
            'dicek_oleh' => $p->dicek_oleh ? User::find($p->dicek_oleh)?->name : null,
        ];
    }
}