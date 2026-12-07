<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', ['settings' => config('okaynauto')]);
    }

    public function update(): RedirectResponse
    {
        return $this->pending('admin.settings.index');
    }
}
