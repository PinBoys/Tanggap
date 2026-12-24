<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AdminAuthController extends Controller
{
    // ==========================================
    // LOGIN ADMIN + SANCTUM TOKEN
    // ==========================================
    public function login(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email',
                'password' => 'required|string',
            ]);

            // Cari akun berdasarkan email
            $account = Account::where(
                'email',
                trim($request->email)
            )->first();

            if (!$account || !Hash::check(
                $request->password,
                $account->password_hash
            )) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Email atau password salah'
                ], 401);
            }

            // Periksa status akun
            if (!$account->is_active) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun tidak aktif'
                ], 403);
            }

            // Periksa profil dan role admin
            $userProfile = DB::table('users')
                ->join(
                    'roles',
                    'users.role_id',
                    '=',
                    'roles.id'
                )
                ->where('users.account_id', $account->id)
                ->select(
                    'users.id as user_id',
                    'users.full_name',
                    'users.role_id',
                    'roles.slug as role'
                )
                ->first();

            if (!$userProfile || $userProfile->role !== 'admin') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak memiliki akses Admin'
                ], 403);
            }

            // Buat token Sanctum
            $token = $account->createToken(
                'tanggap-admin',
                ['admin']
            )->plainTextToken;

            Log::info('Admin login berhasil', [
                'account_id' => $account->id,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Login berhasil',
                'role' => $userProfile->role,
                'account' => [
                    'id' => $account->id,
                    'user_id' => $userProfile->user_id,
                    'role_id' => $userProfile->role_id,
                    'email' => $account->email,
                    'full_name' => $userProfile->full_name,
                    'token' => $token,
                ]
            ], 200);

        } catch (\Throwable $e) {

            Log::error('ADMIN LOGIN ERROR', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan saat login'
            ], 500);
        }
    }

    // ==========================================
    // LOGOUT ADMIN
    // ==========================================
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logout berhasil'
        ]);
    }
}