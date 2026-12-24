<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string $role
    ): Response {
        $account = $request->user();

        if (!$account) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated'
            ], 401);
        }

        $user = $account->profile;

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Profil pengguna tidak ditemukan'
            ], 403);
        }

        $userRole = DB::table('roles')
            ->where('id', $user->role_id)
            ->value('slug');

        if ($userRole !== $role) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses'
            ], 403);
        }

        return $next($request);
    }
}