<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class CustomerAuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required','string','max:255'],
            'email'    => ['required','email','max:255', Rule::unique('dacars_customers','email')],
            'password' => ['required','string','min:8'],
            'phone'    => ['nullable','string','max:50'],
        ]);

        $customer = Customer::create([
            'name'  => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
            'status'=> 'published',
            'email_verify_token' => Str::random(60), // dacă vrei confirmare email custom
        ]);

        $token = $customer->createToken('customer')->plainTextToken;

        return response()->json([
            'token'    => $token,
            'customer' => new CustomerResource($customer),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required','email'],
            'password' => ['required','string'],
        ]);

        /** @var Customer|null $customer */
        $customer = Customer::where('email', $data['email'])->first();

        if (!$customer || !Hash::check($data['password'], $customer->password ?? '')) {
            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        $token = $customer->createToken('customer')->plainTextToken;

        return response()->json([
            'token'    => $token,
            'customer' => new CustomerResource($customer),
        ]);
    }

    public function me(Request $request)
    {
        return new CustomerResource($request->user());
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

    // (opțional) confirmare email prin token simplu
    public function verify(Request $request)
    {
        $request->validate(['token' => ['required','string']]);

        $customer = Customer::where('email_verify_token', $request->string('token'))->first();
        if (!$customer) {
            return response()->json(['message' => 'Invalid token'], 422);
        }
        $customer->forceFill([
            'confirmed_at' => now(),
            'email_verify_token' => null,
        ])->save();

        return response()->json(['message' => 'Email verified']);
    }
}
