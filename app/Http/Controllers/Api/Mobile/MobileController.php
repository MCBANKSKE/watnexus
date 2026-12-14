<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Exceptions\SubscriptionRequiredException;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppPhoneNumber;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use RuntimeException;

/**
 * Base for the mobile app API: the signed-in company and JSON shapes the
 * app reads.
 */
abstract class MobileController extends Controller
{
    protected function company(Request $request): Company
    {
        return $request->attributes->get('company');
    }

    protected function page(Request $request): int
    {
        return max((int) $request->query('page', 1), 1);
    }

    /**
     * Run an action, turning user-facing failures into a 422 with the
     * message (an ended plan stays a 402).
     */
    protected function attempt(Closure $action, string $successMessage, int $status = 201): JsonResponse
    {
        try {
            return ApiResponse::data($action(), $successMessage, $status);
        } catch (SubscriptionRequiredException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    protected function paginated(LengthAwarePaginator $page, Closure $map, array $extra = []): JsonResponse
    {
        return ApiResponse::data(array_merge([
            'items' => $page->getCollection()->map($map)->values(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ], $extra));
    }

    // ------------------------------------------------------------------
    // JSON shapes
    // ------------------------------------------------------------------

    public static function user(User $user, ?Company $company = null): array
    {
        $role = $company ? $user->roleIn($company) : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role === 'admin' ? 'admin' : 'agent',
            'can_manage' => $role === 'admin' || ($user->is_superadmin && $role !== null),
        ];
    }

    public static function companySummary(Company $company): array
    {
        return ['id' => $company->id, 'name' => $company->name];
    }

    public static function number(WhatsAppPhoneNumber $number): array
    {
        return [
            'id' => $number->id,
            'phone_number' => $number->phone_number,
            'display_name' => $number->display_name,
            'label' => $number->display_name ?: $number->phone_number,
            'connected' => $number->status === 'connected',
            'is_default' => (bool) $number->is_default,
            'unread_chats' => (int) ($number->getAttribute('unread_chats') ?? 0),
        ];
    }

    public static function contact(?Contact $contact): ?array
    {
        if (! $contact) {
            return null;
        }

        return [
            'id' => $contact->id,
            'name' => $contact->name ?: ($contact->whatsapp_name ?: '+'.$contact->phone),
            'saved_name' => $contact->name,
            'whatsapp_name' => $contact->whatsapp_name,
            'phone' => '+'.$contact->phone,
            'email' => $contact->email,
            'status' => $contact->status,
            'blocked' => $contact->status === 'blocked',
        ];
    }

    public static function conversation(Conversation $conversation): array
    {
        $number = $conversation->whatsappPhoneNumber;

        return [
            'id' => $conversation->id,
            'status' => $conversation->status,
            'unread_count' => (int) $conversation->unread_count,
            'last_message' => $conversation->last_message,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'last_message_outbound' => $conversation->last_message_direction === 'outbound',
            'contact' => static::contact($conversation->contact),
            'number' => $number ? [
                'id' => $number->id,
                'label' => $number->display_name ?: $number->phone_number,
                'phone_number' => $number->phone_number,
            ] : null,
        ];
    }

    public static function message(Message $message): array
    {
        $outbound = $message->direction === 'outbound';
        $hasMedia = in_array($message->type, \App\Services\Messaging\MessageMediaService::MEDIA_TYPES, true)
            && app(\App\Services\Messaging\MessageMediaService::class)->hasMedia($message);

        return [
            'id' => $message->id,
            'direction' => $message->direction,
            'type' => $message->type,
            'body' => $message->body,
            'status' => $message->status,
            'media_filename' => $message->media_filename,
            'has_media' => $hasMedia,
            // Short-lived link the app can open or download without its token.
            'media_url' => $hasMedia ? \Illuminate\Support\Facades\URL::temporarySignedRoute('api.mobile.media', now()->addHours(6), ['message' => $message->id]) : null,
            'mime_type' => $hasMedia ? ($message->media_type ?: ($message->metadata['mime_type'] ?? null)) : null,
            'template' => $message->type === 'template' ? $message->messageTemplate?->name : null,
            'error' => $message->status === 'failed' ? ($message->error_message ?: 'Not delivered') : null,
            'sent_by' => $outbound ? $message->sentBy() : null,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    public static function campaign(Campaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'description' => $campaign->description,
            'status' => $campaign->status,
            'template' => $campaign->messageTemplate?->name,
            'number' => $campaign->whatsappPhoneNumber?->display_name ?: $campaign->whatsappPhoneNumber?->phone_number,
            'lists' => $campaign->relationLoaded('contactLists') ? $campaign->contactLists->pluck('name')->values() : [],
            'can_send' => $campaign->canBeSent(),
            'stats' => [
                'recipients' => (int) $campaign->total_recipients,
                'sent' => (int) $campaign->sent_count,
                'delivered' => (int) $campaign->delivered_count,
                'read' => (int) $campaign->read_count,
                'failed' => (int) $campaign->failed_count,
            ],
            'scheduled_at' => $campaign->scheduled_at?->toIso8601String(),
            'started_at' => $campaign->started_at?->toIso8601String(),
            'completed_at' => $campaign->completed_at?->toIso8601String(),
            'created_at' => $campaign->created_at?->toIso8601String(),
        ];
    }
}
