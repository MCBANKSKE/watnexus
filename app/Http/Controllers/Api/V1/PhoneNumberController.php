<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\OutboundMessageService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PhoneNumberController extends ApiController
{
    /**
     * List the company's WhatsApp sender numbers. "sends_by_default" marks
     * the number this API key sends from when a request names no
     * phone_number_id (the key's own "Send from" number, else the company's
     * default sender).
     */
    public function index(Request $request, OutboundMessageService $outbound)
    {
        try {
            $defaultId = $outbound->resolveSender($this->company($request), null, $this->apiKey($request))->id;
        } catch (RuntimeException) {
            $defaultId = null;
        }

        return ApiResponse::data(
            WhatsAppPhoneNumber::query()
                ->with('whatsappAccount:id,name,business_account_id')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get()
                ->map(fn (WhatsAppPhoneNumber $n) => [
                    'id' => $n->id,
                    'phone_number_id' => $n->phone_number_id,
                    'phone_number' => $n->phone_number,
                    'display_name' => $n->display_name,
                    'status' => $n->status,
                    'is_default' => $n->is_default,
                    'sends_by_default' => $n->id === $defaultId,
                    // Numbers on the same business account share templates.
                    'business_account' => $n->whatsappAccount ? [
                        'id' => $n->whatsappAccount->id,
                        'business_account_id' => $n->whatsappAccount->business_account_id,
                        'name' => $n->whatsappAccount->name,
                    ] : null,
                    'quality_rating' => $n->quality_rating,
                    'messaging_limit' => $n->messaging_limit,
                ])
        );
    }
}
