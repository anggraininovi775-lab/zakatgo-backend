<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LaporanPengajuan;
use App\Models\LaporanSah;
use App\Models\Notifikasi;
use App\Models\PengajuanMustahik;
use App\Models\Penyaluran;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    private const JENIS = [
        'fitrah' => 'Fitrah',
        'maal' => 'Maal',
        'profesi' => 'Profesi',
        'infak' => 'Infak',
    ];

    private function bolehLihat(Request $request): ?JsonResponse
    {
        if (! in_array($request->user()->peran, ['admin', 'petugas_verifikasi', 'petugas_penyaluran', 'pimpinan'], true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        return null;
    }

    public function hitung(Carbon $dari, Carbon $sampai): array
    {
        $transaksi = Transaksi::where('status', 'disetujui')
            ->whereRaw('COALESCE(diverifikasi_pada, updated_at) BETWEEN ? AND ?', [$dari, $sampai])
            ->get(['jenis_zakat', 'nominal']);

        $baris = [];
        foreach (self::JENIS as $kunci => $nama) {
            $baris[] = [
                'jenis' => $nama,
                'terima' => (int) $transaksi->where('jenis_zakat', $kunci)->sum('nominal'),
                'salur' => (int) Penyaluran::whereIn('status', ['dalam_proses', 'selesai'])
                    ->where('sumber_dana', $kunci)
                    ->whereBetween('diputuskan_pada', [$dari, $sampai])
                    ->sum('nominal'),
            ];
        }

        $totalTerima = (int) $transaksi->sum('nominal');

        $totalSalur = (int) Penyaluran::whereIn('status', ['dalam_proses', 'selesai'])
            ->whereBetween('diputuskan_pada', [$dari, $sampai])
            ->sum('nominal');

        return [
            'baris' => $baris,
            'total_terima' => $totalTerima,
            'total_salur' => $totalSalur,
            'saldo_periode' => $totalTerima - $totalSalur,
        ];
    }

    // Status periode: sah, diajukan (menunggu pimpinan), atau draf.
    private function status(Carbon $dari, Carbon $sampai): string
    {
        $a = $dari->toDateString();
        $b = $sampai->toDateString();

        if (LaporanSah::where('dari', $a)->where('sampai', $b)->exists()) {
            return 'sah';
        }

        $diajukan = LaporanPengajuan::where('dari', $a)
            ->where('sampai', $b)
            ->where('status', 'menunggu')
            ->exists();

        return $diajukan ? 'diajukan' : 'draf';
    }

    public function rekap(Request $request): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $data = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);

        $dari = Carbon::parse($data['dari'] ?? now()->startOfMonth())->startOfDay();
        $sampai = Carbon::parse($data['sampai'] ?? now())->endOfDay();

        return response()->json(array_merge(
            ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()],
            $this->hitung($dari, $sampai),
            ['status' => $this->status($dari, $sampai)],
        ));
    }

    // Rincian laporan: per jenis zakat, jumlah transaksi dan muzakki, serta daftar penyaluran.
    public function detail(Request $request): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $data = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);

        $dari = Carbon::parse($data['dari'] ?? now()->startOfMonth())->startOfDay();
        $sampai = Carbon::parse($data['sampai'] ?? now())->endOfDay();

        $transaksi = Transaksi::where('status', 'disetujui')
            ->whereRaw('COALESCE(diverifikasi_pada, updated_at) BETWEEN ? AND ?', [$dari, $sampai])
            ->get(['jenis_zakat', 'nominal', 'user_id']);

        $rincian = [];
        foreach (self::JENIS as $kunci => $nama) {
            $baris = $transaksi->where('jenis_zakat', $kunci);
            $rincian[] = [
                'jenis' => $nama,
                'jumlah_transaksi' => $baris->count(),
                'terima' => (int) $baris->sum('nominal'),
            ];
        }

        $penyaluran = Penyaluran::whereIn('status', ['dalam_proses', 'selesai'])
            ->whereBetween('diputuskan_pada', [$dari, $sampai])
            ->orderBy('diputuskan_pada')
            ->get()
            ->map(function (Penyaluran $p) {
                $pengajuan = PengajuanMustahik::find($p->pengajuan_id);

                return [
                    'kode_dst' => $p->kode_dst,
                    'kode_mst' => $pengajuan?->kode_mst,
                    'kategori_asnaf' => $pengajuan?->kategori_asnaf,
                    'nominal' => $p->nominal,
                    'status' => $p->status,
                    'tanggal' => $p->diputuskan_pada?->toIso8601String(),
                ];
            })
            ->values();

        $hitung = $this->hitung($dari, $sampai);

        return response()->json([
            'dari' => $dari->toDateString(),
            'sampai' => $sampai->toDateString(),
            'status' => $this->status($dari, $sampai),
            'rincian' => $rincian,
            'jumlah_transaksi' => $transaksi->count(),
            'jumlah_muzakki' => $transaksi->pluck('user_id')->unique()->count(),
            'total_terima' => $hitung['total_terima'],
            'total_salur' => $hitung['total_salur'],
            'saldo_periode' => $hitung['saldo_periode'],
            'penyaluran' => $penyaluran,
        ]);
    }

    // Admin mengajukan laporan periode ke pimpinan.
    public function ajukan(Request $request): JsonResponse
    {
        if ($request->user()->peran !== 'admin') {
            return response()->json([
                'pesan' => 'Hanya Admin yang dapat mengajukan laporan ke pimpinan.',
            ], 403);
        }

        $data = $request->validate([
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
        ]);

        $dari = Carbon::parse($data['dari'])->startOfDay();
        $sampai = Carbon::parse($data['sampai'])->endOfDay();

        $status = $this->status($dari, $sampai);

        if ($status === 'sah') {
            return response()->json(['pesan' => 'Laporan periode ini sudah disahkan.'], 422);
        }

        if ($status === 'diajukan') {
            return response()->json(['pesan' => 'Laporan periode ini sudah diajukan ke pimpinan.'], 422);
        }

        LaporanPengajuan::create([
            'dari' => $dari->toDateString(),
            'sampai' => $sampai->toDateString(),
            'status' => 'menunggu',
            'diajukan_oleh' => $request->user()->id,
            'diajukan_pada' => now(),
        ]);

        Notifikasi::kePeran(
            ['pimpinan'],
            'Laporan menunggu pengesahan',
            'Laporan periode '.$dari->format('d/m/Y').' - '.$sampai->format('d/m/Y')
                .' diajukan Admin dan menunggu pengesahan Anda.',
        );

        return response()->json(['pesan' => 'Laporan diajukan ke pimpinan.']);
    }

    // Daftar laporan yang menunggu pengesahan.
    public function daftarPengajuan(Request $request): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $daftar = LaporanPengajuan::where('status', 'menunggu')
            ->latest('diajukan_pada')
            ->get()
            ->map(function (LaporanPengajuan $p) {
                $hasil = $this->hitung(
                    Carbon::parse($p->dari)->startOfDay(),
                    Carbon::parse($p->sampai)->endOfDay(),
                );

                return [
                    'id' => $p->id,
                    'dari' => $p->dari->toDateString(),
                    'sampai' => $p->sampai->toDateString(),
                    'total_terima' => $hasil['total_terima'],
                    'total_salur' => $hasil['total_salur'],
                    'saldo_periode' => $hasil['saldo_periode'],
                    'diajukan_oleh' => User::find($p->diajukan_oleh)?->name,
                    'diajukan_pada' => $p->diajukan_pada->toIso8601String(),
                ];
            });

        return response()->json(['data' => $daftar]);
    }

    // Pimpinan mengesahkan laporan yang sudah diajukan.
    public function sahkan(Request $request): JsonResponse
    {
        if ($request->user()->peran !== 'pimpinan') {
            return response()->json(['pesan' => 'Hanya Pimpinan yang dapat mengesahkan laporan.'], 403);
        }

        $data = $request->validate([
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
        ]);

        $dari = Carbon::parse($data['dari'])->startOfDay();
        $sampai = Carbon::parse($data['sampai'])->endOfDay();

        if ($this->status($dari, $sampai) === 'sah') {
            return response()->json(['pesan' => 'Laporan periode ini sudah disahkan.'], 422);
        }

        $pengajuan = LaporanPengajuan::where('dari', $dari->toDateString())
            ->where('sampai', $sampai->toDateString())
            ->where('status', 'menunggu')
            ->first();

        if (! $pengajuan) {
            return response()->json([
                'pesan' => 'Laporan periode ini belum diajukan oleh Admin.',
            ], 422);
        }

        $hasil = $this->hitung($dari, $sampai);

        DB::transaction(function () use ($request, $dari, $sampai, $hasil, $pengajuan) {
            LaporanSah::create([
                'dari' => $dari->toDateString(),
                'sampai' => $sampai->toDateString(),
                'total_terima' => $hasil['total_terima'],
                'total_salur' => $hasil['total_salur'],
                'saldo' => $hasil['saldo_periode'],
                'disahkan_oleh' => $request->user()->id,
                'disahkan_pada' => now(),
            ]);

            $pengajuan->update(['status' => 'disahkan']);
        });

        Notifikasi::kePengelola(
            'Laporan disahkan',
            'Laporan periode '.$dari->format('d/m/Y').' - '.$sampai->format('d/m/Y').' telah disahkan pimpinan.',
            'info',
        );

        return response()->json(['pesan' => 'Laporan berhasil disahkan.']);
    }

    // Daftar laporan sah: boleh dibaca semua pengguna yang masuk (halaman transparansi).
    public function daftarSah(Request $request): JsonResponse
    {
        $daftar = LaporanSah::latest('disahkan_pada')
            ->limit(20)
            ->get()
            ->map(fn (LaporanSah $l) => [
                'id' => $l->id,
                'dari' => $l->dari->toDateString(),
                'sampai' => $l->sampai->toDateString(),
                'total_terima' => $l->total_terima,
                'total_salur' => $l->total_salur,
                'saldo' => $l->saldo,
                'disahkan_pada' => $l->disahkan_pada->toIso8601String(),
                'disahkan_oleh' => User::find($l->disahkan_oleh)?->name,
            ]);

        return response()->json(['data' => $daftar]);
    }

    // Mustahik yang sudah dinyatakan layak, untuk dipantau pimpinan.
    public function mustahikLayak(Request $request): JsonResponse
    {
        if ($tolak = $this->bolehLihat($request)) {
            return $tolak;
        }

        $daftar = PengajuanMustahik::where('status', 'layak')
            ->latest('diputuskan_pada')
            ->get()
            ->map(fn (PengajuanMustahik $p) => [
                'id' => $p->id,
                'kode_mst' => $p->kode_mst,
                'nama' => User::find($p->user_id)?->name,
                'kategori_asnaf' => $p->kategori_asnaf,
                'diputuskan_pada' => $p->diputuskan_pada?->toIso8601String(),
            ]);

        return response()->json(['data' => $daftar]);
    }
}