<?php

namespace App\Http\Controllers;

use App\Support\LegalNotices;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function show(Request $request): Response
    {
        $notice = LegalNotices::notice($request->path());
        abort_if($notice === null, 404);

        return Inertia::render('discovery/legal', ['notice' => $notice]);
    }
}
