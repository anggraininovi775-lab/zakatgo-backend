<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\LupaSandiController;
use App\Http\Controllers\Api\MustahikController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PengajuanController;
use App\Http\Controllers\Api\PengaturanController;
use App\Http\Controllers\Api\PenyaluranController;
use App\Http\Controllers\Api\ProfilController;
use App\Http\Controllers\Api\SesiController;
use App\Http\Controllers\Api\TransaksiController;
use App\Http\Controllers\Api\VerifikasiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/kirim-ulang-otp', [AuthController::class, 'kirimUlangOtp']);
Route::post('/verifikasi-otp', [AuthController::class, 'verifikasiOtp']);
Route::post('/login', [SesiController::class, 'login']);
Route::post('/lupa-sandi', [LupaSandiController::class, 'minta']);
Route::post('/atur-ulang-sandi', [LupaSandiController::class, 'aturUlang']);
Route::post('/mustahik/ajukan', [MustahikController::class, 'ajukan']);
Route::post('/perangkat', [\App\Http\Controllers\Api\PerangkatController::class, 'simpan'])->middleware('auth:sanctum');
Route::get('/pimpinan/aktivitas', [\App\Http\Controllers\Api\PimpinanController::class, 'aktivitas'])->middleware('auth:sanctum');
Route::post('/profil/nomor-whatsapp/kode', [\App\Http\Controllers\Api\NomorController::class, 'minta'])->middleware('auth:sanctum');
Route::post('/profil/nomor-whatsapp/verifikasi', [\App\Http\Controllers\Api\NomorController::class, 'verifikasi'])->middleware('auth:sanctum');
Route::post('/laporan/ajukan', [\App\Http\Controllers\Api\LaporanController::class, 'ajukan'])->middleware('auth:sanctum');
Route::get('/laporan/detail', [\App\Http\Controllers\Api\LaporanController::class, 'detail'])->middleware('auth:sanctum');
Route::get('/laporan/pengajuan', [\App\Http\Controllers\Api\LaporanController::class, 'daftarPengajuan'])->middleware('auth:sanctum');
Route::get('/transparansi', [\App\Http\Controllers\Api\TransparansiController::class, 'ringkas'])->middleware('auth:sanctum');
Route::get('/transparansi/laporan/{id}/tautan', [\App\Http\Controllers\Api\TransparansiController::class, 'tautanLaporan'])->middleware('auth:sanctum');
Route::get('/laporan/tautan-ekspor', [\App\Http\Controllers\Api\EksporController::class, 'tautan'])->middleware('auth:sanctum');
Route::get('/laporan/ekspor', [\App\Http\Controllers\Api\EksporController::class, 'unduh'])->name('laporan.ekspor')->middleware('signed');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [SesiController::class, 'logout']);
    Route::get('/beranda', [BerandaController::class, 'show']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::get('/mustahik/status', [MustahikController::class, 'status']);

    Route::get('/profil', [ProfilController::class, 'show']);
    Route::put('/profil', [ProfilController::class, 'perbarui']);
    Route::post('/profil/kata-sandi', [ProfilController::class, 'ubahKataSandi']);
    Route::get('/profil/foto', [ProfilController::class, 'foto']);
    Route::post('/profil/foto', [ProfilController::class, 'unggahFoto']);
    Route::put('/profil/notifikasi', [ProfilController::class, 'simpanNotifikasi']);

    Route::get('/pengaturan/pembayaran', [PengaturanController::class, 'pembayaran']);
    Route::put('/pengaturan/pembayaran', [PengaturanController::class, 'simpanPembayaran']);
    Route::get('/pengaturan/qris', [PengaturanController::class, 'qris']);
    Route::post('/pengaturan/qris', [PengaturanController::class, 'unggahQris']);

    Route::get('/transaksi', [TransaksiController::class, 'index']);
    Route::post('/transaksi', [TransaksiController::class, 'store']);
    Route::get('/transaksi/{id}', [TransaksiController::class, 'show']);
    Route::post('/transaksi/{id}/bukti', [TransaksiController::class, 'unggahBukti']);

    Route::get('/notifikasi', [NotifikasiController::class, 'index']);

    Route::get('/admin/ringkasan', [AdminController::class, 'ringkasan']);

    Route::get('/laporan', [LaporanController::class, 'rekap']);
    Route::get('/laporan/sah', [LaporanController::class, 'daftarSah']);
    Route::post('/laporan/sahkan', [LaporanController::class, 'sahkan']);
    Route::get('/pimpinan/mustahik', [LaporanController::class, 'mustahikLayak']);

    Route::get('/verifikasi', [VerifikasiController::class, 'index']);
    Route::get('/verifikasi/{id}', [VerifikasiController::class, 'show']);
    Route::get('/verifikasi/{id}/bukti', [VerifikasiController::class, 'bukti']);
    Route::post('/verifikasi/{id}/setujui', [VerifikasiController::class, 'setujui']);
    Route::post('/verifikasi/{id}/tolak', [VerifikasiController::class, 'tolak']);

    Route::get('/pengajuan', [PengajuanController::class, 'index']);
    Route::get('/pengajuan/{id}', [PengajuanController::class, 'show']);
    Route::get('/pengajuan/{id}/dokumen/{jenis}', [PengajuanController::class, 'dokumen']);
    Route::post('/pengajuan/{id}/layak', [PengajuanController::class, 'layak']);
    Route::post('/pengajuan/{id}/tolak', [PengajuanController::class, 'tolak']);
    Route::post('/pengajuan/{id}/cek', [PengajuanController::class, 'cek']);

    Route::get('/penyaluran', [PenyaluranController::class, 'index']);
    Route::get('/penyaluran/mustahik', [PenyaluranController::class, 'mustahik']);
    Route::post('/penyaluran', [PenyaluranController::class, 'store']);
    Route::get('/penyaluran/{id}', [PenyaluranController::class, 'show']);
    Route::post('/penyaluran/{id}/setujui', [PenyaluranController::class, 'setujui']);
    Route::post('/penyaluran/{id}/tolak', [PenyaluranController::class, 'tolak']);
    Route::post('/penyaluran/{id}/dokumentasi', [PenyaluranController::class, 'unggahDokumentasi']);
    Route::get('/penyaluran/{id}/dokumentasi/{indeks}', [PenyaluranController::class, 'dokumentasi']);
    Route::post('/penyaluran/{id}/selesai', [PenyaluranController::class, 'selesaikan']);
});
