<?php

namespace App\Http\Controllers;

use App\Models\CorrectionProposal;
use App\Models\User;
use App\Services\Catalog\CatalogConflict;
use App\Services\Catalog\CorrectionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CorrectionController extends Controller
{
    public function __construct(private CorrectionService $service) {}

    private function key(string $id): int
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return $key;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('catalog.review');

        return $user;
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $component, array $props): Response
    {
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function missing(): JsonResponse
    {
        return response()->json(['message' => 'Not found.'], 404, ['Cache-Control' => 'no-store']);
    }

    private function invalid(): JsonResponse
    {
        return response()->json(['message' => 'Invalid correction input.'], 422, ['Cache-Control' => 'no-store']);
    }

    private function conflict(): JsonResponse
    {
        return response()->json(['message' => 'Refresh the correction context.'], 409, ['Cache-Control' => 'no-store']);
    }

    public function form(Request $request, string $type, string $id): Response
    {
        try {
            $form = $this->service->form($type, $this->key($id), $request->session()->getId());
        } catch (ModelNotFoundException|NotFoundHttpException) {
            return $this->missing();
        }

        return $this->page($request, 'corrections/form', ['form' => $form]);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        abort_if(strlen($request->getContent()) > 16384, 413);
        abort_unless($request->isJson() && $request->query() === [], 422);

        return $request->json()->all();
    }

    public function submit(Request $request, string $type, string $id): Response
    {
        try {
            $key = $this->key($id);
            $body = $this->body($request);
            $this->service->submit($type, $key, $request->session()->getId(), $body);
        } catch (ModelNotFoundException|NotFoundHttpException) {
            return $this->missing();
        } catch (ValidationException) {
            return $this->invalid();
        } catch (CatalogConflict) {
            return $this->conflict();
        }

        return redirect()->route('discovery.show', ['type' => $type, 'id' => $key], 303)
            ->with('correctionSubmitted', true)->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): Response
    {
        $this->actor($request);
        $filter = $request->query('status', 'pending');
        $cursor = $request->query('before');
        if (! in_array($filter, ['pending', 'accepted', 'rejected', 'all'], true)
            || ($cursor !== null && (! is_string($cursor) || filter_var($cursor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false))) {
            return $this->invalid();
        }
        $query = CorrectionProposal::query()->select(['id', 'submitted_revision_id', 'category', 'submitted_at'])
            ->with(['submittedRevision:id,artist_id,release_id,recording_id', 'reviewEvent:id,proposal_id,decision']);
        if ($filter === 'pending') {
            $query->whereDoesntHave('reviewEvent');
        } elseif ($filter !== 'all') {
            $query->whereHas('reviewEvent', fn ($query) => $query->where('decision', $filter));
        }
        if ($cursor !== null) {
            $query->where('id', '<', (int) $cursor);
        }
        $rows = $query->orderByDesc('id')->limit(21)->get();
        $items = [];
        foreach ($rows->take(20) as $row) {
            $revision = $row->submittedRevision;
            abort_if($revision === null, 409);
            $target = match (true) {
                $revision->artist_id !== null => ['type' => 'artists', 'id' => $revision->artist_id],
                $revision->release_id !== null => ['type' => 'releases', 'id' => $revision->release_id],
                default => ['type' => 'recordings', 'id' => $revision->recording_id],
            };
            $items[] = ['id' => $row->id, 'category' => $row->category, 'target' => $target,
                'submitted_at' => $row->submitted_at->toIso8601String(), 'status' => $row->reviewEvent->decision ?? 'pending'];
        }

        return $this->page($request, 'corrections/index', [
            'items' => $items,
            'status' => $filter,
            'next' => $rows->count() > 20 ? (string) $items[19]['id'] : null,
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $detail = $this->service->detail($this->actor($request), $this->key($id), $request->session()->getId());

        return $this->page($request, 'corrections/show', ['correction' => $detail]);
    }

    public function decide(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $key = $this->key($id);
        try {
            $this->service->decide($actor, $key, $request->session()->getId(), $this->body($request));
        } catch (ValidationException) {
            return $this->invalid();
        } catch (CatalogConflict) {
            return $this->conflict();
        }

        return redirect()->route('corrections.show', ['id' => $key], 303)->header('Cache-Control', 'no-store');
    }
}
