<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Payment;
use App\Services\DisputeService;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin() && ! $user->isFinanceAdmin()) {
            abort(403, 'Platform administrators cannot view payment records.');
        }

        $payments = Payment::query()
            ->with(['refunds', 'disputes'])
            ->when(! $user->isFinanceAdmin(), function ($query) use ($user) {
                $query->whereHas('assignment', function ($assignment) use ($user) {
                    $assignment->where('assignee_user_id', $user->id)
                        ->orWhereIn('payee_organization_id', $user->managedOrganizationIds())
                        ->orWhereHas('project', function ($project) use ($user) {
                            $project->where('owner_user_id', $user->id)
                                ->orWhereIn('organization_id', $user->managedOrganizationIds());
                        });
                });
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return response()->json([
            'data' => $payments->getCollection()->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'status' => $payment->status->value,
                'amount_paise' => $payment->amount_paise,
                'commission_paise' => $user->isFinanceAdmin() || $payment->payer_user_id === $user->id
                    ? $payment->commission_paise
                    : null,
                'refunded_paise' => $payment->refunded_paise,
                'currency' => $payment->currency,
                'label' => $payment->label,
                'assignment_id' => $payment->assignment_id,
                'refunds' => $payment->refunds->map(fn ($refund) => [
                    'id' => $refund->id,
                    'status' => $refund->status,
                    'amount_paise' => $refund->amount_paise,
                ]),
                'disputes' => $payment->disputes->map(fn ($dispute) => [
                    'id' => $dispute->id,
                    'status' => $dispute->status,
                    'outcome' => $dispute->outcome,
                ]),
            ]),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
            ],
            'message' => null,
        ]);
    }

    public function show(Payment $payment): JsonResponse
    {
        $this->authorize('view', $payment);

        return response()->json([
            'data' => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'status' => $payment->status->value,
                'amount_paise' => $payment->amount_paise,
                'currency' => $payment->currency,
                'label' => $payment->label,
                'assignment_id' => $payment->assignment_id,
            ],
            'message' => null,
        ]);
    }

    public function refund(Request $request, Payment $payment, RefundService $refunds): JsonResponse
    {
        $data = $request->validate([
            'amount_paise' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);
        $refund = $refunds->simulate($payment, $request->user(), (int) $data['amount_paise'], $data['idempotency_key']);

        return response()->json([
            'data' => [
                'id' => $refund->id,
                'status' => $refund->status,
                'amount_paise' => $refund->amount_paise,
                'label' => $refund->label,
            ],
            'message' => 'Simulated refund recorded.',
        ], 201);
    }

    public function dispute(Request $request, Payment $payment, DisputeService $disputes): JsonResponse
    {
        $dispute = $disputes->open($payment, $request->user());

        return response()->json([
            'data' => ['id' => $dispute->id, 'status' => $dispute->status, 'label' => $dispute->label],
            'message' => 'Simulated dispute opened.',
        ], 201);
    }

    public function resolveDispute(Request $request, Dispute $dispute, DisputeService $disputes): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:won,lost']]);
        $resolved = $disputes->resolve($dispute, $request->user(), $data['outcome']);

        return response()->json([
            'data' => ['id' => $resolved->id, 'status' => $resolved->status, 'outcome' => $resolved->outcome],
            'message' => 'Simulated dispute outcome recorded.',
        ]);
    }

    public function markCaptured(Payment $payment): JsonResponse
    {
        abort(403, 'A payment cannot be marked captured from the browser.');
    }
}
