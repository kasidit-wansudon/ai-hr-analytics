<?php

namespace App\Http\Controllers;

use App\Models\LogEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $this->lowerEmail($request);
        $login = $request->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $login['email'])->first();
        // Check a password in any case, so the time does not tell which addresses exist.
        // The other hash is made once: making it here would take twice as long.
        $nobody = Cache::rememberForever('hash-of-nobody', fn () => Hash::make(Str::random(64)));
        $right = Hash::check($login['password'], $user->password ?? $nobody);
        if (! $user || ! $right || ! $user->mayLogIn()) {
            return response()->json(['message' => 'Email or password is wrong.'], 401);
        }

        // The password or the account can change while the password is checked.
        $token = DB::transaction(function () use ($user) {
            $now = User::lockForUpdate()->find($user->id);

            return $now?->password === $user->password && $now->mayLogIn() ? $now->createToken('web', expiresAt: now()->addDays(7)) : null;
        });
        if ($token === null) {
            return response()->json(['message' => 'Email or password is wrong.'], 401);
        }

        return response()->json([
            'token' => $token->plainTextToken,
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
        $user = $request->user();

        return response()->json(['data' => $this->show($user) + ['email_changed_by' => $this->emailChangedBy($user)]]);
    }

    /**
     * Who changed the address since this session began. The person has to know
     * it before the next time of signing in, and the application sends no e-mail.
     */
    private function emailChangedBy(User $user): ?string
    {
        return LogEntry::where('action', 'account.email')->where('subject_id', $user->id)->where('user_id', '!=', $user->id)
            ->where('created_at', '>=', $user->currentAccessToken()->created_at)
            ->latest('id')->value('user_name');
    }

    private function show(User $user): array
    {
        return $user->only('id', 'name', 'email', 'role') + ['employee_id' => $user->employee?->id];
    }
}
