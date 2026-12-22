<?php

namespace App\Http\Controllers;

use App\Support\ActivityLogger;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $this->authorize('viewActivity', $current->workspace);

        return view('activity.index', [
            'workspace' => $current->workspace,
            'entries' => $current->workspace->activityLogs()->with('actor')->latest('id')->paginate(25),
        ]);
    }

    public function export(Request $request, CurrentWorkspace $current): StreamedResponse
    {
        $workspace = $current->workspace;
        $this->authorize('export', $workspace);

        ActivityLogger::record($workspace, $request->user(), 'activity.exported');

        $rows = $workspace->activityLogs()->with('actor')->orderBy('id')->lazy()->map(fn ($entry) => [
            $entry->created_at?->toIso8601String(),
            $entry->actor?->name,
            $entry->event,
            $entry->subject_type,
            $entry->subject_id,
            $entry->metadata ? json_encode($entry->metadata) : '',
        ]);

        $filename = $workspace->slug.'-activity-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(['time_utc', 'actor', 'event', 'subject_type', 'subject_id', 'details'], $rows));
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
