<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogService;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(AuditLogService $logs): View
    {
        return view('admin.audit-logs.index', ['logs' => $logs->all()]);
    }
}
