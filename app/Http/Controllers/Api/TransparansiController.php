<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LaporanSah;
use App\Models\PengajuanMustahik;
use App\Models\Penyaluran;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

class TransparansiController extends Controller
{
    private const BULAN = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    // Data transparansi untuk semua pengguna yang login. Tanpa data pribadi.
    public function ringkas(): JsonResponse
    {
        $disetujui = Transaksi::where('status', 'disetujui')
            ->get(['nominal', 'diverifikasi_pada', 'updated_at']);

        $terimaPerBulan = $disetujui
            ->groupBy(fn (Transaksi $t) => ($t->diverifikasi_pada ?? $t->updated_at)->format('Y-m'))
            ->map(fn ($kelompok) => (int) $kelompok->sum('nominal'));

        $disalurkan = Penyaluran::whereIn('status', ['dalam_proses', 'selesai'])
            ->get(['nominal', 'diputuskan_pada', 'updated_at']);

        $salurPerBulan = $disalurkan
            ->groupBy(fn (Penyaluran $p) => ($p->diputuskan_pada ?? $p->updated_at)->format('Y-m'))
            ->map(fn ($kelompok) => (int) $kelompok->sum('nominal'));

        $grafik = [];
        for ($i = 5; $i >= 0; $i--) {
            $tanggal = now()->startOfMonth()->subMonths($i);
            $kunci = $tanggal->format('Y-m');
            $grafik[] = [
                'label' => self::BULAN[$tanggal->month - 1],
                'terima' => $terimaPerBulan[$kunci] ?? 0,
                'salur' => $salurPerBulan[$kunci] ?? 0,
            ];
        }

        $jumlah = PengajuanMustahik::where('status', 'layak')
            ->selectRaw('kategori_asnaf, COUNT(*) as total')
            ->groupBy('kategori_asnaf')
            ->pluck('total', 'kategori_asnaf');

        $golongan = [
            ['label' => 'Fakir', 'jumlah' => (int) ($jumlah['fakir'] ?? 0)],
            ['label' => 'Miskin', 'jumlah' => (int) ($jumlah['miskin'] ?? 0)],
            ['label' => 'Amil', 'jumlah' => (int) ($jumlah['amil'] ?? 0)],
            [
                'label' => 'Lainnya',
                'jumlah' => (int) $jumlah->except(['fakir', 'miskin', 'amil'])->sum(),
            ],
        ];

        $totalTerima = (int) $disetujui->sum('nominal');
        $totalSalur = (int) $disalurkan->sum('nominal');

        return response()->json([
            'total_terima' => $totalTerima,
            'total_salur' => $totalSalur,
            'saldo' => $totalTerima - $totalSalur,
            'grafik' => $grafik,
            'golongan' => $golongan,
            'jumlah_mustahik' => array_sum(array_column($golongan, 'jumlah')),
            'catatan' => 'Data pribadi mustahik tidak ditampilkan.',
        ]);
    }

    // Tautan unduh PDF untuk satu laporan yang sudah sah (boleh semua pengguna login).
    public function tautanLaporan(int $id): JsonResponse
    {
        $laporan = LaporanSah::findOrFail($id);

        $url = URL::temporarySignedRoute('laporan.ekspor', now()->addMinutes(5), [
            'dari' => $laporan->dari->toDateString(),
            'sampai' => $laporan->sampai->toDateString(),
            'format' => 'pdf',
        ]);

        return response()->json(['url' => $url]);
    }
}