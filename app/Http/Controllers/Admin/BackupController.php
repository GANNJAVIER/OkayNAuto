<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BackupStatus;
use App\Http\Controllers\Controller;
use App\Services\Admin\BackupService;
use App\Support\SampleData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Database backups: back up now, schedule, download, restore (from a listed
 * backup or an uploaded file) and delete old backups.
 *
 * Phase 1: every action validates and checks its rules, then answers with
 * pending(). A restore always asks for the word RESTORE and a reason.
 * The page accepts ?preview=empty|error.
 */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index(Request $request): View
    {
        $preview = $request->query('preview');
        $all = $this->backups->backups();
        $weekStart = Carbon::parse(SampleData::TODAY)->subDays(6)->toDateString();

        return view('admin.backups.index', [
            'backups' => $preview === 'empty' ? collect() : $all,
            'latest' => $preview === 'empty' ? null : $all->firstWhere('is_latest', true),
            'recentFailures' => $preview === 'empty' ? collect() : $all
                ->where('status', BackupStatus::Failed)
                ->filter(fn ($backup) => substr($backup->created_at, 0, 10) >= $weekStart)
                ->values(),
            'schedule' => $this->backups->schedule(),
            'storage' => $this->backups->storage(),
            'restores' => $preview === 'empty' ? collect() : $this->backups->restores(),
            'loadError' => $preview === 'error',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        return $this->pending('admin.backups.index')
            ->with('success', 'Backup started. It takes about a minute and will appear in the list when it is done.');
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $request->validate([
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

        return $this->pending('admin.backups.index')->with('success', 'Backup schedule saved.');
    }

    public function download(int $backup): RedirectResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->status === BackupStatus::Failed) {
            return back()->with('error', "{$record->file} failed, so there is no file to download.");
        }

        return $this->pending('admin.backups.index');
    }

    public function restore(Request $request, int $backup): RedirectResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->status === BackupStatus::Failed) {
            return back()->with('error', "{$record->file} failed and cannot be restored.");
        }

        $request->validate($this->restoreRules('confirmation', 'reason'), $this->restoreMessages('confirmation'));

        return $this->pending('admin.backups.index')
            ->with('success', "Restoring {$record->file}. A safety copy of the current data is made first, and everyone is signed out until it finishes.");
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'backup_file' => ['required', 'file', 'extensions:dump,backup,sql', 'max:'.(BackupService::MAX_UPLOAD_MB * 1024)],
            ...$this->restoreRules('upload_confirmation', 'upload_reason'),
        ], [
            'backup_file.extensions' => 'Choose an OkayNAuto backup file (.dump, .backup or .sql).',
            ...$this->restoreMessages('upload_confirmation'),
        ], ['backup_file' => 'backup file', 'upload_reason' => 'reason']);

        return $this->pending('admin.backups.index')
            ->with('success', "Restoring {$request->file('backup_file')->getClientOriginalName()}. A safety copy of the current data is made first.");
    }

    public function destroy(int $backup): RedirectResponse
    {
        $record = $this->findOrFail($backup);

        if ($record->is_latest) {
            return back()->with('error', "{$record->file} is the newest good backup and cannot be deleted.");
        }

        return $this->pending('admin.backups.index')->with('success', "{$record->file} deleted.");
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
