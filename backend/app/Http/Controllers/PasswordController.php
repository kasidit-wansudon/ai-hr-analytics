<?php

namespace App\Http\Controllers;

use App\Models\LogEntry;
use App\Models\PasswordReset;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * The own password. The session of this request goes on, all others end.
     */
    public function change(Request $request): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password' => ['required', 'string', Password::defaults(), 'different:current_password'],
        ]);
        $user = $request->user();
        $this->set($user, $data['password'], 'account.password_changed', $user->currentAccessToken()->id);

        return response()->noContent();
    }

    /**
     * An admin makes a code for somebody who cannot sign in. This answer is
     * the only place where it can be read.
     */
    public function makeCode(Request $request, User $user): JsonResponse
    {
        abort_if($user->is($request->user()), 409, 'Use "Change password" for your own account.');
        abort_unless($user->mayLogIn(), 409, 'This account is switched off or belongs to somebody who has left.');
        [$code, $expires] = PasswordReset::issue($user, $request->user());

        return response()->json(['data' => ['code' => $code, 'expires_at' => $expires->toIso8601String()]], 201);
    }

    /**
     * Somebody without a session chooses a new password with such a code. The
     * answer names the address, because an admin may have changed it.
     */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', Password::defaults()]]);
        $user = DB::transaction(function () use ($data) {
            $reset = PasswordReset::where('code_hash', PasswordReset::hash($data['code']))->where('expires_at', '>', now())->first();
            // The delete decides, so the same code cannot win twice at the same time.
            $valid = $reset !== null && PasswordReset::whereKey($reset->id)->where('code_hash', $reset->code_hash)->delete() === 1 && $reset->user->mayLogIn();
            abort_unless($valid, 422, 'This link is not valid any more. Ask your administrator for a new one.');
            $this->set($reset->user, $data['password'], 'account.password_reset');

            return $reset->user;
        });

        return response()->json(['data' => ['email' => $user->email]]);
    }

    private function set(User $user, string $password, string $action, ?int $keepToken = null): void
    {
        DB::transaction(function () use ($user, $password, $action, $keepToken) {
            $user->update(['password' => $password]);
            $user->tokens()->when($keepToken, fn ($q) => $q->whereKeyNot($keepToken))->delete();
            $user->passwordReset()->delete();
            LogEntry::add($user, $action, $user);
        });
    }
}
