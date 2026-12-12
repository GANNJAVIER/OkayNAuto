<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogService;
use App\Support\Csv;
use App\Support\Pages;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'entries' => Pages::of($preview === 'empty' ? collect() : $this->logs->entries($filters)),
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
     * CSV of the filtered entries (every page, oldest first), for Excel.
     */
    public function export(Request $request): StreamedResponse
    {
        $entries = $this->logs->entries($request->only(self::FILTERS))->sortBy('at');

        return Csv::download('audit-trail', [
            'Time', 'User', 'Role', 'Event', 'Module', 'What happened', 'Reference', 'Details', 'Reason', 'Changes', 'IP address', 'Device',
        ], $entries->map(fn ($e) => [
            $e->at,
            $e->user,
            $e->role?->label() ?? 'Automatic',
            $e->event->label(),
            $e->module,
            $e->action,
            $e->reference ?? null,
            $e->description ?? null,
            $e->reason ?? null,
            $e->changes->map(fn ($c) => "{$c->field}: ".($c->old ?? '—').' → '.($c->new ?? '—'))->implode('; '),
            $e->ip,
            $e->device,
        ]));
    }
}
