<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Admin\RoleService;
use App\Services\Admin\UserService;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff user accounts (owner only).
 *
 * Write actions validate the form, check the account rules (no changing your
 * own role, always keep one active owner), then save through UserService,
 * which writes the audit trail. The list accepts ?preview=empty|error.
 * Users are never deleted: their sales and audit trail entries must stay.
 */
class UserController extends Controller
{
    public function __construct(private UserService $users, private RoleService $roles) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'role', 'status']);
        $preview = $request->query('preview');
        $all = $this->users->users();
        $active = $all->where('status', UserStatus::Active);

        return view('admin.users.index', [
            'users' => Pages::of($preview === 'empty' ? collect() : $this->users->users($filters)),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
            'locked' => $all->where('status', UserStatus::Locked),
            'stats' => [
                'active' => $active->count(),
                'by_role' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->label() => $active->where('role', $role)->count()]),
                'locked' => $all->where('status', UserStatus::Locked)->count(),
                'must_change' => $active->where('must_change_password', true)->count(),
                'inactive' => $all->where('status', UserStatus::Inactive)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['permissions' => $this->roles->permissions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Input::prepare($request, phones: ['phone'], emails: ['email']);
        $data = $request->validate($this->rules() + [
            'password' => ['required', 'string', 'min:'.$this->users->minPasswordLength(), 'confirmed'],
            'must_change_password' => ['boolean'],
        ], $this->messages(), $this->attributes());

        $this->users->create($data + ['must_change_password' => $request->boolean('must_change_password', true)]);

        return redirect()->route('admin.users.index')
            ->with('success', "Account \"{$data['username']}\" created for {$data['name']}. Give them the temporary password in person.");
    }

    public function show(int $user): View
    {
        $record = $this->findOrFail($user);

        return view('admin.users.show', [
            'user' => $record,
            'activity' => Pages::of($record->activity, pageName: 'activity', fragment: 'activity'),
            'signIns' => Pages::of($record->sign_ins, pageName: 'sign_ins', fragment: 'sign-ins'),
            'permissions' => $this->roles->permissions(),
            'isLastOwner' => $this->isLastOwner($record),
        ]);
    }

    public function edit(int $user): View
    {
        $record = $this->findOrFail($user);

        return view('admin.users.edit', [
            'user' => $record,
            'permissions' => $this->roles->permissions(),
            'roleLocked' => $record->is_current || $this->isLastOwner($record),
        ]);
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $record = $this->findOrFail($user);
        Input::prepare($request, phones: ['phone'], emails: ['email']);
        $data = $request->validate($this->rules($record->id), $this->messages(), $this->attributes());

        if ($data['role'] !== $record->role->value) {
            if ($record->is_current) {
                return back()->withInput()->withErrors(['role' => 'You cannot change the role of your own account.']);
            }
            if ($this->isLastOwner($record)) {
                return back()->withInput()->withErrors(['role' => "{$record->name} is the only active owner. Make another user an owner first."]);
            }
        }

        $this->users->update($user, $data);

        return redirect()->route('admin.users.show', [$user])
            ->with('success', "Changes to {$data['name']}'s account saved.");
    }

    /**
     * Deactivate (with a reason, kept in the audit trail) or reactivate.
     */
    public function updateStatus(Request $request, int $user): RedirectResponse
    {
        $record = $this->findOrFail($user);

        if ($record->status === UserStatus::Inactive) {
            $this->users->reactivate($user);

            return redirect()->route('admin.users.show', [$user])
                ->with('success', "{$record->name} reactivated. They can sign in again.");
        }

        if ($record->is_current) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }
        if ($this->isLastOwner($record)) {
            return back()->with('error', "{$record->name} is the only active owner and cannot be deactivated.");
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->users->deactivate($user, $data['reason']);

        return redirect()->route('admin.users.show', [$user])
            ->with('success', "{$record->name} deactivated. Their records are kept.");
    }

    public function unlock(int $user): RedirectResponse
    {
        $record = $this->findOrFail($user);

        if ($record->status !== UserStatus::Locked) {
            return back()->with('error', "{$record->name}'s account is not locked.");
        }

        $this->users->unlock($user);

        return redirect()->route('admin.users.show', [$user])
            ->with('success', "{$record->name}'s account unlocked. They can sign in with their current password.");
    }

    private function findOrFail(int $id): object
    {
        return $this->users->find($id) ?? abort(404, 'User not found.');
    }

    private function isLastOwner(object $user): bool
    {
        $owners = $this->users->activeOwners();

        return $owners->count() === 1 && $owners->first()->id === $user->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?int $except = null): array
    {
        return [
            'name' => Input::person(required: true),
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9._]+$/', Rule::notIn($this->users->usernames($except))],
            'role' => ['required', Rule::enum(Role::class)],
            'phone' => Input::phone(),
            'email' => Input::email(),
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return Input::messages(people: ['name'], names: [], tins: []) + ['username.regex' => 'The username can have small letters, numbers, dots and underscores only.'];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return ['name' => 'full name', 'password' => 'temporary password'];
    }
}
