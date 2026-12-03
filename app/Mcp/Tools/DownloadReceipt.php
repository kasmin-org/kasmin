<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('download_receipt')]
#[Description('The receipt file of a booking (photo or PDF as it was uploaded, e.g. of a supplier invoice or an expense claim; get_booking says has_receipt_file). A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). Every view is recorded in the audit log. The file goes to the provider of the assistant: only when the human asks for it. An error without a file or after its retention period.')]
#[IsReadOnly]
class DownloadReceipt extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/bookings/{booking}/receipt'];

    protected string $scope = 'finance:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['booking' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the booking')->required(),
        ];
    }
}
