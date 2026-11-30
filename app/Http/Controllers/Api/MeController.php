<?php

namespace App\Http\Controllers\Api;

use App\Support\Api\ApiContext;
use Illuminate\Http\JsonResponse;

class MeController extends ApiController
{
    /** The token in use: name, scopes, expiry and the person it acts for. */
    public function show(): JsonResponse
    {
        $token = ApiContext::token();

        return response()->json(['data' => [
            'token' => $token?->name, 'scopes' => $token->scopes ?? [], 'mcp' => $token?->mcp, 'safety_data' => $token?->safety_data, 'expires_at' => $token?->expires_at?->toIso8601String(),
            'person' => $token?->person !== null ? ['id' => $token->person->public_id, 'name' => $token->person->fullName()] : null, 'version' => config('kasmin.version'),
        ]]);
    }
}
