<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\PortalAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CustomerPortalAnalyticsController extends Controller
{
    protected PortalAnalyticsService $analyticsService;

    public function __construct(PortalAnalyticsService $analyticsService)
    {
        $this->analyticsService = $analyticsService;
    }

    public function logEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'event_type' => 'required|string|in:quotation_view,item_expansion,approval_start,approval_cancel,approval_complete,payment_attempt,payment_failure,payment_success',
            'metadata' => 'sometimes|array|max:20',
        ]);

        $uuid = $validated['uuid'];
        if (! Invoice::where('public_uuid', $uuid)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Portal session not found.',
            ], 404);
        }

        $metadata = collect($validated['metadata'] ?? [])
            ->filter(fn ($value) => is_scalar($value))
            ->map(fn ($value) => is_string($value) ? substr($value, 0, 255) : $value)
            ->all();

        $log = $this->analyticsService->logEvent($uuid, $validated['event_type'], $metadata);

        return response()->json([
            'success' => true,
            'data' => $log,
            'message' => 'Portal engagement event recorded successfully.',
        ]);
    }

    public function getAnalyticsSummary(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole('Super Admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Super Admin role required.',
            ], 403);
        }

        $summary = $this->analyticsService->getGlobalStats();

        return response()->json([
            'success' => true,
            'data' => $summary,
            'message' => 'Global customer portal analytics retrieved successfully.',
        ]);
    }
}
