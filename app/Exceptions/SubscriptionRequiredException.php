<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The company's trial or plan has ended (or a plan limit is reached).
 * API callers get HTTP 402 Payment Required.
 */
class SubscriptionRequiredException extends RuntimeException
{
    public function render(Request $request): ?JsonResponse
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiResponse::error($this->getMessage(), 402);
        }

        return null;
    }
}
