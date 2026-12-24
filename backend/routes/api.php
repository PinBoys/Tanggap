
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\Admin\ComplaintCrudController;

// AUTH
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\AdminAuthController;

// USER
use App\Http\Controllers\Api\User\DashboardController;
use App\Http\Controllers\Api\User\PengaduanController;
use App\Http\Controllers\Api\User\ProfileController;
use App\Http\Controllers\Api\User\RiwayatController;
use App\Http\Controllers\Api\User\StatusController;
use App\Http\Controllers\Api\User\NotifikasiController;

// ADMIN
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminProfileController;
use App\Http\Controllers\Api\Admin\NotificationController;
use App\Http\Controllers\Api\Admin\ComplaintActionController;
use App\Http\Controllers\Api\Admin\AnalisisAIController;


// ==================================================
// PUBLIC ROUTES
// Tidak membutuhkan token
// ==================================================

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/check-email', [AuthController::class, 'checkEmail']);
Route::post('/update-password', [AuthController::class, 'updatePassword']);

Route::post('/admin/login', [AdminAuthController::class, 'login']);


// ==================================================
// USER ROUTES
// Harus login dan memiliki role user
// ==================================================

Route::middleware(['auth:sanctum', 'role:user'])->group(function () {

    // LOGOUT
    Route::post('/logout', [AuthController::class, 'logout']);

    // PROFILE USER
    Route::get('/profile/{email}', [ProfileController::class, 'getProfile']);
    Route::post('/profile/update', [ProfileController::class, 'updateProfile']);
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword']);

    // DASHBOARD USER
    Route::get('/pengaduan/terbaru', [DashboardController::class, 'pengaduanTerbaru']);

    // PENGADUAN USER
    Route::post('/pengaduan', [PengaduanController::class, 'store']);
    Route::get('/pengaduan/detail/{id}', [PengaduanController::class, 'detail']);
    Route::post('/pengaduan/{id}/review', [PengaduanController::class, 'storeReview']);

    // KATEGORI PENGADUAN
    Route::get('/pengaduan/kategori', [PengaduanController::class, 'categories']);

    // STATUS USER
    Route::get('/pengaduan/status/{email}', [StatusController::class, 'statusUser']);

    // RIWAYAT USER
    Route::get('/pengaduan/riwayat/{email}', [RiwayatController::class, 'riwayatUser']);

    // NOTIFIKASI USER
    Route::get('/notifikasi/{email}', [NotifikasiController::class, 'index']);

});


// ==================================================
// ADMIN ROUTES
// Harus login dan memiliki role admin
// ==================================================

Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {

    // LOGOUT ADMIN
    Route::post('/admin/logout', [AdminAuthController::class, 'logout']);

    // CRUD COMPLAINTS
    Route::apiResource(
        'admin/crud/complaints',
        ComplaintCrudController::class
    );

    // DASHBOARD ADMIN
    Route::get('/admin/complaints', [AdminDashboardController::class, 'getComplaints']);

    // AKSI ADMIN
    Route::post('/admin/pengaduan/{id}/status', [ComplaintActionController::class, 'updateStatus']);

    // NOTIFIKASI ADMIN
    Route::get('/admin/notifikasi', [NotificationController::class, 'index']);

    // PROFILE ADMIN
    Route::get('/admin/profile', [AdminProfileController::class, 'getProfile']);
    Route::post('/admin/profile/update', [AdminProfileController::class, 'updateProfile']);
    Route::post('/admin/change-password', [AdminProfileController::class, 'changePassword']);

    // TINDAK LANJUT PENGADUAN
    Route::post('/admin/pengaduan/{id}/tindak-lanjut', [ComplaintActionController::class, 'storeTindakLanjut']);

    // ANALISIS AI
    Route::get('/admin/analisis-ai', [AnalisisAIController::class, 'index']);
    Route::post('/admin/analisis-ai/generate', [AnalisisAIController::class, 'generate']);

    Route::get('/test-http-status', function () {
    return response()->json([
        'message' => 'Testing HTTP 401',
    ], 401);
});
});
