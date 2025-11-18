<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;

class CustomerPasswordController extends Controller
{
    public function sendLink(Request $request)
    {
        $request->validate(['email' => ['required','email']]);

        $status = Password::broker('customers')->sendResetLink(
            $request->only('email')
        );

        return $status === Password::RESET_LINK_SENT
            ? response()->json(['message' => __($status)])
            : response()->json(['message' => __($status)], 422);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token'    => ['required','string'],
            'email'    => ['required','email'],
            'password' => ['required', PasswordRule::min(8)->mixedCase()->numbers(), 'confirmed'],
        ]);

        $status = Password::broker('customers')->reset(
            $request->only('email','password','password_confirmation','token'),
            function ($customer, $password) {
                $customer->forceFill(['password' => Hash::make($password)])->save();
                // invalidează token-urile vechi
                $customer->tokens()->delete();
            }
        );

        return $status == Password::PASSWORD_RESET
            ? response()->json(['message' => __($status)])
            : response()->json(['message' => __($status)], 422);
    }
}
