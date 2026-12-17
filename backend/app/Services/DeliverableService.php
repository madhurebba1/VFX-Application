<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\DeliverableStatus;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Deliverable;
use App\Models\User;
use App\Notifications\DeliverableReviewed;
use App\Notifications\DeliverableSubmitted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class DeliverableService
{
    public function __construct(private readonly PrivateMediaStore $media)
    {
    }

    public function submit(Assignment $assignment, User $assignee, UploadedFile $file, string $title, ?string $notes, ?string $description): Deliverable
    {
        if ($assignment->assignee_user_id !== $assignee->id) {
            throw new ConflictException('Only the assigned provider can submit deliverables.');
        }

        if (! in_array($assignment->status, [AssignmentStatus::Active, AssignmentStatus::Submitted], true)) {
            throw new ConflictException('This assignment is not accepting deliveries.');
        }

        $stored = $this->media->put($file, 'deliverables/'.$assignment->id);

        return DB::transaction(function () use ($assignment, $assignee, $title, $notes, $description, $stored) {
            $locked = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            $version = ((int) $locked->deliverables()->max('version')) + 1;

            $deliverable = Deliverable::create([
                'assignment_id' => $locked->id,
                'submitted_by' => $assignee->id,
                'version' => $version,
                'title' => $title,
                'description' => $description,
                'notes' => $notes,
                'status' => DeliverableStatus::Submitted,
                'disk' => $stored->disk,
                'path' => $stored->path,
                'original_name' => $stored->originalName,
                'mime' => $stored->mime,
                'size' => $stored->size,
                'submitted_at' => now(),
            ]);

            $locked->update(['status' => AssignmentStatus::Submitted]);
            $locked->project->owner?->notify(new DeliverableSubmitted($deliverable));

            return $deliverable;
        });
    }

    public function review(Deliverable $deliverable, User $actor, DeliverableStatus $status, ?string $notes): Deliverable
    {
        if (! $actor->managesProject($deliverable->assignment->project)) {
            throw new ConflictException('You cannot review this deliverable.');
        }

        if (! in_array($status, [DeliverableStatus::Accepted, DeliverableStatus::RevisionRequested, DeliverableStatus::Rejected], true)) {
            throw new ConflictException('Choose accept, revision, or reject.');
        }

        if ($deliverable->status !== DeliverableStatus::Submitted) {
            throw new ConflictException('Only a submitted deliverable can be reviewed.');
        }

        return DB::transaction(function () use ($deliverable, $status, $notes) {
            $locked = Deliverable::query()->whereKey($deliverable->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'status' => $status,
                'review_notes' => $notes,
                'reviewed_at' => now(),
            ])->save();

            $assignment = $locked->assignment()->lockForUpdate()->firstOrFail();
            if ($status === DeliverableStatus::RevisionRequested) {
                $assignment->update(['status' => AssignmentStatus::Active]);
            }

            $assignment->assignee?->notify(new DeliverableReviewed($locked));

            return $locked->refresh();
        });
    }
}
