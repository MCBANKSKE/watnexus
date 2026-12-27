<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingService;
use App\Services\Billing\MpesaClient;
use App\Services\Billing\PostNexusPaybillForwarder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Safaricom Daraja callbacks. The URLs carry a secret token (Safaricom
 * doesn't sign callbacks) and avoid the words Safaricom rejects in
 * callback URLs.
 */
class MpesaCallbackController extends Controller
{
    public function __construct(protected BillingService $billing, protected PostNexusPaybillForwarder $postnexus) {}

    /** STK Push result. */
    public function stk(Request $request, string $token): JsonResponse
    {
        $this->authorizeToken($token);

        try {
            $this->billing->handleStkCallback($request->all());
        } catch (Throwable $e) {
            Log::error('M-Pesa STK callback failed', ['error' => $e->getMessage()]);
        }

        return $this->accepted();
    }

    /** C2B validation: only accept known account numbers. */
    public function validatePaybill(Request $request, string $token): JsonResponse
    {
        $this->authorizeToken($token);

        // PostNexus plan payments: accept them only while they can be passed on.
        if ($this->postnexus->isPostNexusAccount($request->input('BillRefNumber'))) {
            return $this->postnexus->enabled()
                ? $this->accepted()
                : response()->json(['ResultCode' => 'C2B00012', 'ResultDesc' => 'Rejected']);
        }

        if (! $this->billing->validatePaybill($request->all())) {
            return response()->json(['ResultCode' => 'C2B00012', 'ResultDesc' => 'Rejected']);
        }

        return $this->accepted();
    }

    /** C2B confirmation: money received on the Paybill. */
    public function confirmPaybill(Request $request, string $token): JsonResponse
    {
        $this->authorizeToken($token);

        // PostNexus plan payments go to PostNexus and are not recorded in WatNexus.
        if ($this->postnexus->isPostNexusAccount($request->input('BillRefNumber'))) {
            try {
                $this->postnexus->forward($request->all());
            } catch (Throwable $e) {
                Log::error('PostNexus PayBill forward failed', ['error' => $e->getMessage(), 'payload' => $request->all()]);
            }

            return $this->accepted();
        }

        try {
            $this->billing->handlePaybill($request->all());
        } catch (Throwable $e) {
            Log::error('M-Pesa Paybill confirmation failed', ['error' => $e->getMessage(), 'receipt' => $request->input('TransID')]);
        }

        return $this->accepted();
    }

    protected function authorizeToken(string $token): void
    {
        abort_unless(hash_equals(MpesaClient::callbackToken(), $token), 404);
    }

    protected function accepted(): JsonResponse
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
