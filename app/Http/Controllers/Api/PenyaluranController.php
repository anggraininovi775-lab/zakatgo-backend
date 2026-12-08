<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\PengajuanMustahik;
use App\Models\Penyaluran;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PenyaluranController extends Controller
{
    private const BANTUAN = ['tunai', 'sembako', 'pendidikan', 'kesehatan', 'modal_usaha'];
    private const SUMBER = ['fitrah', 'maal', 'profesi', 'infak'];
    private const SEMUA_PENGELOLA = ['admin', 'petugas_verifikasi', 'petugas_penyaluran', 'pimpinan'];

    private function hanya(Request $request, array $peran): ?JsonResponse
    {
        if (! in_array($request->user()->peran, $peran, true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        return null;
    }

    private function totalTerima(): int
    {
        return (int) Transaksi::where('status', 'disetujui')->sum('nominal');
    }

    private function terimaJenis(string $jenis): int
    {
        return (int) Transaksi::where('status', 'disetujui')
            ->where('jenis_zakat', $jenis)
            ->sum('nominal');
    }

    // Saldo total yang masih bisa direncanakan (rencana yang menunggu ikut dihitung).
    private function saldoTersedia(): int
    {
        $terpakai = (int) Penyaluran::whereIn('status', ['menunggu_pimpinan', 'dalam_proses', 'selesai'])
            ->sum('nominal');

        return $this->totalTerima() - $terpakai;
    }

    // Saldo satu sumber dana (jenis zakat) yang masih bisa direncanakan.
    private function saldoJenis(string $jenis): int
    {
        $terpakai = (int) Penyaluran::where('sumber_dana', $jenis)
            ->whereIn('status', ['menunggu_pimpinan', 'dalam_proses', 'selesai'])
            ->sum('nominal');

        return $this->terimaJenis($jenis) - $terpakai;
    }

    public function index(Request $request): JsonResponse
    {
        if ($tolak = $this->hanya($request, self::SEMUA_PENGELOLA)) {
            return $tolak;
        }

        $perJenis = [];
        foreach (self::SUMBER as $jenis) {
            $perJenis[$jenis] = $this->saldoJenis($jenis);
        }

        return response()->json([
            'total_terima' => $this->totalTerima(),
            'saldo_tersedia' => $this->saldoTersedia(),
            'saldo_per_jenis' => $perJenis,
            'data' => Penyaluran::latest()->get()->map(fn (Penyaluran $p) => $this->bentuk($p)),
        ]);
    }

    public function mustahik(Request $request): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['admin'])) {
            return $tolak;
        }

        $daftar = PengajuanMustahik::where('status', 'layak')
            ->get()
            ->map(fn (PengajuanMustahik $p) => [
                'id' => $p->id,
                'kode_mst' => $p->kode_mst,
                'nama' => User::find($p->user_id)?->name,
                'kategori_asnaf' => $p->kategori_asnaf,
            ]);

        return response()->json(['data' => $daftar]);
    }

    // Hanya Admin yang menyusun rencana penyaluran.
    public function store(Request $request): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['admin'])) {
            return $tolak;
        }

        $data = $request->validate([
            'pengajuan_id' => ['required', 'integer', 'exists:pengajuan_mustahik,id'],
            'nominal' => ['required', 'integer', 'min:1000'],
            'jenis_bantuan' => ['required', Rule::in(self::BANTUAN)],
            'sumber_dana' => ['required', Rule::in(self::SUMBER)],
        ]);

        $pengajuan = PengajuanMustahik::findOrFail($data['pengajuan_id']);

        if ($pengajuan->status !== 'layak') {
            return response()->json(['pesan' => 'Mustahik belum dinyatakan layak.'], 422);
        }

        $tersedia = $this->saldoJenis($data['sumber_dana']);

        if ($data['nominal'] > $tersedia) {
            return response()->json([
                'pesan' => 'Nominal melebihi saldo '.ucfirst($data['sumber_dana'])
                    .' (tersedia Rp '.number_format(max($tersedia, 0), 0, ',', '.').').',
            ], 422);
        }

        $p = Penyaluran::create([
            'pengajuan_id' => $pengajuan->id,
            'nominal' => $data['nominal'],
            'jenis_bantuan' => $data['jenis_bantuan'],
            'sumber_dana' => $data['sumber_dana'],
            'status' => 'menunggu_pimpinan',
            'dibuat_oleh' => $request->user()->id,
        ]);

        Notifikasi::kePeran(
            ['pimpinan'],
            'Rencana penyaluran menunggu persetujuan',
            'Ada rencana penyaluran baru yang menunggu persetujuan Anda.',
        );

        return response()->json([
            'pesan' => 'Rencana penyaluran diajukan ke pimpinan.',
            'data' => $this->bentuk($p),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->hanya($request, self::SEMUA_PENGELOLA)) {
            return $tolak;
        }

        return response()->json(['data' => $this->bentuk(Penyaluran::findOrFail($id))]);
    }

    public function setujui(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['pimpinan'])) {
            return $tolak;
        }

        $p = Penyaluran::findOrFail($id);

        if ($p->status !== 'menunggu_pimpinan') {
            return response()->json([
                'pesan' => 'Rencana ini tidak sedang menunggu persetujuan (status: '.$p->status.').',
            ], 422);
        }

        // Kode DST hanya terbit kalau saldo sumber dana benar-benar cukup.
        $sudahKeluar = (int) Penyaluran::where('sumber_dana', $p->sumber_dana)
            ->whereIn('status', ['dalam_proses', 'selesai'])
            ->sum('nominal');

        if ($this->terimaJenis($p->sumber_dana) - $sudahKeluar < $p->nominal) {
            return response()->json([
                'pesan' => 'Saldo '.ucfirst($p->sumber_dana).' tidak mencukupi.',
            ], 422);
        }

        $awalan = 'DST-'.now()->format('ym').'-';
        $urutan = Penyaluran::where('kode_dst', 'like', $awalan.'%')->count() + 1;
        $kode = $awalan.str_pad((string) $urutan, 4, '0', STR_PAD_LEFT);

        $p->update([
            'status' => 'dalam_proses',
            'kode_dst' => $kode,
            'diputuskan_oleh' => $request->user()->id,
            'diputuskan_pada' => now(),
            'catatan' => null,
        ]);

        $pengajuan = PengajuanMustahik::find($p->pengajuan_id);

        if ($pengajuan) {
            Notifikasi::keUser(
                $pengajuan->user_id,
                'Bantuan disetujui',
                'Bantuan untuk Anda telah disetujui pimpinan (kode '.$kode.') dan sedang diproses.',
            );
        }

        Notifikasi::kePeran(
            ['admin', 'petugas_penyaluran'],
            'Penyaluran disetujui pimpinan',
            $kode.' disetujui. Serahkan bantuan dan unggah dokumentasi serah terima.',
        );

        return response()->json([
            'pesan' => 'Rencana disetujui. Kode DST: '.$kode.'.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    public function tolak(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['pimpinan'])) {
            return $tolak;
        }

        $data = $request->validate([
            'catatan' => ['required', 'string', 'max:500'],
        ]);

        $p = Penyaluran::findOrFail($id);

        if ($p->status !== 'menunggu_pimpinan') {
            return response()->json([
                'pesan' => 'Rencana ini tidak sedang menunggu persetujuan (status: '.$p->status.').',
            ], 422);
        }

        $p->update([
            'status' => 'ditolak',
            'catatan' => $data['catatan'],
            'diputuskan_oleh' => $request->user()->id,
            'diputuskan_pada' => now(),
        ]);

        Notifikasi::kePeran(
            ['admin'],
            'Rencana penyaluran ditolak',
            'Rencana penyaluran ditolak pimpinan. Catatan: '.$data['catatan'],
        );

        return response()->json([
            'pesan' => 'Rencana ditolak dengan catatan.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    // Petugas Penyaluran mengunggah dokumentasi serah terima.
    public function unggahDokumentasi(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['petugas_penyaluran'])) {
            return $tolak;
        }

        $request->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $p = Penyaluran::findOrFail($id);

        if ($p->status !== 'dalam_proses') {
            return response()->json([
                'pesan' => 'Dokumentasi hanya dapat diunggah saat penyaluran dalam proses.',
            ], 422);
        }

        $daftar = $p->dokumentasi ?? [];
        $daftar[] = $request->file('foto')->store('penyaluran', 'public');
        $p->update(['dokumentasi' => $daftar]);

        Notifikasi::kePeran(
            ['admin'],
            'Dokumentasi penyaluran menunggu diperiksa',
            ($p->kode_dst ?? 'Penyaluran').' memiliki dokumentasi baru. Periksa lalu selesaikan penyaluran.',
        );

        return response()->json([
            'pesan' => 'Dokumentasi diunggah.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    public function dokumentasi(Request $request, int $id, int $indeks)
    {
        if ($tolak = $this->hanya($request, self::SEMUA_PENGELOLA)) {
            return $tolak;
        }

        $p = Penyaluran::findOrFail($id);
        $path = ($p->dokumentasi ?? [])[$indeks] ?? null;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return response()->json(['pesan' => 'Dokumentasi tidak ditemukan.'], 404);
        }

        return Storage::disk('public')->response($path);
    }

    // Admin memeriksa dokumentasi lalu menyelesaikan penyaluran.
    public function selesaikan(Request $request, int $id): JsonResponse
    {
        if ($tolak = $this->hanya($request, ['admin'])) {
            return $tolak;
        }

        $p = Penyaluran::findOrFail($id);

        if ($p->status !== 'dalam_proses') {
            return response()->json([
                'pesan' => 'Penyaluran ini tidak sedang diproses (status: '.$p->status.').',
            ], 422);
        }

        if (count($p->dokumentasi ?? []) === 0) {
            return response()->json([
                'pesan' => 'Petugas Penyaluran belum mengunggah dokumentasi serah terima.',
            ], 422);
        }

        $p->update(['status' => 'selesai', 'selesai_pada' => now()]);

        $pengajuan = PengajuanMustahik::find($p->pengajuan_id);

        if ($pengajuan) {
            Notifikasi::keUser(
                $pengajuan->user_id,
                'Bantuan telah disalurkan',
                'Bantuan sebesar Rp '.number_format($p->nominal, 0, ',', '.').' telah disalurkan kepada Anda.',
            );
        }

        return response()->json([
            'pesan' => 'Penyaluran selesai.',
            'data' => $this->bentuk($p->refresh()),
        ]);
    }

    private function bentuk(Penyaluran $p): array
    {
        $pengajuan = PengajuanMustahik::find($p->pengajuan_id);
        $user = $pengajuan ? User::find($pengajuan->user_id) : null;

        return [
            'id' => $p->id,
            'pengajuan_id' => $p->pengajuan_id,
            'kode_mst' => $pengajuan?->kode_mst,
            'mustahik' => $user?->name,
            'kategori_asnaf' => $pengajuan?->kategori_asnaf,
            'nominal' => $p->nominal,
            'jenis_bantuan' => $p->jenis_bantuan,
            'sumber_dana' => $p->sumber_dana,
            'status' => $p->status,
            'kode_dst' => $p->kode_dst,
            'catatan' => $p->catatan,
            'jumlah_dokumentasi' => count($p->dokumentasi ?? []),
            'dibuat_pada' => $p->created_at?->toIso8601String(),
            'diputuskan_pada' => $p->diputuskan_pada?->toIso8601String(),
            'selesai_pada' => $p->selesai_pada?->toIso8601String(),
        ];
    }
}