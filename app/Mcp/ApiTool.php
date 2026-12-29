<?php

namespace App\Mcp;

use App\Http\Middleware\SwitchedFunction;
use App\Support\Api\ApiContext;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An MCP tool that calls the REST API v1 internally with the same token: same scopes, validation and audit
 * log. The internal call is marked as MCP (request attribute, cannot be set by clients), so the audit log shows
 * "mcp" and the setting "AI processing allowed" applies. A tool is only listed if the token has its scope.
 * Every tool names the endpoint it calls in ENDPOINT, so that a test can show that no endpoint is forgotten.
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
     * Whether the endpoint answers with a file and the tool hands it over (every file of the REST API, decided by
     * the product owner): such a tool calls callFileEndpoint(); every other tool refuses an answer that is a file.
     */
    protected bool $givesFile = false;

    /**
     * The largest file a tool hands over, in bytes. The file, its base64 and the JSON of the answer are in memory at once
     * (about five times the file, docs/api/ai-assistants.md): 8 MB stay within the 128 MB of a small web hosting. A larger file
     * is refused with a hint to REST, which streams it. Static, so that a test can lower it.
     */
    public static int $maxFileBytes = 8 * 1048576;

    public function shouldRegister(): bool
    {
        foreach ($this->alsoNeeds as $scope) {
            if (! ApiContext::allows($scope)) {
                return false;
            }
        }

        if ($this->scope !== '' && ! ApiContext::allows($this->scope) && ($this->orScope === '' || ! ApiContext::allows($this->orScope))) {
            return false;
        }

        return $this->switchedOn();
    }

    /**
     * Whether the function of the endpoint is switched on. Read from the middleware of its route (SwitchedFunction: accounting and
     * its parts, letters, legal guardians), so a function that is closed in REST has no tool either, and a new route needs nothing more.
     */
    private function switchedOn(): bool
    {
        $route = self::routeOf(static::ENDPOINT);
        if ($route === null) {
            return true;
        }
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            [$class, $part] = array_pad(explode(':', $middleware, 2), 2, '');
            if (is_subclass_of($class, SwitchedFunction::class) && $class::reason($part) !== null) {
                return false;
            }
        }

        return true;
    }

    /** @var \WeakMap<object, array<string, Route>>|null route of REST v1 by "METHOD uri", per route collection (one per application) */
    private static ?\WeakMap $routes = null;

    /**
     * @param  array{string, string}  $endpoint
     */
    private static function routeOf(array $endpoint): ?Route
    {
        $collection = Routes::getRoutes();
        self::$routes ??= new \WeakMap;
        if (! isset(self::$routes[$collection])) {
            $map = [];
            foreach ($collection->getRoutes() as $route) {
                if (str_starts_with($route->uri(), 'api/v1/')) {
                    foreach ($route->methods() as $method) {
                        $map[$method.' '.substr($route->uri(), 6)] = $route;
                    }
                }
            }
            self::$routes[$collection] = $map;
        }

        return self::$routes[$collection][$endpoint[0].' '.$endpoint[1]] ?? null;
    }

    /**
     * The schema of the tool; a tool that writes also takes idempotency_key (every writing tool, one place).
     *
     * @return array{name: string, title?: string|null, description?: string|null, inputSchema?: array<string, mixed>, outputSchema?: array<string, mixed>, annotations?: array<string, mixed>, _meta?: array<string, mixed>}
     */
    public function toArray(): array
    {
        $array = parent::toArray();
        if (static::ENDPOINT[0] !== 'GET' && static::ENDPOINT[0] !== '' && is_array($array['inputSchema'] ?? null)) {
            $properties = (array) ($array['inputSchema']['properties'] ?? []);
            $properties['idempotency_key'] ??= ['type' => 'string', 'maxLength' => 200, 'description' => 'optional: a key you make up for this change (e.g. a UUID). Send the same key again when you repeat the call after a timeout or an error without an answer: the change is then made once and the first answer comes back.'];
            $array['inputSchema']['properties'] = $properties;
        }

        return $array;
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
        [$method, $path, $args] = $this->route($args, $names);

        return $this->call($method, $path, $args);
    }

    /**
     * Calls the endpoint of a tool that hands over a file ($givesFile): the file as an embedded resource with its data
     * in a text before it, or the refusal of the API as an error.
     *
     * @param  array<string, mixed>  $args
     * @param  array<string, string>  $names
     */
    protected function callFileEndpoint(array $args, array $names = []): Response|ResponseFactory
    {
        [$method, $path, $args] = $this->route($args, $names);
        $response = $this->send($method, $path, $args);
        if ($response->getStatusCode() < 400 && self::isFile($response)) {
            // The same file via REST: lists in the query as the API takes them, separated by commas.
            $query = array_map(fn ($value) => is_array($value) ? implode(',', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)) : $value, $args);

            return $this->file($response, url('/api/v1'.$path).($method === 'GET' && $query !== [] ? '?'.http_build_query($query) : ''));
        }

        return $this->answer($response);
    }

    /**
     * The path of the endpoint with its placeholders filled from the arguments, and the arguments left.
     *
     * @param  array<string, mixed>  $args
     * @param  array<string, string>  $names
     * @return array{string, string, array<string, mixed>}
     */
    private function route(array $args, array $names): array
    {
        [$method, $uri] = static::ENDPOINT;
        $path = (string) preg_replace_callback('/\{(\w+)\}/', function (array $match) use (&$args, $names): string {
            $name = $names[$match[1]] ?? $match[1];
            $value = $args[$name] ?? '';
            unset($args[$name]);

            return rawurlencode(is_scalar($value) ? (string) $value : '');
        }, $uri);

        return [$method, $path, $args];
    }

    /**
     * Records are named by their id or exact name in the argument $name.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function withRecord(array $args, string $name): array
    {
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
        $response = $this->send($method, $path, $data);
        // A tool that is not made for files refuses one instead of reading it into memory; the tools of the
        // files ($givesFile) call callFileEndpoint().
        if (self::isFile($response) && $response->getStatusCode() < 400) {
            return Response::error('The API answered with a file. This tool does not give files over MCP: use the tool made for the file, the admin interface or REST.');
        }

        return $this->answer($response);
    }

    /**
     * The REST request of the tool, with the same token, marked as MCP for the audit log.
     *
     * @param  array<string, mixed>  $data
     */
    private function send(string $method, string $path, array $data): SymfonyResponse
    {
        $outer = request();
        // The key of the call (argument idempotency_key of a writing tool) goes on as the header of REST: a repetition, e.g. after a
        // timeout, gets the first answer and creates nothing twice.
        unset($data['idempotency_key']);
        $key = $outer->input('params.arguments.idempotency_key');
        $server = [
            'HTTP_AUTHORIZATION' => (string) $outer->header('Authorization'),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => $outer->ip(),
        ];
        if ($method !== 'GET' && is_string($key) && $key !== '') {
            $server['HTTP_IDEMPOTENCY_KEY'] = $key;
        }
        $sub = HttpRequest::create('/api/v1'.$path, $method, $method === 'GET' ? $data : [], [], [], $server, $method === 'GET' ? null : (string) json_encode($data));
        $sub->attributes->set('kasmin_channel', 'mcp');
        $sub->attributes->set('kasmin_call_counted', true); // /mcp has counted this call against the limit already
        $token = ApiContext::token();
        $viaMcp = ApiContext::viaMcp();
        try {
            return app()->handle($sub);
        } finally {
            app()->instance('request', $outer);
            ApiContext::set($token, $viaMcp);
        }
    }

    /** The JSON answer of the API as the text of the tool, a refusal as its error. */
    private function answer(SymfonyResponse $response): Response
    {
        $body = (string) $response->getContent();
        if ($response->getStatusCode() >= 400) {
            $decoded = json_decode($body, true);

            return Response::error('HTTP '.$response->getStatusCode().': '.(is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : substr($body, 0, 500)));
        }

        return Response::text($body);
    }

    /** Whether an answer of the API is a file: streamed, from the disk, or anything but JSON. */
    private static function isFile(SymfonyResponse $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type'));

        return $response instanceof BinaryFileResponse || $response instanceof StreamedResponse || ($type !== '' && ! str_contains($type, 'json'));
    }

    /**
     * A file of the API for a tool made for it: a text with file_name, content_type, size, encoding and the
     * REST address (uri), then the file as an embedded resource – a CSV as text, everything else as base64. A file over
     * $maxFileBytes is refused before it is read into memory (from the disk or streamed) with a hint to REST.
     */
    private function file(SymfonyResponse $response, string $uri): Response|ResponseFactory
    {
        if (! $this->givesFile) {
            return Response::error('The API answered with a file. This tool does not give files over MCP: use the tool made for the file, the admin interface or REST.');
        }
        $type = (string) $response->headers->get('Content-Type');
        if ($type === '' && $response instanceof BinaryFileResponse) {
            $type = (string) $response->getFile()->getMimeType();
        }
        $mime = strtolower(trim(explode(';', $type)[0])) ?: 'application/octet-stream';
        $limit = self::$maxFileBytes;
        [$body, $size] = self::bytes($response, $limit);
        if ($body === null) {
            return Response::error('The file has '.number_format($size / 1048576, 1).' MB, more than MCP hands over ('.number_format($limit / 1048576, 1).' MB): download it via REST (GET '.$uri.') or in the admin interface.');
        }
        $name = self::fileName((string) $response->headers->get('Content-Disposition'));
        $isText = str_starts_with($mime, 'text/') && mb_check_encoding($body, 'UTF-8');
        if ($isText) {
            $body = str_starts_with($body, "\xEF\xBB\xBF") ? substr($body, 3) : $body; // the mark for spreadsheet programs
        } else {
            $body = base64_encode($body); // the bytes are not kept a second time
        }
        $data = ['file_name' => $name, 'content_type' => $mime, 'size' => $size, 'encoding' => $isText ? 'text' : 'base64', 'uri' => $uri];
        // What the API says about the file in its headers: parts of letters and labels, labels without an address.
        foreach ($response->headers->all() as $header => $values) {
            if (preg_match('/^x-(letters|labels)-(total|parts|missing)$/', $header, $m) === 1) {
                $data[$m[1].'_'.$m[2]] = (int) ($values[0] ?? 0);
            }
        }

        return Response::make([Response::json(['data' => $data]), FileResponse::file($uri, $mime, $body, $isText)]);
    }

    /**
     * The bytes of the file and its size; null for the bytes when it has more than $limit bytes. A file from the disk is
     * measured before it is read; a streamed one is read in pieces of 64 KB and dropped once it is too large.
     *
     * @return array{?string, int}
     */
    private static function bytes(SymfonyResponse $response, int $limit): array
    {
        if ($response instanceof BinaryFileResponse) {
            $path = $response->getFile()->getPathname();
            $size = (int) filesize($path);

            return [$size > $limit ? null : (string) file_get_contents($path), $size];
        }
        if ($response instanceof StreamedResponse) {
            $body = '';
            $size = 0;
            ob_start(function (string $chunk) use (&$body, &$size, $limit): string {
                $size += strlen($chunk);
                $body = $size > $limit ? '' : $body.$chunk;

                return '';
            }, 65536);
            try {
                $response->sendContent();
            } finally {
                ob_end_flush(); // the rest through the callback above, which passes nothing on
            }

            return [$size > $limit ? null : $body, $size];
        }
        $body = (string) $response->getContent();

        return [strlen($body) > $limit ? null : $body, strlen($body)];
    }

    /** The file name of a Content-Disposition header (filename* in UTF-8 first). */
    private static function fileName(string $disposition): string
    {
        if (preg_match("/filename\\*=(?:UTF-8|utf-8)''([^;]+)/", $disposition, $m) === 1) {
            return rawurldecode(trim($m[1]));
        }
        if (preg_match('/filename="?([^";]+)"?/', $disposition, $m) === 1) {
            return trim($m[1]);
        }

        return 'file';
    }

    /**
     * @return array<string, mixed>
     */
    protected function args(Request $request): array
    {
        return array_filter($request->all(), fn ($v) => $v !== null && $v !== '');
    }
}
