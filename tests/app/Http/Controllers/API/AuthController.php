<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['nullable','string','max:120'],
            'last_name'  => ['nullable','string','max:120'],
            'email'      => ['nullable','email','max:120', Rule::unique('users','email')],
            'username'   => ['nullable','string','max:60', Rule::unique('users','username')],
            'password'   => ['required','string','min:8'],
        ]);

        $user = User::create([
            ...collect($data)->except('password')->all(),
            'password' => Hash::make($data['password']),
        ]);

        // opțional: atribuie rol implicit
        // $user->assignRole('customer');

        $token = $user->createToken('api')->plainTextToken;

        $user->loadMissing('roles.permissions');

        return response()->json([
            'token' => $token,
            'user'  => (new UserResource($user))->resolve($request),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login'    => ['required','string'], // email sau username
            'password' => ['required','string'],
        ]);

        $user = User::where('email', $data['login'])
            ->orWhere('username', $data['login'])
            ->first();

        if (!$user || !Hash::check($data['password'], $user->password ?? '')) {
            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        $user->forceFill(['last_login' => now()])->save();

        $token = $user->createToken('api')->plainTextToken;

        $user->loadMissing('roles.permissions');

        return response()->json([
            'token' => $token,
            'user'  => (new UserResource($user))->resolve($request),
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['user' => null]);
        }

        $user->loadMissing('roles.permissions');

        return response()->json([
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()?->currentAccessToken()?->delete();
        return response()->json(['message' => 'OK']);
    }

    public function logoutAll(Request $request)
    {
        $request->user()?->tokens()->delete();
        return response()->json(['message' => 'OK']);
    }
}
