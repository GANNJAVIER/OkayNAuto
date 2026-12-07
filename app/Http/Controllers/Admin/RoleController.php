<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\Admin\UserService;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(UserService $users): View
    {
        return view('admin.roles.index', [
            'roles' => Role::cases(),
            'matrix' => $users->permissionMatrix(),
        ]);
    }
}
