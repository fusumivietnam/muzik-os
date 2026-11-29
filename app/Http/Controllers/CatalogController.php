<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\CatalogMutationEvent;
use App\Models\Recording;
use App\Models\Release;
use App\Models\User;
use App\Services\Catalog\CatalogConflict;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use App\Services\Catalog\PublicationService;
use Illuminate\Database\QueryException;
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
            $query->where($field, 'ilike', '%'.$q.'%');
        }

        return Inertia::render('catalog/index', [
            'type' => $type,
            'q' => $q,
            'records' => $query->orderBy('id')->paginate(25)->withQueryString(),
            'canEdit' => Gate::allows('catalog.edit'),
        ]);
    }

    public function show(string $type, int $id): Response
    {
        Gate::authorize('catalog.view');

        return CatalogTransaction::run(function () use ($type, $id) {
            $entity = $this->mutations->find($type, $id, true);

            return Inertia::render('catalog/show', [
                'type' => $type,
                'id' => $entity->id,
                'working' => $this->mutations->snapshot($entity),
                'sequence' => $this->mutations->sequence($entity),
                'history' => CatalogMutationEvent::query()
                    ->where($this->mutations->target($entity))
                    ->orderByDesc('sequence')
                    ->limit(25)
                    ->get(['sequence', 'actor_id', 'action', 'reason', 'occurred_at']),
                'published' => $this->publication->eligibleProjection($entity),
                'canEdit' => Gate::allows('catalog.edit'),
            ]);
        });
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
            abort(409, $error->getMessage());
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
            abort(409, $error->getMessage());
        } catch (QueryException $error) {
            if (in_array($error->errorInfo[0] ?? null, ['23505', '23514', '23503'], true)) {
                throw ValidationException::withMessages(['relationship' => 'Relationship conflicts with existing catalog data.']);
            }

            throw $error;
        }

        return redirect()->route('catalog.show', ['type' => $type, 'id' => $id]);
    }
}
