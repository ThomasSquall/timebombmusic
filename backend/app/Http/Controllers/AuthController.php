<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->only('email', 'password');

        // Start from a clean payload (see User::issueJwt).
        app('tymon.jwt.auth')->factory()->emptyClaims();

        if (!$token = auth('api')->attempt($credentials)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        return response()->json(['token' => $token], 200);
    }

    public function logout(Request $request)
    {
        auth('api')->logout(true);
        return response()->json(['message' => 'Successfully logged out'], 200);
    }
}
