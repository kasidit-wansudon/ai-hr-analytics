<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $login = $request->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $login['email'])->first();
        // Check a password in any case, so the time does not tell which addresses exist.
        $right = Hash::check($login['password'], $user->password ?? Hash::make('nobody'));
        if (! $user || ! $right || ! $user->mayLogIn()) {
            return response()->json(['message' => 'Email or password is wrong.'], 401);
        }

        return response()->json([
            'token' => $user->createToken('web', expiresAt: now()->addDays(7))->plainTextToken,
            'user' => $this->show($user),
        ]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->show($request->user())]);
    }

    /**
     * Accounts are made by an admin, for the own company only. There is no
     * open registration: it would let anybody choose a company and a role.
     */
    public function createUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', Password::min(12)],
            'role' => ['required', 'in:admin,manager,employee'],
            'employee_id' => ['integer', $this->ours($request, 'employees')->whereNull('user_id')->whereNull('deleted_at')],
        ]);
        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create(collect($data)->only('name', 'email', 'password', 'role')->all() + ['tenant_id' => $request->user()->tenant_id]);
            if (isset($data['employee_id'])) {
                Employee::findOrFail($data['employee_id'])->update(['user_id' => $user->id]);
            }

            return $user;
        });

        return response()->json(['data' => $this->show($user)], 201);
    }

    private function show(User $user): array
    {
        return $user->only('id', 'name', 'email', 'role') + ['employee_id' => $user->employee?->id];
    }
}
