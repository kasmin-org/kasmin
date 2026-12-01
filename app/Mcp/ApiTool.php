<?php

namespace App\Mcp;

use App\Support\Api\ApiContext;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An MCP tool that calls the REST API v1 internally with the same token (X04): same scopes, validation and audit
 * log. The internal call is marked as MCP (request attribute, cannot be set by clients), so the audit log shows
 * "mcp" and the setting "AI processing allowed" applies (MI12). A tool is only listed if the token has its scope.
 * Every tool names the endpoint it calls in ENDPOINT, so that a test can show that no endpoint is forgotten (AP01).
 */
abstract class ApiTool extends Tool
{
    /**
     * Method and route of the REST API v1 this tool calls: the URI exactly as in routes/api.php, without "v1".
     *
     * @var array{string, string}
     */
    public const ENDPOINT = ['', ''];

    /** Scope the token needs for this tool. */
    protected string $scope = '';

    /**
     * A scope that serves instead of $scope, where the endpoint takes one of two (e.g. the letters: mail or finance).
     */
    protected string $orScope = '';

    /**
     * Scopes the endpoint needs in addition; the tool is only listed with all of them.
     *
     * @var list<string>
     */
    protected array $alsoNeeds = [];

    /**
     * A tool that hands over a PDF of the API as base64 (0.46: only download_letters_pdf, decided by the product owner):
     * the largest file in bytes; 0 for every other tool – their answers that are files are refused (review 0.46). The file,
     * its base64 and the JSON of the answer are in memory at once (about five times the file): 8 MB stays within 128 MB.
     */
    protected int $maxFileBytes = 0;

    public function shouldRegister(): bool
    {
        foreach ($this->alsoNeeds as $scope) {
            if (! ApiContext::allows($scope)) {
                return false;
            }
        }

        return $this->scope === '' || ApiContext::allows($this->scope) || ($this->orScope !== '' && ApiContext::allows($this->orScope));
    }

    /**
     * Calls the endpoint of the tool. The placeholders of the route are filled from the arguments ($names:
     * placeholder => name of the argument, when they differ); the other arguments are the query or the body.
     *
     * @param  array<string, mixed>  $args
     * @param  array<string, string>  $names
     */
    protected function callEndpoint(array $args, array $names = []): Response
    {
        [$method, $uri] = static::ENDPOINT;
        $path = (string) preg_replace_callback('/\{(\w+)\}/', function (array $match) use (&$args, $names): string {
            $name = $names[$match[1]] ?? $match[1];
            $value = $args[$name] ?? '';
            unset($args[$name]);

            return rawurlencode(is_scalar($value) ? (string) $value : '');
        }, $uri);

        return $this->call($method, $path, $args);
    }

    /**
     * Records are named by their id or exact name in the argument $name (B8); clients of older versions sent their key
     * in the argument "key", which is still understood.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function withRecord(array $args, string $name): array
    {
        if (! array_key_exists($name, $args) && array_key_exists('key', $args)) {
            $args[$name] = $args['key'];
        }
        unset($args['key']);
        if (is_int($args[$name] ?? null)) {
            $args[$name] = (string) $args[$name];
        }

        return $args;
    }

    /**
     * The arguments, with the optional fields named in "clear" set to null: empty values are left out of the
     * arguments, so a field is emptied by name.
     *
     * @param  list<string>  $clearable
     * @return array<string, mixed>
     */
    protected function argsWithClear(Request $request, array $clearable): array
    {
        $args = $this->args($request);
        unset($args['clear']);
        foreach ((array) ($request->get('clear') ?? []) as $field) {
            if (is_string($field) && in_array($field, $clearable, true) && ! array_key_exists($field, $args)) {
                $args[$field] = null;
            }
        }

        return $args;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function call(string $method, string $path, array $data = []): Response
    {
        $outer = request();
        $sub = HttpRequest::create('/api/v1'.$path, $method, $method === 'GET' ? $data : [], [], [], [
            'HTTP_AUTHORIZATION' => (string) $outer->header('Authorization'),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => $outer->ip(),
        ], $method === 'GET' ? null : (string) json_encode($data));
        $sub->attributes->set('kasmin_channel', 'mcp');
        $token = ApiContext::token();
        $viaMcp = ApiContext::viaMcp();
        try {
            $response = app()->handle($sub);
        } finally {
            app()->instance('request', $outer);
            ApiContext::set($token, $viaMcp);
        }
        // Files over MCP (review 0.46): a PDF holds names, addresses, invoices and goes through the assistant to its provider.
        // Only a tool made for it (maxFileBytes) hands one over, a PDF from the disk up to its size; every other tool refuses
        // an answer that is a file instead of reading it into memory (the endpoints of files are in McpParityTest::NOT_FOR_MCP).
        $type = strtolower((string) $response->headers->get('Content-Type'));
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse
            || ($type !== '' && ! str_contains($type, 'json') && ! str_starts_with($type, 'text/'))) {
            return $this->file($response, $type);
        }
        $body = (string) $response->getContent();
        if ($response->getStatusCode() >= 400) {
            $decoded = json_decode($body, true);

            return Response::error('HTTP '.$response->getStatusCode().': '.(is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : substr($body, 0, 500)));
        }

        return Response::text($body);
    }

    /**
     * An answer of the API that is a file: as base64 in JSON for a tool made for it (a tool answer cannot carry a blob,
     * laravel/mcp refuses it), only a PDF from the disk and only up to maxFileBytes; otherwise an error.
     *
     * @param  \Symfony\Component\HttpFoundation\Response  $response
     */
    private function file($response, string $type): Response
    {
        if ($this->maxFileBytes <= 0 || ! $response instanceof BinaryFileResponse || ! str_starts_with($type, 'application/pdf')) {
            return Response::error('The API answered with a file. This tool does not give files over MCP: the human downloads it in the admin interface or via REST.');
        }
        $path = $response->getFile()->getPathname();
        $size = (int) filesize($path);
        if ($size > $this->maxFileBytes) {
            return Response::error('The file has '.round($size / 1048576, 1).' MB, more than MCP hands over ('.intdiv($this->maxFileBytes, 1048576).' MB): download it via REST or in the admin interface.');
        }
        $body = (string) file_get_contents($path);
        $name = preg_match('/filename="?([^";]+)"?/', (string) $response->headers->get('Content-Disposition'), $m) === 1 ? $m[1] : 'file.pdf';

        return Response::json(['data' => ['file_name' => $name, 'content_type' => 'application/pdf', 'size' => strlen($body), 'base64' => base64_encode($body)]]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function args(Request $request): array
    {
        return array_filter($request->all(), fn ($v) => $v !== null && $v !== '');
    }
}
