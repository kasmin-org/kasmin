<?php

namespace Tests\Webhoster;

use App\Mcp\ApiTool;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventDocument;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * Package 05: a file over MCP at the largest size a tool hands over (ApiTool::$maxFileBytes, 8 MB). The file, its base64
 * and the JSON of the answer are in memory at once – about five times the file – and stay within 128 MB. The document of an
 * event is streamed by the API, so the tool reads it in pieces.
 */
class McpFileTest extends WebhosterTestCase
{
    public function test_a_document_of_eight_mb_over_mcp(): void
    {
        $this->assertSame(8 * 1048576, ApiTool::$maxFileBytes);
        Storage::fake('local');
        $admin = $this->admin();
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        // Random bytes: a PDF does not compress, and neither does its base64.
        Storage::disk('local')->put(EventDocument::DIRECTORY.'/big.pdf', '%PDF-1.4'.random_bytes(8 * 1048576 - 8));
        $document = EventDocument::query()->create(['event_id' => $event->id, 'title' => 'Map of the area', 'path' => EventDocument::DIRECTORY.'/big.pdf']);
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'assistant', ['events:read'], true)['plain'];

        $answer = $this->measure('Document of an event, 8 MB, over MCP (embedded resource, base64)', fn () => $this->withToken($mcp)
            ->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'download_event_document', 'arguments' => ['id' => $document->id]]])->assertOk());
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        $this->assertSame(8 * 1048576, strlen((string) base64_decode((string) $answer->json('result.content.1.resource.blob'), true)));
    }
}
