<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Quotation;
use App\Models\Vehicle;
use App\Services\ActivityLogService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class CustomerPortalController extends Controller
{
    use ApiResponseTrait;

    public function accessViaUuid(string $uuid): JsonResponse
    {
        $invoice = Invoice::where('public_uuid', $uuid)->first();
        if (! $invoice) {
            return $this->errorResponse('Invalid or expired secure portal link.', 404);
        }

        $customer = Customer::find($invoice->customer_id);
        if (! $customer) {
            return $this->errorResponse('Associated customer profile not found.', 404);
        }

        $token = $customer->createToken('customer-portal-access', ['customer-portal'], now()->addHour())->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
            ],
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'grand_total' => $invoice->grand_total,
                'due_amount' => $invoice->due_amount,
                'payment_status' => $invoice->payment_status,
                'job_card_id' => $invoice->job_card_id,
            ],
        ], 'Access granted via tokenized URL link.');
    }

    public function getRepairStatus(Request $request, int $jobCardId): JsonResponse
    {
        $jobCard = JobCard::where('customer_id', $request->user()->getAuthIdentifier())
            ->with(['vehicle', 'tasks', 'workflowHistories'])
            ->find($jobCardId);

        if (! $jobCard) {
            return $this->errorResponse('Job Card record not found.', 404);
        }

        return $this->successResponse([
            'job_card_id' => $jobCard->id,
            'service_status' => $jobCard->service_status,
            'vehicle' => $jobCard->vehicle
                ? $jobCard->vehicle->make . ' ' . $jobCard->vehicle->model . ' (' . $jobCard->vehicle->license_plate . ')'
                : null,
            'complaint' => $jobCard->complaint,
            'tasks' => $jobCard->tasks->map(fn ($task) => [
                'name' => $task->task_name,
                'status' => $task->status,
                'is_completed' => $task->status === 'completed',
            ]),
            'timeline' => $jobCard->workflowHistories->map(fn ($history) => [
                'stage' => $history->stage,
                'notes' => $history->notes,
                'timestamp' => $history->created_at?->toIso8601String(),
            ]),
        ], 'Live repair coordination status loaded.');
    }

    public function getQuotation(Request $request, int $quotationId): JsonResponse
    {
        $quotation = Quotation::query()
            ->select([
                'id', 'job_card_id', 'quotation_number', 'status', 'total_product_cost',
                'total_labor_cost', 'discount', 'tax', 'grand_total', 'created_at',
            ])
            ->whereHas('jobCard', fn ($query) => $query->where('customer_id', $request->user()->getAuthIdentifier()))
            ->with(['items' => fn ($query) => $query->select([
                'id', 'quotation_id', 'item_type', 'part_name_snapshot', 'service_name',
                'quantity', 'unit_price', 'discount', 'tax', 'labor_cost', 'status',
            ])])
            ->find($quotationId);

        if (! $quotation) {
            return $this->errorResponse('Quotation record not found.', 404);
        }

        return $this->successResponse([
            'id' => $quotation->id,
            'quotation_number' => $quotation->quotation_number,
            'status' => $quotation->status,
            'total_product_cost' => $quotation->total_product_cost,
            'total_labor_cost' => $quotation->total_labor_cost,
            'discount' => $quotation->discount,
            'tax' => $quotation->tax,
            'grand_total' => $quotation->grand_total,
            'created_at' => $quotation->created_at,
            'items' => $quotation->items->map(fn ($item) => [
                'id' => $item->id,
                'type' => $item->item_type,
                'name' => $item->part_name_snapshot ?: $item->service_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'tax' => $item->tax,
                'labor_cost' => $item->labor_cost,
                'status' => $item->status,
            ]),
        ], 'Quotation loaded successfully.');
    }

    public function approveQuotation(Request $request, int $quotationId): JsonResponse
    {
        $quotation = Quotation::query()
            ->whereHas('jobCard', fn ($query) => $query->where('customer_id', $request->user()->getAuthIdentifier()))
            ->with('items:id,quotation_id')
            ->find($quotationId);

        if (! $quotation) {
            return $this->errorResponse('Quotation record not found.', 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:approved,rejected,partially_approved',
            'approved_items' => 'sometimes|array|max:100',
            'approved_items.*' => 'integer',
            'notes' => 'nullable|string|max:2000',
        ]);

        $submittedItemIds = $validated['approved_items'] ?? [];
        $approvedItemIds = array_values(array_unique($submittedItemIds));
        if (count($approvedItemIds) !== count($submittedItemIds)
            || ($approvedItemIds && $quotation->items()->whereIn('id', $approvedItemIds)->count() !== count($approvedItemIds))) {
            return $this->errorResponse('One or more selected quotation items are invalid.', 422);
        }

        try {
            DB::transaction(function () use ($quotation, $validated, $approvedItemIds, $request) {
                $quotation->update(['status' => $validated['status']]);

                \App\Models\CustomerApproval::create([
                    'quotation_id' => $quotation->id,
                    'status' => $validated['status'],
                    'approved_by' => $request->user()->name,
                    'approved_items' => $approvedItemIds,
                    'signature_path' => null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                ActivityLogService::log(
                    module: 'Customer Portal',
                    action: 'customer_approval',
                    description: "Quotation #{$quotation->id} status updated to {$quotation->status} by {$request->user()->name} via portal.",
                    oldValues: ['status' => 'pending'],
                    newValues: ['status' => $quotation->status]
                );
            });

            return $this->successResponse(null, 'Quotation approvals submitted successfully.');
        } catch (Throwable $e) {
            report($e);

            return $this->errorResponse('Unable to submit the quotation approval right now.', 500);
        }
    }

    public function getVehicleHistory(Request $request, int $vehicleId): JsonResponse
    {
        $vehicle = Vehicle::where('customer_id', $request->user()->getAuthIdentifier())->findOrFail($vehicleId);

        $jobCards = JobCard::where('customer_id', $request->user()->getAuthIdentifier())
            ->where('vehicle_id', $vehicleId)
            ->with(['invoices', 'quotations'])
            ->orderByDesc('created_at')
            ->get();

        $timeline = [];
        foreach ($jobCards as $jobCard) {
            $timeline[] = [
                'type' => 'job_card',
                'title' => 'Job Card Created',
                'description' => "Complaint: {$jobCard->complaint}. Diagnosis: {$jobCard->diagnosis}.",
                'date' => $jobCard->created_at?->toDateString(),
                'mileage' => $jobCard->odometer_reading,
            ];

            foreach ($jobCard->quotations as $quotation) {
                $timeline[] = [
                    'type' => 'quotation',
                    'title' => "Quotation Sheet ({$quotation->quotation_number})",
                    'description' => "Total estimated cost BDT {$quotation->grand_total}. Status: {$quotation->status}.",
                    'date' => $quotation->created_at?->toDateString(),
                    'mileage' => null,
                ];
            }

            foreach ($jobCard->invoices as $invoice) {
                $timeline[] = [
                    'type' => 'invoice',
                    'title' => "Invoice Billed ({$invoice->invoice_number})",
                    'description' => "Grand Total BDT {$invoice->grand_total}. Payment: {$invoice->payment_status}.",
                    'date' => $invoice->created_at?->toDateString(),
                    'mileage' => null,
                ];
            }
        }

        return $this->successResponse([
            'vehicle' => $vehicle->make . ' ' . $vehicle->model . ' (' . $vehicle->license_plate . ')',
            'timeline' => $timeline,
        ], 'Vehicle lifecycle chronological timeline history loaded.');
    }
}
