<?php

namespace App\Actions\Files;

use App\Models\Attachment;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreAttachment
{
    /**
     * Store an upload under a random private name. The file starts in
     * quarantine and is only marked clean after its content passes checks.
     */
    public function handle(User $actor, Workspace $workspace, UploadedFile $file): Attachment
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = config('starter.uploads.allowed');
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: 'application/octet-stream';

        if (! isset($allowed[$extension]) || ! in_array($detected, $allowed[$extension], true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not allowed.']);
        }

        if ($this->looksExecutable($file->getRealPath())) {
            throw ValidationException::withMessages(['file' => 'This file contains content that is not allowed.']);
        }

        $path = 'workspaces/'.$workspace->getKey().'/'.Str::uuid()->toString();
        $stored = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        if ($stored === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be saved. Try again.']);
        }

        try {
            return DB::transaction(function () use ($actor, $workspace, $file, $path, $detected) {
                $attachment = Attachment::query()->create([
                    'workspace_id' => $workspace->getKey(),
                    'uploaded_by' => $actor->getKey(),
                    'disk_path' => $path,
                    'original_name' => $this->safeName($file->getClientOriginalName()),
                    'mime_type' => $detected,
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'state' => 'quarantined',
                ]);

                // Synchronous checks passed above; release from quarantine.
                $attachment->forceFill(['state' => 'clean'])->save();

                ActivityLogger::record($workspace, $actor, 'file.uploaded', $attachment, ['name' => $attachment->original_name, 'size' => $attachment->size]);

                return $attachment;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    private function looksExecutable(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        return (bool) preg_match('/<\?php|<script\b|<html\b|<svg\b|<!doctype html/i', $head);
    }

    private function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1f\x7f\/\\\\]+/u', '', $name) ?: 'file';

        return Str::limit($name, 180, '');
    }
}
