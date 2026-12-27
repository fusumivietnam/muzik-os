<?php

namespace App\Services\Catalog;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\CorrectionProposal;
use App\Models\CorrectionReviewEvent;
use App\Models\Recording;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CorrectionService
{
    public function __construct(private PublicationService $publication, private CatalogMutationService $catalog) {}

    /** @return array<string, mixed> */
    public function form(string $type, int $id, string $session): array
    {
        return CatalogTransaction::run(function () use ($type, $id, $session) {
            $context = $this->eligible($this->catalog->find($type, $id));
            if ($context === null) {
                abort(404);
            }

            return [
                'type' => $type,
                'id' => $id,
                'fields' => CorrectionInput::fields($type, $context['payload']),
                'categories' => CorrectionInput::categories($type),
                'context' => CorrectionContext::issue($this->submissionContext($type, $id, $context['revision_id']), $session),
            ];
        });
    }

    /** @return array{revision_id: int, payload: array<string, mixed>}|null */
    private function eligible(Artist|Release|Recording $entity): ?array
    {
        return $this->publication->correctionContext($entity);
    }

    /** @return array<string, mixed> */
    private function submissionContext(string $type, int $id, int $revision): array
    {
        return ['purpose' => 'submit', 'type' => $type, 'id' => $id, 'revision' => $revision];
    }

    /** @param array<string, mixed> $input */
    public function submit(string $type, int $id, string $session, array $input): void
    {
        $values = CorrectionInput::proposal($type, $input);
        CatalogTransaction::run(function () use ($type, $id, $session, $input, $values) {
            $context = $this->eligible($this->catalog->find($type, $id));
            if ($context === null) {
                abort(404);
            }
            CorrectionContext::check($input['context'] ?? null, $this->submissionContext($type, $id, $context['revision_id']), $session);
            $fields = CorrectionInput::fields($type, $context['payload']);
            $value = $values['proposed_value'];
            if ($value !== null && array_key_exists($values['category'], $fields) && (is_array($value) ? $fields[$values['category']] == $value : $fields[$values['category']] === $value)) {
                throw ValidationException::withMessages(['proposed_value' => 'Propose a different value.']);
            }

            CorrectionProposal::query()->create($values + [
                'submitted_revision_id' => $context['revision_id'],
                'submitted_at' => now(),
            ]);
        });
    }

    /** @return array{type: string, id: int} */
    private function target(CatalogRevision $revision): array
    {
        return match (true) {
            $revision->artist_id !== null => ['type' => 'artists', 'id' => $revision->artist_id],
            $revision->release_id !== null => ['type' => 'releases', 'id' => $revision->release_id],
            default => ['type' => 'recordings', 'id' => $revision->recording_id ?? throw new CatalogConflict('Missing correction target.')],
        };
    }

    private function actor(User $user): User
    {
        $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
        Gate::forUser($fresh)->authorize('catalog.review');

        return $fresh;
    }

    /** @return array<string, mixed> */
    private function reviewContext(int $proposal, int $actor, ?int $revision): array
    {
        return ['purpose' => 'review', 'proposal' => $proposal, 'actor' => $actor, 'revision' => $revision];
    }

    /** @return array<string, mixed> */
    public function detail(User $user, int $id, string $session): array
    {
        return CatalogTransaction::run(function () use ($user, $id, $session) {
            $actor = $this->actor($user);
            $proposal = CorrectionProposal::query()->findOrFail($id);
            $submitted = $proposal->submittedRevision()->firstOrFail();
            $target = $this->target($submitted);
            $current = $this->eligible($this->catalog->find($target['type'], $target['id']));
            $event = $proposal->reviewEvent()->first();
            $revision = $current['revision_id'] ?? null;

            return [
                'id' => $proposal->id,
                'target' => $target,
                'category' => $proposal->category,
                'proposed_value' => $proposal->proposed_value,
                'explanation' => $proposal->explanation,
                'evidence_reference' => $proposal->evidence_reference,
                'submitted_at' => $proposal->submitted_at->toIso8601String(),
                'submitted' => CorrectionInput::fields($target['type'], $submitted->payload),
                'current' => $current === null ? null : CorrectionInput::fields($target['type'], $current['payload']),
                'stale' => $revision !== $submitted->id,
                'sequence' => $event === null ? 0 : 1,
                'event' => $event === null ? null : [
                    'decision' => $event->decision,
                    'actor_id' => $event->actor_id,
                    'reason' => $event->reason,
                    'occurred_at' => $event->occurred_at->toIso8601String(),
                ],
                'context' => $event === null ? CorrectionContext::issue($this->reviewContext($id, $actor->id, $revision), $session) : null,
            ];
        });
    }

    /** @param array<string, mixed> $input */
    public function decide(User $user, int $id, string $session, array $input): void
    {
        $decision = $input['decision'] ?? null;
        if (array_diff(array_keys($input), ['context', 'expected_sequence', 'decision', 'reason']) !== []
            || ! in_array($decision, ['accepted', 'rejected'], true) || ($input['expected_sequence'] ?? null) !== 0) {
            throw ValidationException::withMessages(['decision' => 'Invalid review command.']);
        }
        $reason = CorrectionInput::text($input['reason'] ?? null, 'reason', 2000);
        CatalogTransaction::run(function () use ($user, $id, $session, $input, $decision, $reason) {
            $actor = $this->actor($user);
            $proposal = CorrectionProposal::query()->lockForUpdate()->findOrFail($id);
            if ($proposal->reviewEvent()->exists()) {
                throw new CatalogConflict('Correction already decided.');
            }
            $submitted = $proposal->submittedRevision()->firstOrFail();
            $target = $this->target($submitted);
            $current = $this->eligible($this->catalog->find($target['type'], $target['id']));
            $revision = $current['revision_id'] ?? null;
            CorrectionContext::check($input['context'] ?? null, $this->reviewContext($id, $actor->id, $revision), $session);
            if ($decision === 'accepted' && $revision !== $submitted->id) {
                throw new CatalogConflict('Stale correction cannot be accepted.');
            }
            CorrectionReviewEvent::query()->create([
                'proposal_id' => $id,
                'sequence' => 1,
                'decision' => $decision,
                'actor_id' => $actor->id,
                'reason' => $reason,
                'reviewed_revision_id' => $revision,
                'occurred_at' => now(),
            ]);
        });
    }
}
