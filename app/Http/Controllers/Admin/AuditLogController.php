<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only audit trail. There are no edit or delete routes on purpose:
 * entries are kept for accountability. The list accepts ?preview=empty|error.
 */
class AuditLogController extends Controller
{
    private const FILTERS = ['q', 'user', 'module', 'event', 'from', 'to'];

    public function __construct(private AuditLogService $logs) {}

    public function index(Request $request): View
    {
        $filters = $request->only(self::FILTERS);
        $preview = $request->query('preview');
        $userOptions = $this->logs->userOptions();

        return view('admin.audit-logs.index', [
            'entries' => $preview === 'empty' ? collect() : $this->logs->entries($filters),
            'summary' => $this->logs->summary(),
            'userOptions' => $userOptions,
            'modules' => $this->logs->modules(),
            'filtered' => array_filter($filters) !== [],
            'filteredUser' => $userOptions[$filters['user'] ?? ''] ?? null,
            'loadError' => $preview === 'error',
        ]);
    }

    public function show(int $log): View
    {
        return view('admin.audit-logs.show', [
            'entry' => $this->logs->find($log) ?? abort(404, 'Audit entry not found.'),
        ]);
    }

    /**
     * CSV of the filtered entries. Phase 1: not generated yet.
     */
    public function export(Request $request): RedirectResponse
    {
        return $this->pending('admin.audit-logs.index', $request->only(self::FILTERS));
    }
}
