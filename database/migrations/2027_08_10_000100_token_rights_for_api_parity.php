<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.40 (Q41, parity of REST and MCP): what a token may do depends on the token only, no longer on the way it comes in.
 *
 * - The switch "Health and safety data" of a token (safety_data): health:read and health:write count only with it. An
 *   existing token keeps what it could do via MCP: a token for AI assistants gets it only while the setting "AI
 *   processing allowed" is "All data"; any other token gets it when it has one of the two scopes (as before via REST).
 * - The new scope finance:sepa (SEPA files of payouts and supplier payments): existing tokens without the switch "May be
 *   used by AI assistants" that have finance:write get it (as before via REST); tokens for AI assistants never made a
 *   SEPA file via MCP and do not get it.
 *
 * Runs once: the column is only added when it is missing, and the scopes only then.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_tokens') || Schema::hasColumn('api_tokens', 'safety_data')) {
            return;
        }
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->boolean('safety_data')->default(false)->after('mcp');
        });
        $allData = Schema::hasTable('system_meta') && DB::table('system_meta')->where('key', 'ai_processing')->value('value') === 'all';
        foreach (DB::table('api_tokens')->orderBy('id')->get(['id', 'scopes', 'mcp']) as $token) {
            $scopes = json_decode((string) $token->scopes, true);
            $scopes = is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : [];
            $ai = (bool) $token->mcp;
            $safety = array_intersect($scopes, ['health:read', 'health:write']) !== [] && (! $ai || $allData);
            if (! $ai && in_array('finance:write', $scopes, true) && ! in_array('finance:sepa', $scopes, true)) {
                $scopes[] = 'finance:sepa';
            }
            DB::table('api_tokens')->where('id', $token->id)->update(['safety_data' => $safety, 'scopes' => json_encode($scopes)]);
        }
    }
};
