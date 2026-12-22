<?php

namespace Tests\Support;

/**
 * The tools an MCP token is offered (all pages of tools/list).
 */
trait ListsMcpTools
{
    /** @return list<string> */
    protected function offeredTools(string $token): array
    {
        $names = [];
        $cursor = null;
        do {
            $page = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : []])->assertOk();
            $tools = $page->json('result.tools');
            foreach (is_array($tools) ? $tools : [] as $tool) {
                $name = is_array($tool) ? ($tool['name'] ?? null) : null;
                if (is_string($name)) {
                    $names[] = $name;
                }
            }
            $next = $page->json('result.nextCursor');
            $cursor = is_string($next) && $next !== '' ? $next : null;
        } while ($cursor !== null);

        return $names;
    }
}
