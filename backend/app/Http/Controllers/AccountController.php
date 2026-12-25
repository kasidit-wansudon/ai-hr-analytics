<?php

namespace App\Http\Controllers;

use App\Http\Resources\AccountResource;
use App\Models\Employee;
use App\Models\LogEntry;
use App\Models\User;
use App\Services\Admins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Accounts are made by an admin, for the own company only. There is no open
 * registration: it would let anybody choose a company and a role.
 */
class AccountController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->validate(['search' => ['string', 'max:100']])['search'] ?? null;
        $users = User::with('person')
            ->when($search, function ($q, $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $q->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('email', $like));
            })
            ->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request));

        return AccountResource::collection($users);
    }

    public function show(User $user): AccountResource
    {
        return AccountResource::make($user);
    }

    /**
     * Everybody who can still be linked to an account.
     */
    public function employeesWithoutAccount(): JsonResponse
    {
        $employees = Employee::where('status', 'active')->whereNull('user_id')->orderBy('first_name')->orderBy('id')->get();

        return response()->json(['data' => $employees->map(fn (Employee $e) => ['id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'email' => $e->email])]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->lowerEmail($request);
        $check = fn () => $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            // Without one nobody can sign in until the person has used a reset link.
            'password' => ['sometimes', 'required', 'string', Password::defaults()],
            'role' => ['required', 'in:admin,manager,employee'],
            'employee_id' => ['nullable', 'integer', $this->ours($request, 'employees')],
        ]);
        $user = $this->saveOnce($check, function (array $data) use ($request) {
            // Asked before anything is saved: when the first of several requests for
            // one address is undone, the others block each other in MySQL. Should it
            // still happen, the blocked ones are tried again.
            $this->free($data['employee_id'] ?? null);

            return DB::transaction(function () use ($data, $request) {
                $user = User::create([
                    'name' => $data['name'], 'email' => $data['email'], 'role' => $data['role'],
                    'password' => $data['password'] ?? Str::random(64), 'tenant_id' => $request->user()->tenant_id,
                ]);
                LogEntry::add($request->user(), 'account.created', $user, ['role' => $user->role]);
                $this->link($request->user(), $user, $data['employee_id'] ?? null);

                return $user;
            }, attempts: 5);
        });

        return AccountResource::make($user)->response()->setStatusCode(201);
    }

    public function update(Request $request, User $user): AccountResource
    {
        $this->lowerEmail($request);
        $by = $request->user();
        $check = fn () => $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['sometimes', 'required', 'in:admin,manager,employee'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'employee_id' => ['nullable', 'integer', $this->ours($request, 'employees')],
        ]);

        $user = $this->saveOnce($check, fn (array $data) => Admins::keepOne($by->tenant_id, function () use ($by, $data, $user) {
            abort_if($user->is($by) && ! ($data['is_active'] ?? true), 409, 'You cannot switch off your own account.');
            $user = User::lockForUpdate()->findOrFail($user->id);
            foreach (['name', 'email', 'role'] as $field) {
                $before = $user->$field;
                if (isset($data[$field]) && $data[$field] !== $before) {
                    $user->update([$field => $data[$field]]);
                    LogEntry::add($by, "account.$field", $user, ['from' => $before, 'to' => $user->$field]);
                }
            }
            if (array_key_exists('employee_id', $data)) {
                $this->link($by, $user, $data['employee_id']);
            }
            if (isset($data['is_active']) && (bool) $data['is_active'] !== $user->is_active) {
                $user->update(['is_active' => $data['is_active']]);
                if (! $user->is_active) {
                    $user->tokens()->delete();
                    $user->passwordReset()->delete();
                }
                LogEntry::add($by, $user->is_active ? 'account.switched_on' : 'account.switched_off', $user);
            }

            return $user;
        }));

        return AccountResource::make($user);
    }

    private function link(User $by, User $user, ?int $employeeId): void
    {
        $old = $user->person()->lockForUpdate()->first();
        if ($old?->id === $employeeId) {
            return;
        }
        // Without the link the account of somebody who left would work again.
        abort_if($old !== null && ($old->trashed() || $old->status !== 'active'), 409, "{$old?->full_name} has left the company. The account stays linked.");
        $new = $this->free($employeeId);
        $old?->update(['user_id' => null]);
        $new?->update(['user_id' => $user->id]);
        LogEntry::add($by, 'account.employee', $user, ['from' => $old?->full_name, 'to' => $new?->full_name]);
    }

    private function free(?int $employeeId): ?Employee
    {
        $employee = $employeeId === null ? null : Employee::where('status', 'active')->whereNull('user_id')->lockForUpdate()->find($employeeId);
        abort_if($employeeId !== null && $employee === null, 422, 'This employee has an account already or has left the company.');

        return $employee;
    }
}
