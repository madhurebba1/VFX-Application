<?php

namespace App\Support;

use App\Enums\PayeeType;
use App\Models\Assignment;
use App\Models\Proposal;

final class AssignmentSnapshot
{
    public static function matches(Assignment $assignment): bool
    {
        $proposal = $assignment->proposal;

        if (! $proposal instanceof Proposal) {
            return false;
        }

        $payeeType = self::storedPayeeType($proposal);

        if ($payeeType === null) {
            return false;
        }

        if ($assignment->currency !== 'INR' || $proposal->currency !== 'INR') {
            return false;
        }

        if ($assignment->agreed_budget !== $proposal->estimated_cost) {
            return false;
        }

        if (! self::validPaise($assignment->agreed_budget)) {
            return false;
        }

        if ($assignment->payer_user_id === null || $assignment->assignee_user_id === null || $assignment->accepted_at === null) {
            return false;
        }

        if ((int) $assignment->assignee_user_id !== (int) $proposal->user_id) {
            return false;
        }

        $assignmentType = $assignment->payee_type instanceof PayeeType
            ? $assignment->payee_type->value
            : $assignment->getRawOriginal('payee_type');

        if ($assignmentType !== $payeeType) {
            return false;
        }

        if ($payeeType === PayeeType::Freelancer->value) {
            return $proposal->payee_organization_id === null && $assignment->payee_organization_id === null;
        }

        return $proposal->payee_organization_id !== null
            && (int) $proposal->payee_organization_id === (int) $assignment->payee_organization_id;
    }

    public static function storedPayeeType(Proposal $proposal): ?string
    {
        $raw = $proposal->getAttributes()['payee_type'] ?? null;

        if ($raw === PayeeType::Freelancer->value || $raw === PayeeType::Team->value) {
            return $raw;
        }

        return null;
    }

    public static function validPaise(mixed $minor): bool
    {
        return is_int($minor) && $minor >= 100 && $minor % 100 === 0;
    }
}
