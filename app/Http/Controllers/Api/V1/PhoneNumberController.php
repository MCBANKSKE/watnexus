<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\WhatsAppPhoneNumber;
use App\Support\ApiResponse;

class PhoneNumberController extends ApiController
{
    /**
     * List the company's WhatsApp sender numbers.
     */
    public function index()
    {
        return ApiResponse::data(
            WhatsAppPhoneNumber::query()
                ->orderByDesc('is_default')
                ->get()
                ->map(fn (WhatsAppPhoneNumber $n) => [
                    'id' => $n->id,
                    'phone_number_id' => $n->phone_number_id,
                    'phone_number' => $n->phone_number,
                    'display_name' => $n->display_name,
                    'status' => $n->status,
                    'is_default' => $n->is_default,
                    'quality_rating' => $n->quality_rating,
                    'messaging_limit' => $n->messaging_limit,
                ])
        );
    }
}
