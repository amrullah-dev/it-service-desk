<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autentikasi API dengan Laravel Sanctum (Bearer Token).
 *
 * Format respons sukses: {"data": {...}, "message": "..."}
 */
class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/login — tukar email + password dengan Bearer Token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $request->authenticatedUser();

        // Token berlaku sesuai config sanctum.expiration (24 jam)
        $expiresAt = now()->addMinutes(config('sanctum.expiration'));

        $token = $user->createToken($request->tokenName(), ['*'], $expiresAt);

        return response()->json([
            'data' => [
                // plainTextToken hanya ditampilkan sekali; di database tersimpan dalam bentuk hash
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601String(),
                'user' => new UserResource($user),
            ],
            'message' => 'Login berhasil.',
        ]);
    }

    /**
     * GET /api/v1/auth/me — identitas pemilik token yang sedang dipakai.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()),
            'message' => 'Identitas token aktif.',
        ]);
    }

    /**
     * POST /api/v1/auth/logout — cabut token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        // Hanya token saat ini yang dihapus; token lain milik user tetap berlaku
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'data' => null,
            'message' => 'Logout berhasil, token sudah dicabut.',
        ]);
    }
}
