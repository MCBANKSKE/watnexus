<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\MessageStatusService;
use App\Services\Messaging\TemplateComponentBuilder;
use App\Services\WhatsApp\Messaging\SendMediaMessageService;
use App\Services\WhatsApp\Messaging\SendTemplateMessageService;
use App\Services\WhatsApp\Messaging\SendTextMessageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use InvalidArgumentException;
use Throwable;

class SendWhatsAppMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $timeout = 30;

    /**
     * @var array<int, int> Backoff in seconds per retry.
     */
    public array $backoff = [15, 60, 300];

    /**
     * Meta error codes that are worth retrying (throttling / transient).
     *
     * @var list<int>
     */
    protected const RETRYABLE_META_CODES = [1, 2, 4, 17, 341, 80007, 130429, 131000, 131016, 131048, 131056, 133004];

    public function __construct(
        public Message $message,
        public WhatsAppPhoneNumber $phoneNumber
    ) {}

    /**
     * Deliver the message via WhatsApp.
     */
    public function handle(
        SendTextMessageService $sendText,
        SendTemplateMessageService $sendTemplate,
        SendMediaMessageService $sendMedia,
        MessageStatusService $statuses,
        TemplateComponentBuilder $builder,
    ): void {
        $message = $this->message->fresh();

        if (! $message || in_array($message->status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        $message->updateQuietly(['status' => 'sending']);

        try {
            $result = $this->deliver($message, $sendText, $sendTemplate, $sendMedia, $builder);

            $statuses->applyStatus(
                $message,
                'sent',
                $result['messages'][0]['id'] ?? null,
                null,
                null,
                ['source' => 'api_response']
            );
        } catch (Throwable $e) {
            $finalAttempt = $this->attempts() >= $this->tries;

            if (! $this->isRetryable($e) || $finalAttempt) {
                $statuses->applyStatus(
                    $message,
                    'failed',
                    null,
                    (string) $e->getCode(),
                    mb_substr($e->getMessage(), 0, 1000),
                    ['source' => 'send_job', 'attempts' => $this->attempts()]
                );

                return;
            }

            $message->updateQuietly([
                'status' => 'queued',
                'error_code' => (string) $e->getCode(),
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }

    /**
     * Network errors and Meta throttling are retried; validation errors
     * (bad number, template mismatch, 24h window closed...) are not.
     */
    protected function isRetryable(Throwable $e): bool
    {
        if ($e instanceof InvalidArgumentException) {
            return false;
        }

        $code = (int) $e->getCode();

        return $code === 0 || in_array($code, self::RETRYABLE_META_CODES, true);
    }

    /**
     * Route the send to the correct transport service.
     *
     * @return array<string, mixed>
     */
    protected function deliver(
        Message $message,
        SendTextMessageService $sendText,
        SendTemplateMessageService $sendTemplate,
        SendMediaMessageService $sendMedia,
        TemplateComponentBuilder $builder,
    ): array {
        $to = $message->contact()->withoutGlobalScopes()->value('phone');

        if (! $to) {
            throw new InvalidArgumentException('Cannot resolve a recipient phone number for the message.');
        }

        if ($message->type === 'template') {
            $template = $message->messageTemplate()->withoutGlobalScopes()->first();
            $name = $template?->name ?? ($message->metadata['template_name'] ?? null);

            if (! $name) {
                throw new InvalidArgumentException('Template message has no template.');
            }

            $components = $message->metadata['template_components']
                ?? ($template ? $builder->build($template) : []);

            return $sendTemplate->handle(
                $this->phoneNumber,
                $to,
                $name,
                $template?->language ?? ($message->metadata['template_language'] ?? 'en'),
                $components
            );
        }

        if (in_array($message->type, ['image', 'video', 'audio', 'document', 'sticker'], true)) {
            $mediaId = $message->metadata['media_id'] ?? $message->media_url;

            if (! $mediaId) {
                throw new InvalidArgumentException('Media message is missing the uploaded media ID.');
            }

            $options = [];
            if ($message->body && in_array($message->type, ['image', 'video', 'document'], true)) {
                $options['caption'] = $message->body;
            }
            if ($message->type === 'document' && $message->media_filename) {
                $options['filename'] = $message->media_filename;
            }

            return $sendMedia->handle($this->phoneNumber, $to, $mediaId, $message->type, $options);
        }

        // Interactive messages (e.g. asking the customer to allow calls).
        if ($message->type === 'interactive' && ! empty($message->metadata['interactive'])) {
            return $sendText->interactive($this->phoneNumber, $to, $message->metadata['interactive']);
        }

        return $sendText->handle(
            $this->phoneNumber,
            $to,
            (string) $message->body,
            (bool) ($message->metadata['preview_url'] ?? false)
        );
    }
}
