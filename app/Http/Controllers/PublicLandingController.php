<?php

namespace App\Http\Controllers;

use App\Services\Landing\LandingService;
use Inertia\Inertia;
use Inertia\Response;

class PublicLandingController extends Controller
{
    public function __invoke(LandingService $landing): Response
    {
        return Inertia::render('Landing', [
            ...$landing->data(),
            'isAuthenticated' => auth()->check(),
        ]);
    }
}
