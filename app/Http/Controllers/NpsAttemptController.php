<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateNpsAttemptRequest;
use App\Services\Nps\CreateNpsAttemptService;
use Illuminate\Http\JsonResponse;

class NpsAttemptController extends Controller
{
    public function store(CreateNpsAttemptRequest $request, CreateNpsAttemptService $service): JsonResponse
    {
        $result = $service->createUrl($request->toData());
        $attempt = $result['attempt'];

        return response()->json([
            'attempt_id' => $attempt->id,
            'uuid' => $result['uuid'],
            'url' => $result['url'],
        ], 201);
    }
}
