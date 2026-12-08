<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LaporanSah;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class EksporController extends Controller
{
    // Membuat tautan unduhan bertanda tangan yang berlaku 5 menit.
    public function tautan(Request $request): JsonResponse
    {
        if (! in_array($request->user()->peran, ['admin', 'petugas_verifikasi', 'petugas_penyaluran', 'pimpinan'], true)) {
            return response()->json(['pesan' => 'Anda tidak memiliki akses.'], 403);
        }

        $data = $request->validate([
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'format' => ['required', 'in:pdf,xlsx'],
        ]);

        $url = URL::temporarySignedRoute('laporan.ekspor', now()->addMinutes(5), [
            'dari' => $data['dari'],
            'sampai' => $data['sampai'],
            'format' => $data['format'],
        ]);

        return response()->json(['url' => $url]);
    }

    // Dipanggil lewat tautan bertanda tangan (tanpa login, tapi tidak bisa dipalsukan).
    public function unduh(Request $request)
    {
        $data = $request->validate([
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'format' => ['required', 'in:pdf,xlsx'],
        ]);

        $dari = Carbon::parse($data['dari'])->startOfDay();
        $sampai = Carbon::parse($data['sampai'])->endOfDay();

        $rekap = app(LaporanController::class)->hitung($dari, $sampai);

        $sah = LaporanSah::where('dari', $dari->toDateString())
            ->where('sampai', $sampai->toDateString())
            ->exists();

        $nama = 'laporan-zakatgo-'.$dari->format('Ymd').'-'.$sampai->format('Ymd');

        return $data['format'] === 'pdf'
            ? $this->pdf($rekap, $dari, $sampai, $sah, $nama)
            : $this->excel($rekap, $dari, $sampai, $sah, $nama);
    }

    private function rupiah(int $n): string
    {
        return 'Rp '.number_format($n, 0, ',', '.');
    }

    private function pdf(array $rekap, Carbon $dari, Carbon $sampai, bool $sah, string $nama)
    {
        $baris = '';
        foreach ($rekap['baris'] as $b) {
            $baris .= '<tr><td>'.e($b['jenis']).'</td>'
                .'<td class="kanan">'.$this->rupiah($b['terima']).'</td>'
                .'<td class="kanan">'.$this->rupiah((int) ($b['salur'] ?? 0)).'</td></tr>';
        }

        $html = '<html><head><meta charset="utf-8"><style>
            body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
            h1 { font-size: 18px; margin: 0 0 4px; }
            .sub { color: #666; margin-bottom: 14px; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #bbb; padding: 6px 8px; }
            th { background: #1E7A53; color: #fff; text-align: left; }
            .kanan { text-align: right; }
            .tebal td { font-weight: bold; background: #f1f5f2; }
            .kaki { margin-top: 18px; color: #888; font-size: 10px; }
        </style></head><body>'
            .'<h1>Laporan Zakat - ZakatGo</h1>'
            .'<div class="sub">Periode '.$dari->format('d/m/Y').' - '.$sampai->format('d/m/Y')
            .' &nbsp;|&nbsp; Status: '.($sah ? 'Sah' : 'Draf').'</div>'
            .'<table><tr><th>Jenis</th><th class="kanan">Terima</th><th class="kanan">Salur</th></tr>'
            .$baris
            .'<tr class="tebal"><td>Total</td><td class="kanan">'.$this->rupiah($rekap['total_terima'])
            .'</td><td class="kanan">'.$this->rupiah($rekap['total_salur']).'</td></tr>'
            .'<tr class="tebal"><td>Saldo periode</td><td></td><td class="kanan">'
            .$this->rupiah($rekap['saldo_periode']).'</td></tr></table>'
            .'<div class="kaki">Dicetak '.now()->format('d/m/Y H:i').' melalui aplikasi ZakatGo.</div>'
            .'</body></html>';

        $pdf = new Dompdf();
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nama.'.pdf"',
        ]);
    }

    private function excel(array $rekap, Carbon $dari, Carbon $sampai, bool $sah, string $nama)
    {
        $path = tempnam(sys_get_temp_dir(), 'lap');

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Laporan');

        $writer->addRow(Row::fromValues(['Laporan Zakat - ZakatGo']));
        $writer->addRow(Row::fromValues([
            'Periode',
            $dari->format('d/m/Y').' - '.$sampai->format('d/m/Y'),
        ]));
        $writer->addRow(Row::fromValues(['Status', $sah ? 'Sah' : 'Draf']));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValues(['Jenis', 'Terima (Rp)', 'Salur (Rp)']));

        foreach ($rekap['baris'] as $b) {
            $writer->addRow(Row::fromValues([$b['jenis'], (int) $b['terima'], (int) ($b['salur'] ?? 0)]));
        }

        $writer->addRow(Row::fromValues([
            'Total',
            (int) $rekap['total_terima'],
            (int) $rekap['total_salur'],
        ]));
        $writer->addRow(Row::fromValues(['Saldo periode', '', (int) $rekap['saldo_periode']]));
        $writer->close();

        return response()->download($path, $nama.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}