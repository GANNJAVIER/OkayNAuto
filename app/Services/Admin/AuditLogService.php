<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Support\Procedure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * System Administration > Audit Trail: who did what, when, and what changed.
 *
 * record() is the one writer every module uses. Entries are only ever added:
 * the audit_logs table refuses updates and deletes (a database trigger), and
 * there are no edit or delete routes.
 */
class AuditLogService
{
    /**
     * Adds one entry. The user is whoever is signed in (null: done by the
     * system; $bySystem for work the system does on its own, such as the daily
     * backup), and the IP address and device come from the current request.
     *
     * @param  array<int, array{field: string, old: ?string, new: ?string}>  $changes
     */
    public function record(
        string $module,
        AuditEvent $event,
        string $action,
        ?string $reference = null,
        ?string $description = null,
        array $changes = [],
        ?string $reason = null,
        ?int $userId = null,
        bool $bySystem = false,
    ): void {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        Procedure::call('audit_log_add', [
            'user_id' => $bySystem ? null : ($userId ?? auth()->id()),
            'module' => $module,
            'event' => $event,
            'action' => mb_substr($action, 0, 120),
            'reference' => $reference === null ? null : mb_substr($reference, 0, 80),
            'description' => $description,
            'changes' => $changes ? array_values($changes) : null,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            'ip' => $request?->ip(),
            'device' => $request ? self::device($request->userAgent()) : 'Store server',
        ]);
    }

    /**
     * A short name for the browser and system ("Chrome on Windows"), from its user agent.
     */
    public static function device(?string $agent): ?string
    {
        if (! $agent) {
            return null;
        }
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser && $system => "{$browser} on {$system}",
            default => $browser ?? $system ?? mb_substr($agent, 0, 80),
        };
    }

    /**
     * Entries newest first, optionally filtered.
     *
     * @param  array{q?: ?string, user?: ?string, module?: ?string, event?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function entries(array $filters = []): Collection
    {
        $q = mb_strtolower(trim($filters['q'] ?? ''));

        return $this->all()
            ->when($q !== '', fn ($rows) => $rows->filter(fn ($row) => str_contains(
                mb_strtolower("{$row->action} {$row->reference} {$row->user} {$row->description}"), $q,
            )))
            ->when($filters['user'] ?? null, fn ($rows, $user) => $rows->filter(
                fn ($row) => $user === 'system' ? $row->user_id === null : $row->user_id === (int) $user,
            ))
            ->when($filters['module'] ?? null, fn ($rows, $module) => $rows->where('module', $module))
            ->when($filters['event'] ?? null, fn ($rows, $event) => $rows->where('event', AuditEvent::tryFrom($event)))
            ->when($filters['from'] ?? null, fn ($rows, $from) => $rows->filter(fn ($row) => substr($row->at, 0, 10) >= $from))
            ->when($filters['to'] ?? null, fn ($rows, $to) => $rows->filter(fn ($row) => substr($row->at, 0, 10) <= $to))
            ->values();
    }

    /**
     * One entry with the entries before and after it and others for the same reference.
     */
    public function find(int $id): ?object
    {
        $all = $this->all();
        $index = $all->search(fn ($row) => $row->id === $id);

        if ($index === false) {
            return null;
        }

        $entry = $all[$index];
        $entry->newer_id = $index > 0 ? $all[$index - 1]->id : null;
        $entry->older_id = $all[$index + 1]->id ?? null;
        $entry->related = $entry->reference
            ? $all->filter(fn ($row) => $row->reference === $entry->reference && $row->id !== $id)->values()
            : collect();

        return $entry;
    }

    /**
     * Totals for the summary cards: today, and the 7 days up to today.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $all = $this->all();
        $today = today()->toDateString();
        $weekStart = Carbon::parse($today)->subDays(6)->toDateString();
        $week = $all->filter(fn ($row) => substr($row->at, 0, 10) >= $weekStart);

        return [
            'today' => $all->filter(fn ($row) => str_starts_with($row->at, $today))->count(),
            'week' => $week->count(),
            'voids' => $week->whereIn('event', [AuditEvent::Voided, AuditEvent::Rejected])->count(),
            'security' => $week->where('event', AuditEvent::Security)->count(),
            'approvals' => $week->where('event', AuditEvent::Approved)->count(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function modules(): array
    {
        return $this->all()->pluck('module')->unique()->sort()->values()->all();
    }

    /**
     * @return array<string, string> filter value => name ("system" for automatic entries)
     */
    public function userOptions(): array
    {
        return DB::table('users')->orderBy('name')->pluck('name', 'id')->all() + ['system' => 'System (automatic)'];
    }

    private function all(): Collection
    {
        $users = DB::table('users')->get(['id', 'name', 'role'])->keyBy('id');

        return DB::table('audit_logs')->orderByDesc('at')->orderByDesc('id')->get()
            ->map(function (object $row) use ($users) {
                $user = $row->user_id ? $users[$row->user_id] : null;

                return (object) [
                    'id' => $row->id,
                    'at' => UserService::time($row->at),
                    'user_id' => $row->user_id,
                    'user' => $user->name ?? 'System',
                    'role' => $user ? Role::from($user->role) : null,
                    'initials' => $user ? collect(explode(' ', $user->name))->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('') : 'SY',
                    'module' => $row->module,
                    'event' => AuditEvent::from($row->event),
                    'action' => $row->action,
                    'reference' => $row->reference,
                    'description' => $row->description,
                    'changes' => collect(json_decode($row->changes ?? '[]', true))->map(fn (array $change) => (object) $change),
                    'reason' => $row->reason,
                    'ip' => $row->ip,
                    'device' => $row->device,
                ];
            });
    }
}
