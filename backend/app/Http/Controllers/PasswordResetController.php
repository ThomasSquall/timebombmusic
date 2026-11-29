<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function sendResetLink(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (\Throwable $exception) {
            Log::error('Password reset email failed', ['exception' => $exception]);

            return response()->json([
                'message' => "Impossibile inviare l'email in questo momento. Riprova più tardi.",
            ], 500);
        }

        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'Hai già richiesto un reset da poco. Attendi qualche minuto e riprova.',
            ], 429);
        }

        // Same answer whether or not the email exists, so accounts can't be enumerated.
        return response()->json([
            'message' => "Se l'indirizzo è registrato, riceverai a breve un'email con il link per reimpostare la password.",
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->password = Hash::make($password);
                $user->setRememberToken(Str::random(60));
                // Revoke every JWT issued with the old password.
                $user->bumpTokenVersion();
                $user->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Password aggiornata. Ora puoi accedere con la nuova password.',
            ]);
        }

        return response()->json([
            'message' => 'Il link per reimpostare la password non è valido o è scaduto. Richiedine uno nuovo.',
        ], 422);
    }
}
