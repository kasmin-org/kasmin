<?php

namespace App\Mcp;

use Laravel\Mcp\Response;

/** The answer of a tool that carries a file (package 05): laravel/mcp builds its answers only through its own factories. */
final class FileResponse extends Response
{
    public static function file(string $uri, string $mimeType, string $content, bool $isText): self
    {
        return new self(new FileContent($uri, $mimeType, $content, $isText));
    }
}
