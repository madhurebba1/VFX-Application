<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentStatus;
use App\Enums\DeliverableStatus;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Conversation;
use App\Models\Deliverable;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Proposal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $managed = $user->managedOrganizationIds();

        $proposals = Proposal::query()->where(function ($query) use ($user, $managed) {
            $query->where('user_id', $user->id)
                ->orWhereHas('project', function ($project) use ($user, $managed) {
                    $project->where('owner_user_id', $user->id)
                        ->orWhereIn('organization_id', $managed);
                });
        });

        $assignments = Assignment::query()->where(function ($query) use ($user, $managed) {
            $query->where('assignee_user_id', $user->id)
                ->orWhereIn('payee_organization_id', $managed)
                ->orWhereHas('project', function ($project) use ($user, $managed) {
                    $project->where('owner_user_id', $user->id)
                        ->orWhereIn('organization_id', $managed);
                });
        });

        $projects = Project::query()->where(function ($query) use ($user, $managed) {
            $query->where('owner_user_id', $user->id)
                ->orWhereIn('organization_id', $managed);
        });

        $assignmentIds = (clone $assignments)->pluck('id');

        $unreadMessages = Conversation::query()
            ->whereHas('users', fn ($users) => $users->whereKey($user->id))
            ->get()
            ->sum(function (Conversation $conversation) use ($user) {
                $lastRead = $conversation->users()->whereKey($user->id)->first()?->pivot?->last_read_at;

                return $conversation->messages()
                    ->where('sender_user_id', '!=', $user->id)
                    ->when($lastRead, fn ($query) => $query->where('created_at', '>', $lastRead))
                    ->count();
            });

        return response()->json([
            'data' => [
                'account_type' => $user->account_type?->value,
                'profile_complete' => filled($user->title) && filled($user->location),
                'email_verified' => $user->hasVerifiedEmail(),
                'projects' => [
                    'total' => (clone $projects)->count(),
                    'open' => (clone $projects)->where('status', 'open')->count(),
                    'draft' => (clone $projects)->where('status', 'draft')->count(),
                ],
                'proposals' => [
                    'active' => (clone $proposals)->whereIn('status', [ProposalStatus::Submitted->value, ProposalStatus::Shortlisted->value])->count(),
                    'accepted' => (clone $proposals)->where('status', ProposalStatus::Accepted->value)->count(),
                    'total' => (clone $proposals)->count(),
                ],
                'assignments' => [
                    'active' => (clone $assignments)->where('status', AssignmentStatus::Active->value)->count(),
                    'total' => (clone $assignments)->count(),
                ],
                'deliverables' => [
                    'pending' => Deliverable::query()
                        ->whereIn('assignment_id', $assignmentIds)
                        ->where('status', DeliverableStatus::Submitted->value)
                        ->count(),
                ],
                'messages' => [
                    'unread' => $unreadMessages,
                ],
                'notifications' => [
                    'unread' => $user->unreadNotifications()->count(),
                ],
                'payments' => [
                    'total' => $user->isAdmin() && ! $user->isFinanceAdmin()
                        ? 0
                        : Payment::query()->whereIn('assignment_id', $assignmentIds)->count(),
                ],
                'recent_activity' => $user->notifications()->latest()->limit(8)->get()->map(fn ($notification) => [
                    'id' => $notification->id,
                    'type' => $notification->type,
                    'data' => $notification->data,
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $notification->created_at?->toIso8601String(),
                ]),
            ],
            'message' => null,
        ]);
    }
}
