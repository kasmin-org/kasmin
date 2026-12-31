<?php

namespace App\Http\Controllers\Api;

use App\Support\Accounting\Accounting;
use App\Support\Api\ApiContext;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\JsonResponse;

class MeController extends ApiController
{
    /**
     * The token in use: name, scopes, expiry and the person it acts for; which functions are switched on (features: what is off
     * answers 409 and has no MCP tool), the level of AI processing and whether the mails of this token wait for an approval.
     */
    public function show(): JsonResponse
    {
        $token = ApiContext::token();

        return response()->json(['data' => [
            'token' => $token?->name, 'scopes' => $token->scopes ?? [], 'mcp' => $token?->mcp, 'health_data' => $token?->health_data, 'expires_at' => $token?->expires_at?->toIso8601String(),
            'person' => $token?->person !== null ? ['id' => $token->person->public_id, 'name' => $token->person->fullName()] : null, 'version' => config('kasmin.version'),
            'features' => [
                'accounting' => Accounting::used(), 'cost_centers' => Accounting::used() && Accounting::costCenters(), 'funds' => Accounting::used() && Accounting::funds(),
                'budgets' => Accounting::budgets(), 'expenses' => Accounting::expenses(), 'balance_sheet' => Accounting::balanceSheet(),
                'letters' => Letters::used(), 'children' => Children::used(), 'webhooks' => Webhooks::used(),
            ],
            'ai_processing' => (string) Settings::get('ai_processing'), 'hold_mails' => (bool) $token?->hold_mails,
        ]]);
    }
}
