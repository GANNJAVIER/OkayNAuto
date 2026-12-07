<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(UserService $users): View
    {
        return view('admin.users.index', ['users' => $users->all()]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['roles' => Role::cases()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('admin.users.index');
    }
}
