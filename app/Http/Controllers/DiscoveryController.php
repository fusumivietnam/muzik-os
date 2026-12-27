<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CorrectionIntake;
use App\Services\Catalog\PublicCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DiscoveryController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('discovery/index', ['kind' => 'home', 'query' => '', 'items' => [], 'next' => null]);
    }

    public function search(Request $request, PublicCatalog $catalog): Response
    {
        return $this->listing($request, $catalog, null);
    }

    public function index(Request $request, PublicCatalog $catalog, string $type): Response
    {
        return $this->listing($request, $catalog, $type);
    }

    private function listing(Request $request, PublicCatalog $catalog, ?string $type): Response
    {
        $input = $request->validate(['q' => 'nullable|string|max:120', 'cursor' => 'nullable|string|max:4096']);
        $term = trim($input['q'] ?? '');
        if ($type === null && $term === '' && isset($input['cursor'])) {
            throw ValidationException::withMessages(['cursor' => 'Invalid continuation.']);
        }
        $result = $type === null && $term === ''
            ? ['items' => [], 'next' => null]
            : $catalog->browse($type, $term, $input['cursor'] ?? null);

        return Inertia::render('discovery/index', ['kind' => $type ?? 'search', 'query' => $term] + $result);
    }

    public function listening(PublicCatalog $catalog, string $type, string $id): JsonResponse
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $record = $key === false ? null : $catalog->listening($type, $key);

        return response()->json($record ?? ['message' => 'Not found.'], $record === null ? 404 : 200, ['Cache-Control' => 'no-store']);
    }

    public function show(Request $request, PublicCatalog $catalog, string $type, string $id): Response
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);
        $record = $catalog->detail($type, $key);
        abort_if($record === null, 404);

        return Inertia::render('discovery/show', ['record' => $record, 'correctionEnabled' => CorrectionIntake::enabled(), 'correctionSubmitted' => $request->session()->get('correctionSubmitted') === true]);
    }
}
