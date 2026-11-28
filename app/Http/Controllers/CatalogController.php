<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\Recording;
use App\Models\Release;
use App\Models\User;
use App\Services\Catalog\CatalogConflict;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\PublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        $entity = $this->mutations->find($type, $id);

        return Inertia::render('catalog/show', [
            'type' => $type,
            'id' => $entity->id,
            'working' => $this->mutations->snapshot($entity),
            'sequence' => $this->mutations->sequence($entity),
            'published' => $this->publication->eligibleProjection($entity),
            'canEdit' => Gate::allows('catalog.edit'),
        ]);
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
}
