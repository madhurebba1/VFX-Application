<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Copies historical commercial identity onto new columns.
 * Amounts and currency codes are never converted or replaced.
 */
final class CommercialBackfill
{
    public static function copyProposalCurrencyFromProject(): void
    {
        $ids = DB::table('proposals')->whereNull('currency')->pluck('id');

        foreach ($ids as $id) {
            $proposal = DB::table('proposals')->where('id', $id)->first();
            if ($proposal === null) {
                continue;
            }

            $currency = DB::table('projects')->where('id', $proposal->project_id)->value('currency');
            if (! is_string($currency) || strlen($currency) !== 3) {
                continue;
            }

            DB::table('proposals')->where('id', $id)->whereNull('currency')->update([
                'currency' => strtoupper($currency),
            ]);
        }
    }

    public static function fillAssignmentSnapshots(): void
    {
        $rows = DB::table('assignments')->select([
            'id',
            'project_id',
            'proposal_id',
            'payer_user_id',
            'payee_type',
            'accepted_at',
            'started_at',
            'created_at',
            'commercial_terms',
        ])->get();

        foreach ($rows as $row) {
            $updates = [];
            $project = DB::table('projects')->where('id', $row->project_id)->first();
            $proposal = $row->proposal_id
                ? DB::table('proposals')->where('id', $row->proposal_id)->first()
                : null;

            if ($row->payer_user_id === null && $project !== null) {
                $updates['payer_user_id'] = $project->owner_user_id;
            }

            if ($row->payee_type === null) {
                $updates['payee_type'] = 'freelancer';
            }

            if ($row->accepted_at === null) {
                $updates['accepted_at'] = $row->started_at ?? $row->created_at;
            }

            if ($row->commercial_terms === null && $proposal !== null) {
                $updates['commercial_terms'] = json_encode(self::terms($project, $proposal));
            }

            if ($updates !== []) {
                DB::table('assignments')->where('id', $row->id)->update($updates);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function terms(?object $project, object $proposal): array
    {
        $payerName = $project
            ? DB::table('users')->where('id', $project->owner_user_id)->value('name')
            : null;
        $payerOrganizationName = $project && $project->organization_id
            ? DB::table('organizations')->where('id', $project->organization_id)->value('name')
            : null;
        $payeeName = DB::table('users')->where('id', $proposal->user_id)->value('name');

        return [
            'role_title' => $proposal->role_title,
            'letter' => $proposal->letter,
            'rate' => $proposal->rate,
            'availability' => $proposal->availability,
            'estimated_days' => $proposal->estimated_days,
            'payer_name' => $payerName,
            'payer_organization_name' => $payerOrganizationName,
            'payee_name' => $payeeName,
            'payee_organization_name' => null,
        ];
    }
}
