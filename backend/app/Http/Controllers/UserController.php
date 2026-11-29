<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PostUserRequest;
use App\Http\Requests\PutUserRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Exceptions\JWTException;

class UserController
{
    public function getAllUsers()
    {
        $user = get_user_by_auth_header();

        if ($user->is_admin) {
            return response()->json(User::all());
        }

        return response()->json([]);
    }

    public function getUser(int $id)
    {
        $user = User::with(['todos' => function ($query) {
            $query->orderBy('id', 'DESC');
        }])->find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        return response()->json($user);
    }

    public function getCurrentUser()
    {
        $user = get_user_by_auth_header();

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $impersonator = null;

        $impersonatorId = get_impersonator_id();

        if ($impersonatorId) {
            $impersonator = User::find($impersonatorId);
        }

        return response()->json([
            'id' => $user->id,
            'email' => $user->email,
            'auth0_id' => $user->auth0_id,
            'avatar' => $user->avatar,
            'name' => $user->name,
            'is_admin' => $user->is_admin,
            'impersonator' => $impersonator ? $impersonator->only(['id', 'name', 'email']) : null,
        ]);
    }

    public function impersonate(Request $request, int $id)
    {
        $admin = get_user_by_auth_header();

        if (!$admin || !$admin->is_admin) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($admin->id === $id) {
            return response()->json(['message' => 'Cannot impersonate yourself'], 422);
        }

        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        // fromUser() merges the impersonated user's own claims, so the token
        // carries *their* token version ("tv") and dies with their password.
        $token = $user->issueJwt([
            'impersonator_id' => $admin->id,
        ]);

        return response()->json([
            'token' => $token,
            'impersonator' => $admin->only(['id', 'name', 'email']),
        ]);
    }

    public function stopImpersonation(Request $request)
    {
        // Payload of the token already verified by the auth:api middleware.
        $impersonatorId = get_impersonator_id();

        if (!$impersonatorId) {
            return response()->json(['message' => 'You are not impersonating any user'], 400);
        }

        $impersonator = User::find($impersonatorId);

        if (!$impersonator) {
            return response()->json(['message' => 'Original user not found'], 404);
        }

        // The admin may have been demoted while impersonating.
        if (!$impersonator->is_admin) {
            return response()->json(['message' => 'Unauthorized: Admin access only'], 403);
        }

        // Fresh token for the admin, carrying the admin's current token version.
        $token = $impersonator->issueJwt();

        // The impersonation token must not be reusable once stopped.
        try {
            auth('api')->invalidate();
        } catch (JWTException $exception) {
            // Blacklist unavailable: the token still expires on its own.
        }

        return response()->json(['token' => $token]);
    }

    public function createUser(PostUserRequest $request)
    {
        // Create the user using Eloquent
        $user = new User();
        $user->email = $request->email;
        $user->name = $request->name;
        $user->password = Hash::make($request->password);
        $user->auth0_id = uniqid();
        $user->save();

        // Return a response
        return response()->json([
            'message' => 'User created successfully',
            'user' => $user
        ], 201);
    }


    public function updateUser(PutUserRequest $request, int $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $user->name = $request->validated('user.name');
        $user->save();
        $user->refresh();

        return response()->json($user);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $user = get_user_by_auth_header();
        $avatarPath = $request->file('avatar')->store('avatars', 'public');
        $user->avatar = $avatarPath;
        $user->save();

        return response()->json(['avatar' => $avatarPath]);
    }

    public function changePassword(Request $request)
    {
        // Validate the incoming request
        $request->validate([
            'current_password' => 'required|string|min:8',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        /** @var User $user */
        $user = auth('api')->user();

        // Check if the provided current password matches the stored password
        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The provided current password does not match our records.']
            ]);
        }

        // Update the user's password and revoke every token issued so far.
        $user->password = Hash::make($request->new_password);
        $user->bumpTokenVersion();
        $user->save();

        // New token (new "tv") so the current session keeps working.
        $impersonatorId = get_impersonator_id();
        $token = $user->issueJwt($impersonatorId ? ['impersonator_id' => $impersonatorId] : []);

        return response()->json([
            'message' => 'Password updated successfully',
            'token' => $token,
        ], 200);
    }
}
