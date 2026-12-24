<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    // ==========================================
    // REGISTER USER
    // ==========================================
    public function register(Request $request)
    {
        $request->validate([
            'email' => 'required|email|unique:accounts,email',
            'password' => 'required|min:6',
            'full_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        try {
            return DB::transaction(function () use ($request) {

                // Cari role user
                $userRole = DB::table('roles')
                    ->where('slug', 'user')
                    ->first();

                if (!$userRole) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Role user belum tersedia.'
                    ], 500);
                }

                // Buat account
                $accountId = (string) Str::uuid();

                DB::table('accounts')->insert([
                    'id' => $accountId,
                    'email' => trim($request->email),
                    'password_hash' => Hash::make($request->password),
                    'is_active' => true,
                    'created_at' => now(),
                ]);

                // Buat profil user
                DB::table('users')->insert([
                    'id' => (string) Str::uuid(),
                    'account_id' => $accountId,
                    'role_id' => $userRole->id,
                    'full_name' => $request->full_name,
                    'phone' => $request->phone,
                    'is_verified' => false,
                    'updated_at' => now(),
                ]);

                return response()->json([
                    'status' => 'success',
                    'message' => 'Registrasi Berhasil!'
                ], 201);
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'Registrasi gagal. Silakan coba kembali.'
            ], 500);
        }
    }

    // ==========================================
    // LOGIN USER + SANCTUM TOKEN
    // ==========================================
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|email',
            'password' => 'required|string',
        ]);

        $account = Account::where(
            'email',
            trim($request->username)
        )->first();

        if (
            !$account ||
            !Hash::check($request->password, $account->password_hash)
        ) {
            return response()->json([
                'status' => 'error',
                'detail' => 'Email atau Password salah'
            ], 401);
        }

        // Periksa status akun
        if (!$account->is_active) {
            return response()->json([
                'status' => 'error',
                'detail' => 'Akun Anda tidak aktif'
            ], 403);
        }

        // Ambil profil dan role
        $userProfile = DB::table('users')
            ->join('roles', 'users.role_id', '=', 'roles.id')
            ->where('users.account_id', $account->id)
            ->select(
                'users.id',
                'users.full_name',
                'users.foto_profil',
                'roles.slug as role'
            )
            ->first();

        if (!$userProfile || $userProfile->role !== 'user') {
            return response()->json([
                'status' => 'error',
                'detail' => 'Akun tidak memiliki akses pengguna'
            ], 403);
        }

        // Hapus token login sebelumnya untuk perangkat ini
        // Tidak menghapus token perangkat lain.
        // Untuk saat ini, token baru dibuat setiap login.
        $token = $account->createToken('tanggap-user')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil',
            'data' => [
                'id' => $account->id,
                'user_id' => $userProfile->id,
                'email' => $account->email,
                'full_name' => $userProfile->full_name,
                'foto_profil' => $userProfile->foto_profil,
                'role' => $userProfile->role,
                'token' => $token,
            ]
        ], 200);
    }

    // ==========================================
    // LOGOUT USER
    // ==========================================
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logout berhasil'
        ]);
    }

    // ==========================================
    // CEK EMAIL (LUPA PASSWORD)
    // ==========================================
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $account = DB::table('accounts')
            ->where('email', trim($request->email))
            ->exists();

        if ($account) {
            return response()->json([
                'status' => 'success',
                'message' => 'Email ditemukan!'
            ], 200);
        }

        return response()->json([
            'status' => 'error',
            'detail' => 'Email tidak terdaftar di sistem kami.'
        ], 404);
    }

    // ==========================================
    // GANTI PASSWORD BARU
    // ==========================================
    public function updatePassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);

        try {
            $account = Account::where(
                'email',
                trim($request->email)
            )->first();

            if (!$account) {
                return response()->json([
                    'status' => 'error',
                    'detail' => 'Akun tidak ditemukan di database.'
                ], 404);
            }

            $account->password_hash = Hash::make($request->password);
            $account->save();

            // Cabut seluruh token setelah password diganti
            $account->tokens()->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Password berhasil diubah!'
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'detail' => 'Terjadi kesalahan saat mengubah password.'
            ], 500);
        }
    }
}