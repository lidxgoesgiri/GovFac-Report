<?php

namespace App\Modules\CallTranscript\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CallTranscript\Services\CallOwnerGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CallAccessController extends Controller
{
    /**
     * GET /api/v1/calls/access
     *
     * Tells the frontend whether to show the call transcript menu to the signed-in user.
     */
    public function __invoke(Request $request, CallOwnerGate $gate): JsonResponse
    {
        return response()->json(['data' => ['owner' => $gate->isOwner($request->user())]]);
    }
}
