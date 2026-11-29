<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\JWT;
use Tymon\JWTAuth\Payload;

class TokenController extends Controller
{
    protected JWT $jwt;

    public function __construct(JWT $jwtAuth)
    {
        $this->jwt = $jwtAuth;
    }

    public function checkTokenValidity(Request $request): JsonResponse
    {
        try {
            $token = $request->bearerToken();
            if (!$token) {
                return response()->json(['isValid' => false, 'error' => 'No token provided']);
            }

            // Verifies signature, expiry and blacklist.
            $payload = $this->jwt->setToken($token)->getPayload();

            $user = $this->userForPayload($payload);
            if (!$user) {
                return response()->json(['isValid' => false, 'error' => 'User not found']);
            }

            if (!$this->tokenVersionMatches($payload, $user)) {
                return response()->json(['isValid' => false, 'error' => 'Token has been revoked']);
            }

            return response()->json(['isValid' => true, 'user' => $user]);

        } catch (TokenExpiredException $e) {
            return response()->json(['isValid' => false, 'error' => 'Token has expired']);
        } catch (\Exception $e) {
            return response()->json(['isValid' => false, 'error' => 'An error occurred']);
        }
    }

    public function refresh(Request $request): JsonResponse
    {
        try {
            $oldToken = $request->bearerToken();
            if(!$oldToken) {
                return response()->json(['error' => 'No token provided'], 401);
            }
            $token = $this->jwt->setToken($oldToken)->refresh();

            // The refreshed token keeps the old claims: refuse to extend a
            // token revoked by a password change/reset.
            $payload = $this->jwt->setToken($token)->getPayload();
            $user = $this->userForPayload($payload);

            if (!$user || !$this->tokenVersionMatches($payload, $user)) {
                $this->jwt->invalidate();
                return response()->json(['error' => 'Token refresh failed'], 401);
            }

            return response()->json(['token' => $token]);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Token refresh failed'], 401);
        }
    }

    private function userForPayload(Payload $payload): ?User
    {
        $id = $payload->get('sub');

        return $id ? User::find($id) : null;
    }

    private function tokenVersionMatches(Payload $payload, User $user): bool
    {
        return (int) ($payload->get('tv') ?? 0) === $user->currentTokenVersion();
    }
}
