<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransaksiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->tandaiKedaluwarsa($request->user()->id);

        $daftar = Transaksi::where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(fn (Transaksi $t) => $this->bentuk($t));

        return response()->json(['data' => $daftar]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->tandaiKedaluwarsa($request->user()->id);

        $transaksi = Transaksi::where('user_id', $request->user()->id)->findOrFail($id);

        return response()->json([
            'data' => $this->bentuk($transaksi),
            'rekening' => [
                'bank' => Pengaturan::ambil('bank', 'Bank Contoh'),
                'no_rekening' => Pengaturan::ambil('no_rekening', '1234567890'),
                'atas_nama' => Pengaturan::ambil('atas_nama', 'Lembaga Zakat ZakatGo (contoh)'),
                'ada_qris' => Pengaturan::ambil('qris_path') !== null,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'jenis_zakat' => ['required', Rule::in(['fitrah', 'maal', 'profesi', 'infak'])],
            'nominal' => ['required', 'integer', 'min:1000'],
            'metode' => ['required', Rule::in(['transfer', 'qris', 'tunai'])],
        ]);

        $awalan = 'TRX-'.now()->format('ym').'-';
        $urutan = Transaksi::where('kode_trx', 'like', $awalan.'%')->count() + 1;

        $transaksi = Transaksi::create([
            'kode_trx' => $awalan.str_pad((string) $urutan, 4, '0', STR_PAD_LEFT),
            'user_id' => $request->user()->id,
            'jenis_zakat' => $data['jenis_zakat'],
            'nominal' => $data['nominal'],
            'metode' => $data['metode'],
            'status' => 'menunggu_pembayaran',
            'batas_unggah' => now()->addHours(24),
        ]);

        return response()->json([
            'pesan' => 'Transaksi dibuat. Silakan lakukan pembayaran dan unggah bukti.',
            'data' => $this->bentuk($transaksi),
        ], 201);
    }

    public function unggahBukti(Request $request, int $id): JsonResponse
    {
        $this->tandaiKedaluwarsa($request->user()->id);

        $transaksi = Transaksi::where('user_id', $request->user()->id)->findOrFail($id);

        if ($transaksi->status !== 'menunggu_pembayaran') {
            return response()->json([
                'pesan' => 'Transaksi ini tidak dapat menerima bukti lagi (status: '.$transaksi->status.').',
            ], 422);
        }

        $request->validate([
            'bukti' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $path = $request->file('bukti')->store('bukti', 'public');

        $transaksi->update([
            'bukti_path' => $path,
            'status' => 'menunggu_verifikasi',
        ]);

        return response()->json([
            'pesan' => 'Bukti terkirim. Menunggu verifikasi admin.',
            'data' => $this->bentuk($transaksi->refresh()),
        ]);
    }

    // Transaksi yang melewati batas unggah 24 jam otomatis menjadi kedaluwarsa.
    private function tandaiKedaluwarsa(int $userId): void
    {
        Transaksi::where('user_id', $userId)
            ->where('status', 'menunggu_pembayaran')
            ->where('batas_unggah', '<', now())
            ->update(['status' => 'kedaluwarsa']);
    }

    private function bentuk(Transaksi $t): array
    {
        return [
            'id' => $t->id,
            'kode_trx' => $t->kode_trx,
            'jenis_zakat' => $t->jenis_zakat,
            'nominal' => $t->nominal,
            'metode' => $t->metode,
            'status' => $t->status,
            'bukti_terunggah' => $t->bukti_path !== null,
            'batas_unggah' => $t->batas_unggah?->toIso8601String(),
            'catatan_penolakan' => $t->catatan_penolakan,
            'dibuat_pada' => $t->created_at?->toIso8601String(),
        ];
    }
}