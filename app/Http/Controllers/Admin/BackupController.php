<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BackupController extends Controller
{
    public function index(BackupService $backups): View
    {
        return view('admin.backups.index', ['backups' => $backups->all()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('admin.backups.index');
    }

    public function restore(): RedirectResponse
    {
        return $this->pending('admin.backups.index');
    }
}
