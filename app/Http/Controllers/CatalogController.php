<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\CatalogMutationEvent;
use App\Models\CatalogRevision;
use App\Models\Credit;
use App\Models\CreditRole;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\RelationshipClaim;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogConflict;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use App\Services\Catalog\PublicationService;
use DomainException;
use Generator;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(private CatalogMutationService $mutations, private PublicationService $publication) {}

    public function index(Request $request, string $type = 'artists'): Response
    {
        Gate::authorize('catalog.view');
        $input = $request->validate(['q' => 'nullable|string|max:100']);
        $q = $input['q'] ?? '';
        $query = match ($type) {
            'artists' => Artist::query()->select(['id', 'display_name as name']),
            'releases' => Release::query()->select(['id', 'title as name']),
            'recordings' => Recording::query()->select(['id', 'title as name']),
            default => abort(404),
        };
        $field = $type === 'artists' ? 'display_name' : 'title';
        if ($q !== '') {
            $query->where(function ($query) use ($field, $q) {
                $query->where($field, 'ilike', '%'.$q.'%');
                if (ctype_digit($q) && filter_var($q, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                    $query->orWhere('id', (int) $q);
                }
            });
        }

        $records = CatalogTransaction::run(fn () => $query->orderBy('id')->paginate(25)->withQueryString()
            ->through(fn (Artist|Release|Recording $entity) => $this->indexRow($entity)));

        return Inertia::render('catalog/index', [
            'type' => $type,
            'q' => $q,
            'records' => $records,
            'canEdit' => Gate::allows('catalog.edit'),
        ]);
    }

    public function lookup(Request $request, string $type): JsonResponse
    {
        Gate::authorize('catalog.edit');
        $input = $request->validate(['q' => 'required|string|max:100']);
        $q = $input['q'];
        $query = match ($type) {
            'artists' => Artist::query()->select(['id', 'display_name as name']),
            'recordings' => Recording::query()->select(['id', 'title as name']),
            default => abort(404),
        };
        $field = $type === 'artists' ? 'display_name' : 'title';
        $query->where(function ($query) use ($field, $q) {
            $query->where($field, 'ilike', '%'.$q.'%');
            if (ctype_digit($q) && filter_var($q, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                $query->orWhere('id', (int) $q);
            }
        });

        return response()->json(['records' => $query->orderBy('id')->limit(25)->get()->map(fn (Artist|Recording $entity) => [
            'id' => $entity->id,
            'name' => $entity->getAttribute('name'),
        ])])->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function indexRow(Artist|Release|Recording $entity): array
    {
        $hasCurrentVerification = false;
        foreach ($this->claims($entity) as $claim) {
            if ($this->publication->verificationState($claim)['current']) {
                $hasCurrentVerification = true;
                break;
            }
        }

        return [
            'id' => $entity->id,
            'name' => $entity->getAttribute('name'),
            'sequence' => $this->mutations->sequence($entity),
            'has_current_verification' => $hasCurrentVerification,
            'has_eligible_publication' => $this->publication->eligibleProjection($entity) !== null,
        ];
    }

    public function show(string $type, int $id): Response
    {
        Gate::authorize('catalog.view');

        return CatalogTransaction::run(function () use ($type, $id) {
            $entity = $this->mutations->find($type, $id, true);

            $working = $this->mutations->snapshot($entity);
            $artistNames = Artist::query()->whereIn('id', array_column($working['billing'] ?? [], 'artist_id'))->pluck('display_name', 'id');
            $recordingNames = Recording::query()->whereIn('id', array_column($working['tracks'] ?? [], 'recording_id'))->pluck('title', 'id');

            return Inertia::render('catalog/show', [
                'type' => $type,
                'id' => $entity->id,
                'working' => $working,
                'artistNames' => (object) $artistNames->all(),
                'recordingNames' => (object) $recordingNames->all(),
                'sequence' => $this->mutations->sequence($entity),
                'history' => CatalogMutationEvent::query()
                    ->where($this->mutations->target($entity))
                    ->orderByDesc('sequence')
                    ->limit(25)
                    ->get(['sequence', 'actor_id', 'action', 'reason', 'occurred_at', 'before_snapshot', 'after_snapshot'])
                    ->map(function (CatalogMutationEvent $event) {
                        $sections = [];
                        foreach (['metadata', 'aliases', 'billing', 'tracks', 'added'] as $section) {
                            if (($event->before_snapshot[$section] ?? []) !== ($event->after_snapshot[$section] ?? [])) {
                                $sections[] = $section === 'added' ? 'provenance' : $section;
                            }
                        }

                        return $event->only(['sequence', 'actor_id', 'action', 'reason', 'occurred_at']) + ['changed_sections' => $sections];
                    }),
                'assertions' => $this->assertions($entity),
                'creditRoles' => ! $entity instanceof Artist && Gate::allows('catalog.edit') ? CreditRole::query()->orderBy('label')->get(['id', 'label']) : [],
                'sources' => Gate::allows('catalog.edit') ? Source::query()->orderBy('id')->limit(100)->get(['id', 'title']) : [],
                'published' => $this->publication->eligibleProjection($entity),
                'revisions' => $this->revisions($entity),
                'canPublish' => Gate::allows('catalog.publish'),
                'canReview' => Gate::allows('catalog.review'),
                'canEdit' => Gate::allows('catalog.edit'),
            ]);
        });
    }

    /** @return Generator<int, MetadataClaim|RelationshipClaim|Credit> */
    private function claims(Artist|Release|Recording $entity): Generator
    {
        $metadata = MetadataClaim::query()->where($this->mutations->target($entity));
        $relationships = RelationshipClaim::query();
        if ($entity instanceof Artist) {
            $relationships->whereIn('artist_alias_id', $entity->aliases()->select('id'));
        } else {
            $relationships->where($entity instanceof Release ? 'release_id' : 'recording_id', $entity->id);
        }

        yield from $metadata->orderBy('id')->get();
        yield from $relationships->orderBy('id')->get();
        if (! $entity instanceof Artist) {
            yield from $entity->credits()->orderBy('id')->get();
        }
    }

    /** @return list<array<string, mixed>> */
    private function assertions(Artist|Release|Recording $entity): array
    {
        $result = [];
        foreach ($this->claims($entity) as $claim) {
            $result[] = match (true) {
                $claim instanceof MetadataClaim => $this->assertionRow($claim, 'metadata', $claim->field, $claim->asserted_value),
                $claim instanceof RelationshipClaim => $this->assertionRow($claim, 'relationship', $claim->kind, $claim->only($claim->getFillable())),
                default => $this->assertionRow($claim, 'credit', 'Credit', $claim->only(['artist_id', 'credit_role_id'])),
            };
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function assertionRow(MetadataClaim|RelationshipClaim|Credit $claim, string $type, string $label, mixed $value): array
    {
        $evidence = $claim->evidence()->with('source:id,title')->orderBy('id')->get(['id', 'source_id', 'locator', 'stance']);
        $status = $evidence->contains('stance', 'disputes') ? 'disputed'
            : ($evidence->contains('stance', 'supports') ? 'supported' : 'unverified');

        $verification = $this->publication->verificationState($claim);
        $latestDecision = $verification['latest_decision'];
        unset($verification['latest_decision']);

        return [
            'id' => $claim->id,
            'type' => $type,
            'label' => $label,
            'value' => $value,
            'evidence_status' => $status,
            'evidence' => $evidence,
            'latest_decision' => $latestDecision,
            'verification' => $verification,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function revisions(Artist|Release|Recording $entity): array
    {
        $result = [];
        $revisions = $entity->revisions()->with([
            'events:revision_id,sequence,action,actor_id,reason,occurred_at',
            'verifications' => fn ($query) => $query->select('claim_verifications.id')->orderBy('claim_verifications.id'),
        ])->orderByDesc('revision_no')->get();
        foreach ($revisions as $revision) {
            $events = $revision->events;
            $result[] = [
                'id' => $revision->id,
                'revision_no' => $revision->revision_no,
                'payload' => $revision->payload,
                'content_sha256' => $revision->content_sha256,
                'verification_ids' => $revision->verifications->pluck('id'),
                'sequence' => $events->last()->sequence ?? 0,
                'status' => $events->last()->action ?? 'draft',
                'events' => $events->map(fn ($event) => $event->only(['sequence', 'action', 'actor_id', 'reason', 'occurred_at'])),
            ];
        }

        return $result;
    }

    private function conflict(Request $request, string $type, int $id, CatalogConflict $error): never
    {
        if ($request->expectsJson()) {
            abort(409, $error->getMessage());
        }

        abort(response()->view('catalog.conflict', [
            'recordUrl' => route('catalog.show', ['type' => $type, 'id' => $id]),
        ], 409, ['Cache-Control' => 'no-store']));
    }

    public function draft(Request $request, string $type, int $id): RedirectResponse
    {
        Gate::authorize('catalog.edit');
        $data = $request->validate(['verification_ids' => 'required|array|min:1|max:200', 'verification_ids.*' => 'required|integer|min:1|distinct']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $this->publication->createDraft($user, $this->mutations->find($type, $id), array_values(array_map('intval', $data['verification_ids'])), 2);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['revision' => $error->getMessage()]);
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }

    public function transition(Request $request, string $type, int $id, int $revision): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:submitted,accepted,rejected,published,withdrawn', 'expected' => 'required|integer|min:0', 'expected_active_revision' => 'present|nullable|integer|min:1', 'reason' => 'required|string|max:4000']);
        Gate::authorize(match ($data['action']) {
            'submitted' => 'catalog.edit',
            'accepted', 'rejected' => 'catalog.review',
            'published', 'withdrawn' => 'catalog.publish',
            default => abort(422),
        });
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            CatalogTransaction::run(function () use ($type, $id, $revision, $data, $user) {
                $entity = $this->mutations->find($type, $id, true);
                $record = CatalogRevision::query()->where($this->mutations->target($entity))->lockForUpdate()->findOrFail($revision);
                $expected = (int) $data['expected'];
                $active = $data['expected_active_revision'] === null ? null : (int) $data['expected_active_revision'];
                $latest = $record->events()->reorder('sequence', 'desc')->first();
                if (($latest->sequence ?? 0) !== $expected) {
                    throw new CatalogConflict('Revision state changed. Refresh and review again.');
                }
                if ($data['action'] === 'published') {
                    $activeIds = $entity->revisions()->get()->filter(fn (CatalogRevision $candidate) => $candidate->events()->reorder('sequence', 'desc')->first()?->action === 'published')->pluck('id');
                    if ($activeIds->count() > 1 || $activeIds->first() !== $active) {
                        throw new CatalogConflict('Active publication changed. Refresh and review again.');
                    }
                }
                $this->publication->transition($user, $record, $data['action'], $data['reason'], $expected, $active);
            });
        } catch (CatalogConflict $error) {
            $this->conflict($request, $type, $id, $error);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['revision' => $error->getMessage()]);
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        Gate::authorize('catalog.edit');
        $input = $request->validate(['metadata' => 'required|array', 'reason' => 'required|string|max:4000']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $entity = $this->mutations->create($user, $type, $input['metadata'], $input['reason']);

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $entity->id]);
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        Gate::authorize('catalog.edit');
        $input = $request->validate(['metadata' => 'required|array', 'expected' => 'required|integer|min:0', 'reason' => 'required|string|max:4000']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        try {
            $this->mutations->update($user, $this->mutations->find($type, $id), (int) $input['expected'], $input['metadata'], $input['reason']);
        } catch (CatalogConflict $error) {
            $this->conflict($request, $type, $id, $error);
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }

    public function provenance(Request $request, string $type, int $id, string $command): RedirectResponse
    {
        Gate::authorize('catalog.edit');
        $common = $request->validate(['expected' => 'required|integer|min:0', 'reason' => 'required|string|max:4000']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $entity = $this->mutations->find($type, $id);
        $expected = (int) $common['expected'];
        $reason = $common['reason'];

        try {
            switch ($command) {
                case 'metadata-claim':
                    $data = $request->validate(['field' => 'required|string|max:32', 'value' => 'required']);
                    $value = $data['value'];
                    if ($data['field'] === 'duration_ms') {
                        $value = (int) $request->validate(['value' => 'required|integer|min:1|max:2147483647'])['value'];
                    }
                    if ($data['field'] === 'release_date') {
                        $date = $request->validate(['value' => 'required|array:year,month,day', 'value.year' => 'required|integer|min:1|max:9999', 'value.month' => 'nullable|integer|min:1|max:12', 'value.day' => 'nullable|integer|min:1|max:31'])['value'];
                        $value = array_map(fn ($part) => $part === null ? null : (int) $part, $date);
                    }
                    $this->mutations->addMetadataClaim($user, $entity, $expected, $data['field'], $value, $reason);
                    break;
                case 'credit':
                    abort_if($entity instanceof Artist, 404);
                    $data = $request->validate(['artist_id' => 'required|integer|min:1|exists:artists,id', 'credit_role_id' => 'required|integer|min:1|exists:credit_roles,id']);
                    $this->mutations->addCredit($user, $entity, $expected, (int) $data['artist_id'], (int) $data['credit_role_id'], $reason);
                    break;
                case 'relationship-claim':
                    $kind = $request->validate(['kind' => 'required|in:alias,release_billing,recording_billing,track_placement'])['kind'];
                    $rules = match ($kind) {
                        'alias' => ['artist_alias_id' => 'required|integer|min:1', 'asserted_alias' => 'required|string|max:255'],
                        'release_billing', 'recording_billing' => ['billed_artist_id' => 'required|integer|min:1', 'asserted_position' => 'required|integer|min:1|max:2147483647'],
                        'track_placement' => ['track_id' => 'required|integer|min:1', 'asserted_recording_id' => 'required|integer|min:1|exists:recordings,id', 'asserted_medium_no' => 'required|integer|min:1|max:2147483647', 'asserted_position' => 'required|integer|min:1|max:2147483647', 'asserted_display_title' => 'nullable|string|max:255'],
                        default => abort(422),
                    };
                    $data = $request->validate($rules);
                    $this->mutations->addRelationshipClaim($user, $entity, $expected, ['kind' => $kind] + $data, $reason);
                    break;
                case 'evidence':
                    $data = $request->validate(['claim_type' => 'required|in:metadata,relationship,credit', 'claim_id' => 'required|integer|min:1', 'source_id' => 'required|integer|min:1|exists:sources,id', 'locator' => 'required|string|max:512', 'stance' => 'required|in:supports,disputes,mentions']);
                    $claim = match ($data['claim_type']) {
                        'metadata' => MetadataClaim::query()->findOrFail((int) $data['claim_id']),
                        'relationship' => RelationshipClaim::query()->findOrFail((int) $data['claim_id']),
                        'credit' => Credit::query()->findOrFail((int) $data['claim_id']),
                        default => abort(422),
                    };
                    $source = Source::query()->findOrFail((int) $data['source_id']);
                    $this->mutations->addEvidence($user, $entity, $expected, $claim, $source, $data['locator'], $data['stance'], $reason);
                    break;
                default:
                    abort(404);
            }
        } catch (CatalogConflict $error) {
            $this->conflict($request, $type, $id, $error);
        } catch (QueryException $error) {
            if (in_array($error->errorInfo[0] ?? null, ['23505', '23514', '23503'], true)) {
                throw ValidationException::withMessages(['provenance' => 'Assertion or evidence conflicts with existing catalog data.']);
            }

            throw $error;
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }

    public function verify(Request $request, string $type, int $id): RedirectResponse
    {
        Gate::authorize('catalog.review');
        $data = $request->validate(['claim_type' => 'required|in:metadata,relationship,credit', 'claim_id' => 'required|integer|min:1', 'decision' => 'required|in:accepted,rejected', 'reason' => 'required|string|max:4000', 'token' => 'required|string|regex:/^[a-f0-9]{64}$/']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            CatalogTransaction::run(function () use ($type, $id, $data, $user) {
                $entity = $this->mutations->find($type, $id, true);
                $claim = match ($data['claim_type']) {
                    'metadata' => MetadataClaim::query()->findOrFail((int) $data['claim_id']),
                    'relationship' => RelationshipClaim::query()->findOrFail((int) $data['claim_id']),
                    'credit' => Credit::query()->findOrFail((int) $data['claim_id']),
                    default => abort(422),
                };
                abort_unless($this->mutations->target($entity) === $this->mutations->target($this->mutations->claimOwner($claim)), 404);
                $this->publication->verify($user, $claim, $data['decision'], $data['reason'], $data['token']);
            });
        } catch (CatalogConflict $error) {
            $this->conflict($request, $type, $id, $error);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['verification' => $error->getMessage()]);
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }

    public function relationship(Request $request, string $type, int $id, string $command): RedirectResponse
    {
        Gate::authorize('catalog.edit');
        $common = $request->validate(['expected' => 'required|integer|min:0', 'reason' => 'required|string|max:4000']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $entity = $this->mutations->find($type, $id);
        $expected = (int) $common['expected'];
        $reason = $common['reason'];

        try {
            switch ($command) {
                case 'alias':
                    abort_unless($entity instanceof Artist, 404);
                    $data = $request->validate(['name' => 'required|string|max:255']);
                    $this->mutations->addAlias($user, $entity, $expected, $data['name'], $reason);
                    break;
                case 'billing':
                    abort_if($entity instanceof Artist, 404);
                    $data = $request->validate(['artist_id' => 'required|integer|min:1|exists:artists,id', 'position' => 'required|integer|min:1|max:2147483647']);
                    $this->mutations->addBilling($user, $entity, $expected, (int) $data['artist_id'], (int) $data['position'], $reason);
                    break;
                case 'track':
                    abort_unless($entity instanceof Release, 404);
                    $data = $request->validate(['track_id' => 'nullable|integer|min:1', 'recording_id' => 'required|integer|min:1|exists:recordings,id', 'medium_no' => 'required|integer|min:1|max:2147483647', 'position' => 'required|integer|min:1|max:2147483647', 'display_title' => 'nullable|string|max:255']);
                    $this->mutations->saveTrack($user, $entity, $expected, isset($data['track_id']) ? (int) $data['track_id'] : null, (int) $data['recording_id'], (int) $data['medium_no'], (int) $data['position'], $data['display_title'] ?? null, $reason);
                    break;
                case 'billing-order':
                case 'track-order':
                    $trackOrder = $command === 'track-order';
                    $rules = ['rows' => 'required|array|list|min:1|max:500', 'rows.*.id' => 'required|integer|min:1|distinct', 'rows.*.position' => 'required|integer|min:1|max:2147483647'];
                    if ($trackOrder) {
                        $rules['rows.*.medium_no'] = 'required|integer|min:1|max:2147483647';
                    }
                    $data = $request->validate($rules);
                    if ($trackOrder) {
                        abort_unless($entity instanceof Release, 404);
                        $rows = [];
                        foreach ($data['rows'] as $row) {
                            $rows[] = ['id' => (int) $row['id'], 'position' => (int) $row['position'], 'medium_no' => (int) $row['medium_no']];
                        }
                        $this->mutations->reorderTracks($user, $entity, $expected, $rows, $reason);
                    } else {
                        abort_if($entity instanceof Artist, 404);
                        $rows = [];
                        foreach ($data['rows'] as $row) {
                            $rows[] = ['id' => (int) $row['id'], 'position' => (int) $row['position']];
                        }
                        $this->mutations->reorderBilling($user, $entity, $expected, $rows, $reason);
                    }
                    break;
                default:
                    abort(404);
            }
        } catch (CatalogConflict $error) {
            $this->conflict($request, $type, $id, $error);
        } catch (QueryException $error) {
            if (in_array($error->errorInfo[0] ?? null, ['23505', '23514', '23503'], true)) {
                throw ValidationException::withMessages(['relationship' => 'Relationship conflicts with existing catalog data.']);
            }

            throw $error;
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }
}
