<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('propose_left_out_again')]
#[Description('"Propose the ones left out again": an approval automation that remembers the items an approver left out (fees of a period, end of memberships on non-payment) forgets them, so its next list proposes them again if they are still due. Nothing is done by it – each item still needs an approval. The field left_out of an automation (get_automation) counts them. Answers how many were forgotten.')]
class ProposeLeftOutAgain extends ApiTool
{
    public const ENDPOINT = ['POST', '/automations/{automation}/left-out/propose-again'];

    protected string $scope = 'automations:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'automation'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'automation' => $schema->string()->description('id or exact name of the automation, see list_automations')->required(),
        ];
    }
}
