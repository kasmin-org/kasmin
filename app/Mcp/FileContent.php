<?php

namespace App\Mcp;

use InvalidArgumentException;
use Laravel\Mcp\Server\Concerns\HasMeta;
use Laravel\Mcp\Server\Contracts\Content;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;

/**
 * A file in the answer of a tool (package 05): an embedded resource of MCP (content type "resource", in every protocol
 * version the server speaks), with the address of the same file in the REST API as its uri, the media type and either the
 * text (CSV) or the bytes as base64 (blob). laravel/mcp offers no embedded resource for tools, so this is one of its own.
 * The content comes already encoded, so the bytes of the file are not kept twice while the answer is built.
 */
class FileContent implements Content
{
    use HasMeta;

    /** @param  string  $content  the text of a text file, or the bytes of any other file already as base64 */
    public function __construct(private string $uri, private string $mimeType, private string $content, private bool $isText)
    {
        //
    }

    /** @return array<string, mixed> */
    public function toTool(Tool $tool): array
    {
        return $this->toArray();
    }

    /** @return array<string, mixed> */
    public function toPrompt(Prompt $prompt): array
    {
        return $this->toArray();
    }

    /** @return array<string, mixed> */
    public function toResource(Resource $resource): array
    {
        throw new InvalidArgumentException('A file of a tool is not a resource of the server.');
    }

    public function __toString(): string
    {
        return $this->uri;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->mergeMeta([
            'type' => 'resource',
            'resource' => ['uri' => $this->uri, 'mimeType' => $this->mimeType, ($this->isText ? 'text' : 'blob') => $this->content],
        ]);
    }
}
