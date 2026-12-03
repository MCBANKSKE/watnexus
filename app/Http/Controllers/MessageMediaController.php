<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Services\Messaging\MessageMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Serve a conversation attachment to signed-in users of the company that
 * owns it (the CompanyScope hides other companies' messages).
 */
class MessageMediaController extends Controller
{
    public function show(Request $request, int $message, MessageMediaService $media)
    {
        $record = Message::query()->findOrFail($message);

        abort_unless($request->user()->isSuperAdmin() || $record->company_id === $request->user()->activeCompany()?->id, 404);

        if (! $media->hasMedia($record)) {
            abort(404);
        }

        try {
            $path = $media->localPath($record);
        } catch (Throwable $e) {
            Log::info('Attachment unavailable', ['message' => $record->id, 'error' => $e->getMessage()]);
            abort(410, $e->getMessage());
        }

        if (! $path) {
            // Sent through the API with a public link.
            return $record->media_url ? redirect()->away($record->media_url) : abort(404);
        }

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk(MessageMediaService::DISK)->response($path, $media->filename($record), [
            'Content-Type' => $media->mimeType($record) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            // Never let an uploaded file run scripts in our origin.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $disposition);
    }
}
