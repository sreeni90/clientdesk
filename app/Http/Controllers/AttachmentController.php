<?php

namespace App\Http\Controllers;

use App\Actions\Files\StoreAttachment;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $this->authorize('view', $current->workspace);

        return view('files.index', [
            'workspace' => $current->workspace,
            'attachments' => $current->workspace->attachments()->with('uploader')->latest('id')->paginate(25),
            'maxKilobytes' => (int) config('starter.uploads.max_kilobytes'),
            'extensions' => array_keys(config('starter.uploads.allowed')),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, StoreAttachment $store): RedirectResponse
    {
        $this->authorize('uploadFiles', $current->workspace);
        $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('starter.uploads.max_kilobytes'), 'extensions:'.implode(',', array_keys(config('starter.uploads.allowed')))],
        ]);

        $store->handle($request->user(), $current->workspace, $request->file('file'));

        return redirect()->route('files.index', $current->workspace->slug)->with('status', 'File uploaded.')->setStatusCode(303);
    }

    /** Files are only served through their parent record, after a policy check. */
    public function download(CurrentWorkspace $current, string $attachment): StreamedResponse
    {
        $record = $current->workspace->attachments()->whereKey($attachment)->firstOrFail();
        $this->authorize('view', $record);

        abort_unless(Storage::disk('local')->exists($record->disk_path), 404);

        return Storage::disk('local')->download($record->disk_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroy(Request $request, CurrentWorkspace $current, string $attachment): RedirectResponse
    {
        $record = $current->workspace->attachments()->whereKey($attachment)->firstOrFail();
        $this->authorize('delete', $record);

        $path = $record->disk_path;
        $record->delete();
        Storage::disk('local')->delete($path);
        ActivityLogger::record($current->workspace, $request->user(), 'file.deleted', null, ['name' => $record->original_name]);

        return redirect()->route('files.index', $current->workspace->slug)->with('status', 'File deleted.')->setStatusCode(303);
    }
}
