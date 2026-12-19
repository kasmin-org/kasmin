<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_mailing_file')]
#[Description('Attaches a file to the draft of a mailing: PDF, JPEG or PNG, at most 5 MB, five files per mailing. A document of an event that is in Kasmin already is better named in documents (create_mailing, update_mailing).')]
class AddMailingFile extends ApiTool
{
    public const ENDPOINT = ['POST', '/mailings/{mailing}/files'];

    protected string $scope = 'mail:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['mailing' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('mailing id from list_mailings')->required(),
            'file_name' => $schema->string()->description('name of the file, e.g. packing-list.pdf; the recipients see it')->required(),
            'content' => $schema->string()->description('the file in base64')->required(),
        ];
    }
}
