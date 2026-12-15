<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Admin\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Database backups: back up now, schedule, download, restore (from a listed
 * backup or an uploaded file) and delete old backups.
 *
 * Backups are pg_dump files and restores run pg_restore (BackupService). A
 * restore always asks for the word RESTORE and a reason, and makes a safety
 * copy of the current data first. The page accepts ?preview=empty|error.
 */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index(Request $request): View
    {
        $preview = $request->query('preview');
        $all = $this->backups->backups();
        $weekStart = today()->subDays(6)->toDateString();

        return view('admin.backups.index', [
            'backups' => $preview === 'empty' ? collect() : $all,
            'latest' => $preview === 'empty' ? null : $all->firstWhere('is_latest', true),
            'recentFailures' => $preview === 'empty' ? collect() : $all
                ->where('status', BackupStatus::Failed)
                ->filter(fn ($backup) => substr($backup->created_at, 0, 10) >= $weekStart)
                ->values(),
            'schedule' => $this->backups->schedule(),
            'storage' => $this->backups->storage(),
            'restores' => $restores = $preview === 'empty' ? collect() : $this->backups->restores(),
            'backupPage' => Pages::of($preview === 'empty' ? collect() : $all, 10, 'backups', 'backup-list'),
            'restorePage' => Pages::of($restores, 10, 'restores', 'restore-history'),
            'replication' => $this->backups->replication(),
            'loadError' => $preview === 'error',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);
        $backup = $this->backups->backUp(BackupType::Manual, $data['note'] ?? null);

        return $backup->status === BackupStatus::Failed
            ? to_route('admin.backups.index')->with('error', "The backup failed: {$backup->error}")
            : to_route('admin.backups.index')->with('success', "Backed up to {$backup->file} ({$backup->size_mb} MB).");
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'time' => ['required_if:enabled,1', 'nullable', 'date_format:H:i'],
            'keep' => ['required_if:enabled,1', 'nullable', 'integer', 'between:3,90'],
            'location' => ['required', 'string', 'max:200'],
            'copy_to_usb' => ['boolean'],
            'usb_location' => ['required_if:copy_to_usb,1', 'nullable', 'string', 'max:200'],
        ], [
            'time.required_if' => 'Choose the time of the daily backup.',
            'keep.required_if' => 'Choose how many backups to keep.',
            'usb_location.required_if' => 'Enter the USB drive folder, or turn off the USB copy.',
        ], ['keep' => 'backups to keep', 'location' => 'backup folder', 'usb_location' => 'USB folder']);

        $this->backups->saveSchedule([
            'enabled' => $request->boolean('enabled'), 'time' => $data['time'] ?? null,
            'keep' => isset($data['keep']) ? (int) $data['keep'] : null, 'location' => $data['location'],
            'copy_to_usb' => $request->boolean('copy_to_usb'), 'usb_location' => $data['usb_location'] ?? null,
        ]);

        return to_route('admin.backups.index')->with('success', 'Backup schedule saved.');
    }

    public function download(int $backup): RedirectResponse|BinaryFileResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->status === BackupStatus::Failed) {
            return back()->with('error', "{$record->file} failed, so there is no file to download.");
        }
        if (! is_file($record->path)) {
            return back()->with('error', "{$record->file} is no longer in {$record->folder}.");
        }

        return response()->download($record->path, $record->file, ['Content-Type' => 'application/octet-stream']);
    }

    public function restore(Request $request, int $backup): RedirectResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->status === BackupStatus::Failed) {
            return back()->with('error', "{$record->file} failed and cannot be restored.");
        }

        $data = $request->validate($this->restoreRules('confirmation', 'reason'), $this->restoreMessages('confirmation'));

        return $this->restored($this->backups->restore($record->id, $data['reason']));
    }

    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'backup_file' => ['required', 'file', 'extensions:dump,backup', 'max:'.(BackupService::MAX_UPLOAD_MB * 1024)],
            ...$this->restoreRules('upload_confirmation', 'upload_reason'),
        ], [
            'backup_file.extensions' => 'Choose an OkayNAuto backup file (.dump or .backup).',
            ...$this->restoreMessages('upload_confirmation'),
        ], ['backup_file' => 'backup file', 'upload_reason' => 'reason']);

        return $this->restored($this->backups->restoreUpload($request->file('backup_file'), $data['upload_reason']));
    }

    public function destroy(int $backup): RedirectResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->is_latest) {
            return back()->with('error', "{$record->file} is the newest good backup and cannot be deleted.");
        }
        $this->backups->delete($record->id);

        return to_route('admin.backups.index')->with('success', "{$record->file} deleted.");
    }

    private function restored(object $restore): RedirectResponse
    {
        return $restore->status === BackupStatus::Failed
            ? to_route('admin.backups.index')->with('error', "The restore of {$restore->file} failed and nothing was changed: {$restore->error}")
            : to_route('admin.backups.index')->with('success', "Restored {$restore->file}. The data from before the restore is kept in {$restore->safety}.");
    }

    private function findOrFail(int $id): object
    {
        return $this->backups->find($id) ?? abort(404, 'Backup not found.');
    }

    /**
     * @return array<string, mixed>
     */
    private function restoreRules(string $phraseField, string $reasonField): array
    {
        return [
            $phraseField => ['required', 'in:'.BackupService::RESTORE_PHRASE],
            $reasonField => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function restoreMessages(string $phraseField): array
    {
        $message = 'Type '.BackupService::RESTORE_PHRASE.' in capital letters to confirm the restore.';

        return ["$phraseField.required" => $message, "$phraseField.in" => $message];
    }
}
