<?php

namespace App\Support;

use App\Enums\AssignmentStatus;
use App\Enums\ProposalStatus;
use App\Models\Assignment;
use App\Models\CommissionRule;
use App\Models\SellerAccount;

final class CheckoutEligibility
{
    /**
     * @return list<string>
     */
    public static function failures(Assignment $assignment, ?SellerAccount $seller, ?CommissionRule $rule): array
    {
        $assignment->loadMissing('proposal');
        $failures = [];

        if ($assignment->currency !== 'INR') {
            $failures[] = 'Only an INR assignment can be paid.';
        }

        if (! AssignmentSnapshot::validPaise($assignment->agreed_budget) || $assignment->agreed_budget === 0) {
            $failures[] = 'The agreed amount is not a valid INR paise amount.';
        }

        if ($assignment->payer_user_id === null) {
            $failures[] = 'The assignment has no payer.';
        }

        if ($assignment->assignee_user_id === null) {
            $failures[] = 'The assignment has no payee.';
        }

        if ($assignment->accepted_at === null || $assignment->proposal_id === null) {
            $failures[] = 'The assignment snapshot is incomplete.';
        }

        if (! AssignmentSnapshot::matches($assignment)) {
            $failures[] = 'The assignment snapshot does not match the accepted proposal.';
        }

        if ($assignment->proposal?->status !== ProposalStatus::Accepted) {
            $failures[] = 'The proposal is not accepted.';
        }

        if ($assignment->status === AssignmentStatus::Cancelled) {
            $failures[] = 'A cancelled assignment cannot be paid.';
        }

        if ($seller === null || ! $seller->isActive()) {
            $failures[] = 'The seller account is not active.';
        }

        if ($rule === null || ! $rule->isUsable()) {
            $failures[] = 'No active commission rule with a configured rate is available.';
        }

        return $failures;
    }
}
