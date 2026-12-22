<?php

namespace App\Services;

use App\Enums\LedgerAccount;
use App\Enums\PaymentStatus;
use App\Exceptions\ConflictException;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\PaymentAuditLog;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DisputeService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PaymentStateService $states,
    ) {}

    public function open(Payment $payment, User $actor): Dispute
    {
        PaymentAdapterGuard::assertUsable();

        $assignment = $payment->assignment;
        $allowed = $actor->id === $assignment->assignee_user_id
            || $actor->managesProject($assignment->project)
            || $actor->managesOrganization($assignment->payeeOrganization)
            || $actor->isFinanceAdmin();

        if (! $allowed) {
            throw new ConflictException('You cannot open a dispute for this payment.');
        }

        return DB::transaction(function () use ($payment, $actor) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PaymentStatus::Captured, PaymentStatus::PartiallyRefunded], true)) {
                throw new ConflictException('This payment cannot be disputed.');
            }

            if ($locked->disputes()->where('status', 'open')->exists()) {
                throw new ConflictException('This payment already has an open dispute.');
            }

            $amount = $locked->amount_paise - $locked->refunded_paise;
            $dispute = Dispute::query()->create([
                'reference' => 'SIM-DISPUTE-'.Str::upper((string) Str::ulid()),
                'assignment_id' => $locked->assignment_id,
                'payment_id' => $locked->id,
                'amount_paise' => $amount,
                'currency' => 'INR',
                'status' => 'open',
                'label' => 'SIMULATED',
                'opened_by' => $actor->id,
            ]);
            $this->ledger->postDisputeHold($locked, $amount);
            $this->states->transition($locked, PaymentStatus::Disputed, $actor);
            $this->audit($actor, $dispute, 'dispute_opened', null, 'open');

            return $dispute;
        });
    }

    public function resolve(Dispute $dispute, User $actor, string $outcome): Dispute
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can record a dispute outcome.');
        }

        if (! in_array($outcome, ['won', 'lost'], true)) {
            throw new ConflictException('That dispute outcome is not recognized.');
        }

        return DB::transaction(function () use ($dispute, $actor, $outcome) {
            $locked = Dispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                if ($locked->outcome === 'refund_settled') {
                    return $locked;
                }

                throw new ConflictException('This dispute is already resolved.');
            }

            $payment = Payment::query()->whereKey($locked->payment_id)->lockForUpdate()->firstOrFail();

            if ($outcome === 'won') {
                $remainingWithhold = $this->ledger->accountBalance($payment, LedgerAccount::DisputeClearing);

                if ($remainingWithhold < 1) {
                    throw new ConflictException('This dispute has no remaining withhold to restore.');
                }

                $this->ledger->postDisputeWon($payment, $remainingWithhold);

                if ($payment->status === PaymentStatus::Disputed) {
                    $restored = $payment->refunded_paise > 0
                        ? PaymentStatus::PartiallyRefunded
                        : PaymentStatus::Captured;
                    $this->states->transition($payment, $restored, $actor);
                }
            }

            $locked->update(['status' => 'resolved', 'outcome' => $outcome]);
            $this->audit($actor, $locked, 'dispute_'.$outcome, 'open', 'resolved');

            return $locked->refresh();
        });
    }

    public function settleOpenDisputeAfterRefund(Payment $payment, User $actor, bool $fullyRefunded): void
    {
        if (! $fullyRefunded) {
            return;
        }

        $openDispute = Dispute::query()
            ->where('payment_id', $payment->id)
            ->where('status', 'open')
            ->lockForUpdate()
            ->latest('id')
            ->first();

        if ($openDispute === null) {
            return;
        }

        $openDispute->update(['status' => 'resolved', 'outcome' => 'refund_settled']);
        $this->audit($actor, $openDispute, 'dispute_refund_settled', 'open', 'resolved');
    }

    private function audit(User $actor, Dispute $dispute, string $action, ?string $from, string $to): void
    {
        PaymentAuditLog::query()->create([
            'actor_user_id' => $actor->id,
            'subject_type' => Dispute::class,
            'subject_id' => $dispute->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'source' => 'service',
        ]);
    }
}
