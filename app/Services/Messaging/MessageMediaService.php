<?php

namespace App\Services\Messaging;

use App\Models\Message;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Media\DownloadMediaService;
use App\Services\WhatsApp\Media\UploadMediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Attachments in conversations.
 *
 * - Inbound media only comes with a Meta media ID; it is downloaded with
 *   the account's token the first time someone opens it and cached on
 *   the private disk (Meta keeps media for a limited time).
 * - Outbound files uploaded in the inbox are stored privately, uploaded
 *   to Meta for a media ID and then sent.
 */
class MessageMediaService
{
    public const DISK = 'local';

    /**
     * WhatsApp's accepted types and size limits (bytes).
     *
     * @var array<string, array{mimes: list<string>, max: int}>
     */
    public const LIMITS = [
        'image' => ['mimes' => ['image/jpeg', 'image/png'], 'max' => 5 * 1024 * 1024],
        'video' => ['mimes' => ['video/mp4', 'video/3gpp'], 'max' => 16 * 1024 * 1024],
        'audio' => ['mimes' => ['audio/aac', 'audio/mp4', 'audio/mpeg', 'audio/amr', 'audio/ogg', 'audio/x-m4a'], 'max' => 16 * 1024 * 1024],
        'sticker' => ['mimes' => ['image/webp'], 'max' => 500 * 1024],
        'document' => ['mimes' => [], 'max' => 16 * 1024 * 1024],
    ];

    public const MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    public function __construct(
        protected DownloadMediaService $download,
        protected UploadMediaService $upload,
    ) {}

    public function hasMedia(Message $message): bool
    {
        return in_array($message->type, self::MEDIA_TYPES, true)
            && ($this->mediaId($message) || $message->media_url || ($message->metadata['local_media_path'] ?? null));
    }

    public function mediaId(Message $message): ?string
    {
        return $message->metadata[$message->type]['id'] ?? $message->metadata['media_id'] ?? null;
    }

    public function mimeType(Message $message): ?string
    {
        return $message->metadata['mime_type']
            ?? $message->metadata[$message->type]['mime_type']
            ?? $message->media_type;
    }

    public function filename(Message $message): string
    {
        $name = $message->media_filename ?: ($message->metadata[$message->type]['filename'] ?? null);

        if ($name) {
            return $name;
        }

        $extension = $this->extensionFor($this->mimeType($message));

        return $message->type.'-'.$message->id.($extension ? '.'.$extension : '');
    }

    /**
     * Path of the file on the private disk, downloading it from Meta if
     * needed. Returns null when the media only exists at an external link.
     */
    public function localPath(Message $message): ?string
    {
        $cached = $message->metadata['local_media_path'] ?? null;

        if ($cached && Storage::disk(self::DISK)->exists($cached)) {
            return $cached;
        }

        $mediaId = $this->mediaId($message);

        if (! $mediaId) {
            return null;
        }

        $account = WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
            ->find($message->whatsapp_phone_number_id)
            ?->whatsappAccount()->withoutGlobalScopes()->first();

        if (! $account?->access_token) {
            throw new RuntimeException('The WhatsApp account for this message is not connected.');
        }

        $media = $this->download->handle($account, $mediaId, true);

        if (empty($media['content'])) {
            throw new RuntimeException('WhatsApp no longer has this file (media is only kept for a limited time).');
        }

        $mime = $media['mime_type'] ?? $this->mimeType($message);
        $path = $this->path($message->company_id, 'inbound', $message->id.'.'.($this->extensionFor($mime) ?: 'bin'));

        Storage::disk(self::DISK)->put($path, $media['content']);

        $message->forceFill(['metadata' => array_merge($message->metadata ?? [], [
            'local_media_path' => $path,
            'mime_type' => $mime,
        ])])->saveQuietly();

        return $path;
    }

    /**
     * Store an uploaded file, upload it to Meta and return message attributes.
     *
     * @return array<string, mixed>
     */
    public function prepareOutbound(WhatsAppPhoneNumber $sender, UploadedFile $file, ?string $caption): array
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $type = $this->typeForMime($mime);
        $limit = self::LIMITS[$type]['max'];

        if ($file->getSize() > $limit) {
            throw new RuntimeException(sprintf('WhatsApp allows %s files up to %s MB.', $type, round($limit / 1024 / 1024, 1)));
        }

        $original = Str::limit($file->getClientOriginalName() ?: 'file', 200, '');
        $path = $file->storeAs(
            $this->path($sender->company_id, 'outbound', ''),
            Str::uuid().'.'.($file->getClientOriginalExtension() ?: $this->extensionFor($mime) ?: 'bin'),
            self::DISK
        );

        $uploaded = $this->upload->handle($sender, Storage::disk(self::DISK)->path($path), $mime, $original);

        if (empty($uploaded['id'])) {
            throw new RuntimeException('WhatsApp did not accept the file.');
        }

        return [
            'type' => $type,
            // Audio and stickers cannot carry a caption on WhatsApp.
            'body' => in_array($type, ['image', 'video', 'document'], true) ? ($caption ?: null) : null,
            'media_type' => $mime,
            'media_filename' => $type === 'document' ? $original : null,
            'metadata' => [
                'media_id' => $uploaded['id'],
                'mime_type' => $mime,
                'local_media_path' => $path,
                'original_filename' => $original,
            ],
        ];
    }

    public function typeForMime(string $mime): string
    {
        foreach (self::LIMITS as $type => $rule) {
            if (in_array($mime, $rule['mimes'], true)) {
                return $type;
            }
        }

        return 'document';
    }

    protected function path(int $companyId, string $direction, string $file): string
    {
        return trim("whatsapp-media/{$companyId}/{$direction}/{$file}", '/');
    }

    protected function extensionFor(?string $mime): ?string
    {
        return [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
            'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr', 'audio/x-m4a' => 'm4a',
            'application/pdf' => 'pdf', 'text/plain' => 'txt',
            'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt', 'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        ][strtolower(strtok((string) $mime, ';'))] ?? null;
    }
}
