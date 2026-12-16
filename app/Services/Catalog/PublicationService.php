<?php

namespace App\Services\Catalog;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\CatalogRevisionEvent;
use App\Models\ClaimVerification;
use App\Models\Credit;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\RelationshipClaim;
use App\Models\Release;
use App\Models\Source;
use App\Models\SourceRight;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use DomainException;
use Illuminate\Support\Facades\Gate;

class PublicationService
{
    /**
     * All catalog lifecycle, evidence and rights mutation commands must use this
     * transaction lock, including internal catalog HTTP commands.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    private function atomic(Closure $operation): mixed
    {
        return CatalogTransaction::run($operation);
    }

    private function actor(User $user, string $ability): User
    {
        $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
        Gate::forUser($fresh)->authorize($ability);

        return $fresh;
    }

    private function requireRule(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new DomainException($message);
        }
    }

    private function reason(string $reason): string
    {
        $this->requireRule(trim($reason) !== '' && mb_strlen($reason) <= 4000, 'A bounded reason is required.');

        return $reason;
    }

    /** @return array<string, int|null> */
    private function target(Artist|Release|Recording $entity): array
    {
        return [
            'artist_id' => $entity instanceof Artist ? $entity->id : null,
            'release_id' => $entity instanceof Release ? $entity->id : null,
            'recording_id' => $entity instanceof Recording ? $entity->id : null,
        ];
    }

    private function entity(CatalogRevision $revision): Artist|Release|Recording
    {
        if ($revision->artist_id !== null) {
            return Artist::query()->lockForUpdate()->findOrFail($revision->artist_id);
        }
        if ($revision->release_id !== null) {
            return Release::query()->lockForUpdate()->findOrFail($revision->release_id);
        }

        return Recording::query()->lockForUpdate()->findOrFail($revision->recording_id ?? throw new DomainException('Missing recording target.'));
    }

    private function lockEntity(Artist|Release|Recording $entity): Artist|Release|Recording
    {
        return match (true) {
            $entity instanceof Artist => Artist::query()->lockForUpdate()->findOrFail($entity->id),
            $entity instanceof Release => Release::query()->lockForUpdate()->findOrFail($entity->id),
            default => Recording::query()->lockForUpdate()->findOrFail($entity->id),
        };
    }

    private function lockClaim(Credit|MetadataClaim|RelationshipClaim $claim): Credit|MetadataClaim|RelationshipClaim
    {
        return match (true) {
            $claim instanceof Credit => Credit::query()->lockForUpdate()->findOrFail($claim->id),
            $claim instanceof MetadataClaim => MetadataClaim::query()->lockForUpdate()->findOrFail($claim->id),
            default => RelationshipClaim::query()->lockForUpdate()->findOrFail($claim->id),
        };
    }

    private function claim(ClaimVerification $verification): Credit|MetadataClaim|RelationshipClaim
    {
        return match (true) {
            $verification->credit_id !== null => Credit::query()->lockForUpdate()->findOrFail($verification->credit_id),
            $verification->metadata_claim_id !== null => MetadataClaim::query()->lockForUpdate()->findOrFail($verification->metadata_claim_id),
            default => RelationshipClaim::query()->lockForUpdate()->findOrFail($verification->relationship_claim_id ?? throw new DomainException('Missing claim target.')),
        };
    }

    private function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            foreach ($value as $key => $item) {
                $value[$key] = $this->canonical($item);
            }
        } elseif (is_float($value) && is_finite($value) && $value >= PHP_INT_MIN && $value < PHP_INT_MAX && floor($value) === $value) {
            return (int) $value;
        }

        return $value;
    }

    private function digest(mixed $value): string
    {
        return hash('sha256', json_encode($this->canonical($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function same(mixed $a, mixed $b): bool
    {
        return $this->canonical($a) === $this->canonical($b);
    }

    /**
     * Resolve only a single complete, explicitly attributed decision chain.
     * Legacy/unattributed records and future-dated decisions fail closed.
     */
    private function rightsHead(Source $source, string $scope, CarbonInterface $at): ?SourceRight
    {
        $rows = $source->rights()->where('use_scope', $scope)->orderBy('id')->get();
        $head = null;
        foreach ($rows as $row) {
            if ($row->recorded_by === null || $row->reason === null || trim($row->reason) === ''
                || $row->decided_at->gt($at) || $row->supersedes_id !== $head?->id
                || ($head !== null && $row->decided_at->lt($head->decided_at))) {
                return null;
            }
            $head = $row;
        }

        return $head;
    }

    private function allowance(Source $source, string $scope, CarbonInterface $at): ?int
    {
        $head = $this->rightsHead($source, $scope, $at);

        return $head !== null && $head->decision === 'allowed'
            && ($head->valid_until === null || $head->valid_until->gt($at)) ? $head->id : null;
    }

    public function recordRights(User $user, Source $source, string $scope, string $decision, string $reference, string $reason, ?int $expectedPredecessor = null, ?CarbonInterface $validUntil = null): SourceRight
    {
        return $this->atomic(function () use ($user, $source, $scope, $decision, $reference, $reason, $expectedPredecessor, $validUntil) {
            $actor = $this->actor($user, 'catalog.rights');
            $source = Source::query()->lockForUpdate()->findOrFail($source->id);
            $at = now();
            $this->requireRule(in_array($scope, ['reference_metadata', 'factual_extraction', 'quotation', 'artwork', 'external_link'], true), 'Invalid rights scope.');
            $this->requireRule(in_array($decision, ['allowed', 'denied'], true), 'Invalid rights decision.');
            $this->requireRule(trim($reference) !== '' && mb_strlen($reference) <= 4000, 'A bounded decision reference is required.');
            $this->requireRule($validUntil === null || $validUntil->gt($at), 'Invalid expiry.');
            $head = $this->rightsHead($source, $scope, $at);
            $this->requireRule($head !== null || ! $source->rights()->where('use_scope', $scope)->exists(), 'Ambiguous or legacy rights history.');
            $this->requireRule($head?->id === $expectedPredecessor, 'Stale rights decision.');

            return $source->rights()->create([
                'use_scope' => $scope,
                'decision' => $decision,
                'decision_reference' => $reference,
                'reason' => $this->reason($reason),
                'recorded_by' => $actor->id,
                'supersedes_id' => $head?->id,
                'decided_at' => $at,
                'valid_until' => $validUntil,
            ]);
        });
    }

    /** @return array{claim: array<string, mixed>, evidence: list<array<string, mixed>>} */
    private function snapshot(Credit|MetadataClaim|RelationshipClaim $claim, CarbonInterface $at): array
    {
        $value = $claim instanceof RelationshipClaim
            ? $this->relationshipSnapshot($claim)
            : ($claim instanceof Credit
            ? ['schema' => 1, 'type' => 'credit', 'id' => $claim->id, 'artist_id' => $claim->artist_id,
                'release_id' => $claim->release_id, 'recording_id' => $claim->recording_id,
                'role_id' => $claim->credit_role_id, 'role_code' => $claim->creditRole()->firstOrFail()->code]
            : ['schema' => 1, 'type' => 'metadata', 'id' => $claim->id, 'artist_id' => $claim->artist_id,
                'release_id' => $claim->release_id, 'recording_id' => $claim->recording_id,
                'field' => $claim->field, 'value' => $claim->asserted_value]);
        $listening = $this->isListening($claim);
        $evidence = [];
        $sources = [];
        $rights = [];
        foreach ($claim->evidence()->orderBy('id')->get() as $row) {
            $source = $sources[$row->source_id] ??= Source::query()->lockForUpdate()->findOrFail($row->source_id);
            $rights[$source->id] ??= [
                'reference_right_id' => $this->allowance($source, 'reference_metadata', $at),
                'extraction_right_id' => $this->allowance($source, 'factual_extraction', $at),
            ];
            if ($listening && ! array_key_exists('external_right_id', $rights[$source->id])) {
                $rights[$source->id]['external_right_id'] = $this->allowance($source, 'external_link', $at);
            }
            $evidence[] = [
                'id' => $row->id, 'stance' => $row->stance, 'locator' => $row->locator,
                'observed_on' => $row->observed_on?->toDateString(),
                'credited_as' => $row->credited_as, 'role_as_written' => $row->role_as_written,
                'source_id' => $source->id, 'source_title' => $source->title,
                'source_kind' => $source->kind, 'source_publisher' => $source->publisher,
                'source_uri' => $source->reference_uri, 'source_date' => $source->reference_date?->toDateString(),
                'reference_right_id' => $rights[$source->id]['reference_right_id'],
                'extraction_right_id' => $rights[$source->id]['extraction_right_id'],
            ] + ($listening ? ['external_right_id' => $rights[$source->id]['external_right_id']] : []);
        }

        return ['claim' => $value, 'evidence' => $evidence];
    }

    private function isListening(Credit|MetadataClaim|RelationshipClaim $claim): bool
    {
        return $claim instanceof MetadataClaim && $claim->field === 'listening_links';
    }

    private function listeningPolicyValid(Credit|MetadataClaim|RelationshipClaim $claim): bool
    {
        if (! $claim instanceof MetadataClaim || $claim->field !== 'listening_links') {
            return true;
        }
        $entity = $claim->recording_id !== null
            ? Recording::query()->findOrFail($claim->recording_id)
            : Release::query()->findOrFail($claim->release_id ?? throw new DomainException('Missing listening target.'));
        try {
            $normalized = app(ListeningLinkPolicy::class)->normalize($entity, $claim->asserted_value);

            return $this->same($normalized, $claim->asserted_value);
        } catch (DomainException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function relationshipSnapshot(RelationshipClaim $claim): array
    {
        return ['schema' => 2, 'type' => 'relationship', 'id' => $claim->id,
            'kind' => $claim->kind, 'artist_alias_id' => $claim->artist_alias_id,
            'alias_owner_id' => $claim->artist_alias_id === null ? null : $claim->artistAlias()->firstOrFail()->artist_id,
            'billed_artist_id' => $claim->billed_artist_id, 'release_id' => $claim->release_id,
            'recording_id' => $claim->recording_id, 'track_id' => $claim->track_id,
            'asserted_alias' => $claim->asserted_alias, 'asserted_position' => $claim->asserted_position,
            'asserted_medium_no' => $claim->asserted_medium_no, 'asserted_recording_id' => $claim->asserted_recording_id,
            'asserted_display_title' => $claim->asserted_display_title];
    }

    /** @return array{token: string, current: bool, latest_id: int|null, rights_ready: bool, latest_decision: string|null} */
    public function verificationState(Credit|MetadataClaim|RelationshipClaim $claim): array
    {
        return $this->atomic(function () use ($claim) {
            $claim = $this->lockClaim($claim);
            $at = now();
            $snapshot = $this->snapshot($claim, $at);
            $latest = $claim->verifications()->orderByDesc('id')->first();
            $rightsReady = $snapshot['evidence'] !== [] && $this->listeningPolicyValid($claim);
            foreach ($snapshot['evidence'] as $row) {
                if ($row['reference_right_id'] === null || $row['extraction_right_id'] === null
                    || ($this->isListening($claim) && ($row['external_right_id'] ?? null) === null)) {
                    $rightsReady = false;
                }
            }

            return [
                'token' => $this->digest(['snapshot' => $snapshot, 'latest_id' => $latest?->id]),
                'current' => $latest !== null && $this->matchesCurrentSnapshot($latest, $claim, $at, $snapshot),
                'latest_id' => $latest?->id,
                'latest_decision' => $latest?->decision,
                'rights_ready' => $rightsReady,
            ];
        });
    }

    public function verify(User $user, Credit|MetadataClaim|RelationshipClaim $claim, string $decision, string $reason, ?string $expectedToken = null): ClaimVerification
    {
        return $this->atomic(function () use ($user, $claim, $decision, $reason, $expectedToken) {
            $actor = $this->actor($user, 'catalog.review');
            $claim = $this->lockClaim($claim);
            $at = now();
            $snapshot = $this->snapshot($claim, $at);
            if ($expectedToken !== null) {
                $latest = $claim->verifications()->orderByDesc('id')->first();
                if (hash_equals($this->digest(['snapshot' => $snapshot, 'latest_id' => $latest?->id]), $expectedToken) === false) {
                    throw new CatalogConflict('Verification context changed. Refresh and review again.');
                }
            }
            $this->requireRule(in_array($decision, ['accepted', 'rejected'], true), 'Invalid verification decision.');
            $this->requireRule($decision !== 'accepted' || $claim->evidenceSummary() === 'supported', 'Claim is not supported without dispute.');

            if ($decision === 'accepted' && $this->isListening($claim)) {
                $this->requireRule($this->listeningPolicyValid($claim), 'Unapproved listening destination.');
                foreach ($snapshot['evidence'] as $row) {
                    $this->requireRule($row['reference_right_id'] !== null && $row['extraction_right_id'] !== null
                        && ($row['external_right_id'] ?? null) !== null, 'Listening rights required.');
                }
            }

            return ClaimVerification::query()->create([
                'credit_id' => $claim instanceof Credit ? $claim->id : null,
                'metadata_claim_id' => $claim instanceof MetadataClaim ? $claim->id : null,
                'relationship_claim_id' => $claim instanceof RelationshipClaim ? $claim->id : null,
                'reviewer_id' => $actor->id,
                'decision' => $decision,
                'reason' => $this->reason($reason),
                'claim_snapshot' => $snapshot['claim'],
                'evidence_snapshot' => $snapshot['evidence'],
                'evidence_digest' => $this->digest($snapshot),
                'decided_at' => $at,
            ]);
        });
    }

    private function currentVerification(ClaimVerification $verification, Credit|MetadataClaim|RelationshipClaim $claim, CarbonInterface $at): bool
    {
        if ($verification->decision !== 'accepted' || $verification->decided_at->gt($at)
            || $claim->verifications()->orderByDesc('id')->first()?->id !== $verification->id) {
            return false;
        }

        return $this->matchesCurrentSnapshot($verification, $claim, $at, $this->snapshot($claim, $at));
    }

    /** @param array{claim: array<string, mixed>, evidence: list<array<string, mixed>>} $snapshot */
    private function matchesCurrentSnapshot(ClaimVerification $verification, Credit|MetadataClaim|RelationshipClaim $claim, CarbonInterface $at, array $snapshot): bool
    {
        if ($verification->decision !== 'accepted' || $verification->decided_at->gt($at)
            || $claim->evidenceSummary() !== 'supported' || ! $this->listeningPolicyValid($claim)) {
            return false;
        }
        if (! $this->same($snapshot['claim'], $verification->claim_snapshot)
            || ! $this->same($snapshot['evidence'], $verification->evidence_snapshot)
            || ! hash_equals($verification->evidence_digest, $this->digest($snapshot))) {
            return false;
        }
        foreach ($snapshot['evidence'] as $row) {
            if ($row['reference_right_id'] === null || $row['extraction_right_id'] === null
                    || ($this->isListening($claim) && ($row['external_right_id'] ?? null) === null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Generate only the allowlisted scalar fields and exact credit references
     * from accepted current verifications. No arbitrary draft payload is trusted.
     *
     * @param  iterable<ClaimVerification>  $verifications
     * @return array<string, mixed>
     */
    private function payload(Artist|Release|Recording $entity, iterable $verifications, CarbonInterface $at, int $schema): array
    {
        $target = $this->target($entity);
        $fields = [];
        $credits = [];
        $aliases = [];
        $billing = [];
        $tracks = [];
        $this->requireRule(in_array($schema, [1, 2], true), 'Unknown projection schema.');
        foreach ($verifications as $verification) {
            $claim = $this->claim($verification);
            $this->requireRule($this->currentVerification($verification, $claim, $at), 'Verification or rights are stale or ineligible.');
            if ($claim instanceof RelationshipClaim) {
                $this->requireRule($schema === 2, 'Relationship assertions require schema v2.');
                $this->addRelationship($entity, $claim, $aliases, $billing, $tracks);
            } elseif ($claim instanceof MetadataClaim) {
                $this->requireRule($claim->artist_id === $target['artist_id'] && $claim->release_id === $target['release_id']
                    && $claim->recording_id === $target['recording_id'], 'Unrelated metadata claim.');
                $this->requireRule(! array_key_exists($claim->field, $fields), 'Conflicting field selections.');
                $this->requireRule(! $this->isListening($claim) || $schema === 2, 'Listening assertions require schema v2.');
                $fields[$claim->field] = $claim->asserted_value;
            } else {
                $this->requireRule($entity instanceof Artist === false && $claim->release_id === $target['release_id']
                    && $claim->recording_id === $target['recording_id'], 'Unrelated credit.');
                $this->requireRule(! isset($credits[$claim->id]), 'Duplicate credit selection.');
                $credits[$claim->id] = [
                    'credit_id' => $claim->id,
                    'artist_id' => $claim->artist_id,
                    'role' => $claim->creditRole()->firstOrFail()->code,
                ];
            }
        }
        $name = $entity instanceof Artist ? 'display_name' : 'title';
        $this->requireRule(isset($fields[$name]) && is_string($fields[$name]) && trim($fields[$name]) !== '', 'Verified name or title required.');
        ksort($fields, SORT_STRING);
        ksort($credits, SORT_NUMERIC);

        $payload = ['schema' => $schema, 'entity_id' => $entity->id, 'fields' => $fields, 'credits' => array_values($credits)];
        if ($schema === 2) {
            if ($entity instanceof Artist) {
                ksort($aliases, SORT_NUMERIC);
                $payload['aliases'] = array_values($aliases);
            } else {
                $this->requireRule($billing !== [], 'Verified billing required.');
                usort($billing, fn (array $a, array $b) => $a['position'] <=> $b['position']);
                $payload['billing'] = $billing;
                if ($entity instanceof Release) {
                    $this->requireRule($tracks !== [], 'Verified tracklist required.');
                    usort($tracks, fn (array $a, array $b) => [$a['medium_no'], $a['position']] <=> [$b['medium_no'], $b['position']]);
                    $payload['tracks'] = $tracks;
                }
            }
        }

        return $payload;
    }

    /**
     * @param  array<int, array{alias_id: int, name: string}>  $aliases
     * @param  array<int, array{artist_id: int, position: int}>  $billing
     * @param  array<int, array{track_id: int, recording_id: int, medium_no: int, position: int, display_title: string|null}>  $tracks
     */
    private function addRelationship(Artist|Release|Recording $entity, RelationshipClaim $claim, array &$aliases, array &$billing, array &$tracks): void
    {
        if ($claim->kind === 'alias') {
            $alias = $claim->artistAlias()->firstOrFail();
            $this->requireRule($entity instanceof Artist && $alias->artist_id === $entity->id, 'Unrelated alias.');
            $name = $claim->asserted_alias ?? throw new DomainException('Missing alias assertion.');
            $this->requireRule(! isset($aliases[$alias->id]) && ! in_array($name, array_column($aliases, 'name'), true), 'Conflicting alias selections.');
            $aliases[$alias->id] = ['alias_id' => $alias->id, 'name' => $name];

            return;
        }
        if (in_array($claim->kind, ['release_billing', 'recording_billing'], true)) {
            $this->requireRule(($entity instanceof Release && $claim->kind === 'release_billing' && $claim->release_id === $entity->id)
                || ($entity instanceof Recording && $claim->kind === 'recording_billing' && $claim->recording_id === $entity->id), 'Unrelated billing.');
            $id = $claim->billed_artist_id ?? throw new DomainException('Missing billed artist.');
            $position = $claim->asserted_position ?? throw new DomainException('Missing billing position.');
            $this->requireRule(! isset($billing[$id]) && ! in_array($position, array_column($billing, 'position'), true), 'Conflicting billing selections.');
            $billing[$id] = ['artist_id' => $id, 'position' => $position];

            return;
        }
        $this->requireRule($entity instanceof Release && $claim->kind === 'track_placement' && $claim->release_id === $entity->id, 'Unrelated track.');
        $id = $claim->track_id ?? throw new DomainException('Missing track.');
        $medium = $claim->asserted_medium_no ?? throw new DomainException('Missing medium.');
        $position = $claim->asserted_position ?? throw new DomainException('Missing track position.');
        $this->requireRule(! isset($tracks[$id]), 'Conflicting track selections.');
        foreach ($tracks as $track) {
            $this->requireRule($track['medium_no'] !== $medium || $track['position'] !== $position, 'Conflicting track positions.');
        }
        $tracks[$id] = ['track_id' => $id, 'recording_id' => $claim->asserted_recording_id ?? throw new DomainException('Missing recording.'),
            'medium_no' => $medium, 'position' => $position, 'display_title' => $claim->asserted_display_title];
    }

    /** @param list<int> $verificationIds */
    public function createDraft(User $user, Artist|Release|Recording $entity, array $verificationIds, int $schema = 1): CatalogRevision
    {
        return $this->atomic(function () use ($user, $entity, $verificationIds, $schema) {
            $actor = $this->actor($user, 'catalog.edit');
            $entity = $this->lockEntity($entity);
            $this->requireRule(count($verificationIds) <= 200 && count(array_unique($verificationIds)) === count($verificationIds), 'Invalid verification manifest.');
            $verifications = ClaimVerification::query()->whereIn('id', $verificationIds)->orderBy('id')->get();
            $this->requireRule($verifications->count() === count($verificationIds), 'Unknown verification.');
            $payload = $this->payload($entity, $verifications, now(), $schema);
            $latest = $entity->revisions()->orderByDesc('revision_no')->first();
            $revision = CatalogRevision::query()->create($this->target($entity) + [
                'revision_no' => ($latest->revision_no ?? 0) + 1,
                'created_by' => $actor->id,
                'payload' => $payload,
                'content_sha256' => $this->digest($payload),
                'created_at' => now(),
            ]);
            $revision->verifications()->attach($verificationIds);

            return $revision;
        });
    }

    private function latestEvent(CatalogRevision $revision): ?CatalogRevisionEvent
    {
        return $revision->events()->reorder('sequence', 'desc')->first();
    }

    private function append(CatalogRevision $revision, User $actor, string $action, string $reason, int $expected): CatalogRevisionEvent
    {
        $event = $this->latestEvent($revision);
        $this->requireRule(($event->sequence ?? 0) === $expected, 'Stale revision event sequence.');
        $allowed = match ($event?->action) {
            null => ['submitted'],
            'submitted' => ['accepted', 'rejected'],
            'accepted' => ['published'],
            'published' => ['withdrawn', 'superseded'],
            default => [],
        };
        $this->requireRule(in_array($action, $allowed, true), 'Illegal revision transition.');

        return $revision->events()->create([
            'sequence' => $expected + 1,
            'action' => $action,
            'actor_id' => $actor->id,
            'reason' => $this->reason($reason),
            'occurred_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validateRevision(CatalogRevision $revision, Artist|Release|Recording $entity, CarbonInterface $at): array
    {
        return $this->validateManifest($revision, $entity, $at, $revision->verifications()->orderBy('claim_verifications.id')->get());
    }

    /**
     * @param  iterable<ClaimVerification>  $manifest
     * @return array<string, mixed>
     */
    private function validateManifest(CatalogRevision $revision, Artist|Release|Recording $entity, CarbonInterface $at, iterable $manifest): array
    {
        $schema = $revision->payload['schema'] ?? null;
        $payload = $this->payload($entity, $manifest, $at, is_int($schema) ? $schema : throw new DomainException('Invalid projection schema.'));
        $this->requireRule($this->same($revision->payload, $payload)
            && hash_equals($revision->content_sha256, $this->digest($payload)), 'Revision content is not verified.');

        return $payload;
    }

    /** @return list<CatalogRevision> */
    private function active(Artist|Release|Recording $entity): array
    {
        $active = $entity->revisions()
            ->whereRaw('(select action from catalog_revision_events where revision_id = catalog_revisions.id order by sequence desc limit 1) = ?', ['published'])
            ->orderBy('revision_no')
            ->limit(2)
            ->get()
            ->all();
        $this->requireRule(count($active) <= 1, 'Ambiguous active publications.');

        return array_values($active);
    }

    /**
     * Public projection contract only: not attached to HTTP routes.
     * Never return model serialization or internal evidence/actor fields.
     *
     * @return array<string, mixed>|null
     */
    public function eligibleProjection(Artist|Release|Recording $entity): ?array
    {
        return $this->atomic(function () use ($entity) {
            try {
                return $this->projection($this->lockEntity($entity), now());
            } catch (DomainException) {
                return null;
            }
        });
    }

    /**
     * Public read contract: validate the same selected manifest before exposing
     * any assertion attribution. Locators and URLs require separate permission.
     *
     * @return array<string, mixed>|null
     */
    public function publicProjection(Artist|Release|Recording $entity): ?array
    {
        return $this->atomic(function () use ($entity) {
            try {
                $entity = $this->lockEntity($entity);
                $at = now();
                $revision = $this->active($entity)[0] ?? null;
                if ($revision === null) {
                    return null;
                }
                $manifest = $revision->verifications()->orderBy('claim_verifications.id')->get();
                $payload = $this->validateManifest($revision, $entity, $at, $manifest);
                $this->validateManifestDependencies($manifest, $at);
                $citations = [];
                foreach ($manifest as $verification) {
                    $claim = $verification->claim_snapshot;
                    $assertion = match ($claim['type']) {
                        'metadata' => ['type' => 'metadata', 'field' => $claim['field']],
                        'credit' => ['type' => 'credit', 'artist_id' => $claim['artist_id'], 'role' => $claim['role_code']],
                        'relationship' => match ($claim['kind']) {
                            'alias' => ['type' => 'alias', 'name' => $claim['asserted_alias']],
                            'release_billing', 'recording_billing' => ['type' => 'billing', 'artist_id' => $claim['billed_artist_id'], 'position' => $claim['asserted_position']],
                            'track_placement' => ['type' => 'track', 'medium_no' => $claim['asserted_medium_no'], 'position' => $claim['asserted_position']],
                            default => throw new DomainException('Unknown relationship assertion.'),
                        },
                        default => throw new DomainException('Unknown assertion.'),
                    };
                    foreach ($verification->evidence_snapshot as $evidence) {
                        if ($evidence['stance'] !== 'supports') {
                            continue;
                        }
                        $citations[] = [
                            'assertion' => $assertion,
                            'title' => $evidence['source_title'],
                            'publisher' => $evidence['source_publisher'],
                            'date' => $evidence['source_date'],
                        ];
                    }
                }

                return ['payload' => $payload, 'citations' => $citations];
            } catch (DomainException) {
                return null;
            }
        });
    }

    /** @return array<string, mixed>|null */
    private function projection(Artist|Release|Recording $entity, CarbonInterface $at): ?array
    {
        return $this->eligibleRevision($entity, $at)['payload'] ?? null;
    }

    /** @return array{revision_id: int, payload: array<string, mixed>}|null */
    public function correctionContext(Artist|Release|Recording $entity): ?array
    {
        return $this->atomic(function () use ($entity) {
            try {
                return $this->eligibleRevision($this->lockEntity($entity), now());
            } catch (DomainException) {
                return null;
            }
        });
    }

    /** @return array{revision_id: int, payload: array<string, mixed>}|null */
    private function eligibleRevision(Artist|Release|Recording $entity, CarbonInterface $at): ?array
    {
        $revision = $this->active($entity)[0] ?? null;
        if ($revision === null) {
            return null;
        }
        $payload = $this->validateRevision($revision, $entity, $at);
        $this->validateDependencies($revision, $at);

        return ['revision_id' => $revision->id, 'payload' => $payload];
    }

    private function validateDependencies(CatalogRevision $revision, CarbonInterface $at): void
    {
        $this->validateManifestDependencies($revision->verifications()->get(), $at);
    }

    /** @param iterable<ClaimVerification> $manifest */
    private function validateManifestDependencies(iterable $manifest, CarbonInterface $at): void
    {
        foreach ($manifest as $verification) {
            if ($verification->credit_id !== null) {
                $credit = Credit::query()->lockForUpdate()->findOrFail($verification->credit_id);
                $artist = Artist::query()->lockForUpdate()->findOrFail($credit->artist_id);
                $this->requireRule($this->projection($artist, $at) !== null, 'Contributor publication required.');
            } elseif ($verification->relationship_claim_id !== null) {
                $claim = RelationshipClaim::query()->findOrFail($verification->relationship_claim_id);
                if ($claim->billed_artist_id !== null) {
                    $artist = Artist::query()->lockForUpdate()->findOrFail($claim->billed_artist_id);
                    $this->requireRule($this->projection($artist, $at) !== null, 'Billed artist publication required.');
                }
                if ($claim->asserted_recording_id !== null) {
                    $recording = Recording::query()->lockForUpdate()->findOrFail($claim->asserted_recording_id);
                    $this->requireRule($this->projection($recording, $at) !== null, 'Recording publication required.');
                }
            }
        }
    }

    public function transition(User $user, CatalogRevision $revision, string $action, string $reason, int $expectedSequence, ?int $expectedActiveRevision = null): CatalogRevisionEvent
    {
        return $this->atomic(function () use ($user, $revision, $action, $reason, $expectedSequence, $expectedActiveRevision) {
            $ability = match ($action) {
                'submitted' => 'catalog.edit',
                'accepted', 'rejected' => 'catalog.review',
                'published', 'withdrawn' => 'catalog.publish',
                default => throw new DomainException('Invalid command.'),
            };
            $actor = $this->actor($user, $ability);
            $entity = $this->entity($revision);
            $revision = CatalogRevision::query()->lockForUpdate()->findOrFail($revision->id);
            $this->requireRule($this->target($entity) === [
                'artist_id' => $revision->artist_id,
                'release_id' => $revision->release_id,
                'recording_id' => $revision->recording_id,
            ], 'Revision target mismatch.');
            $at = now();
            if (in_array($action, ['submitted', 'accepted', 'published'], true)) {
                $this->validateRevision($revision, $entity, $at);
            }
            if ($action === 'published') {
                $this->validateDependencies($revision, $at);
                $active = $this->active($entity)[0] ?? null;
                $this->requireRule($active?->id === $expectedActiveRevision, 'Stale active publication.');
                $this->requireRule($active === null || $active->revision_no < $revision->revision_no, 'Cannot replace with an older revision.');
                if ($active !== null) {
                    $this->append($active, $actor, 'superseded', 'Replaced by revision '.$revision->id, $this->latestEvent($active)->sequence ?? 0);
                }
            }

            return $this->append($revision, $actor, $action, $reason, $expectedSequence);
        });
    }
}
