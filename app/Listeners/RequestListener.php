<?php

namespace App\Listeners;

use App\Models\DebugLog;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\File;

// Part of this code is from the Laravel Telescope package
class RequestListener
{
    private const hiddenParamaters = [
        'authorization', 'password', 'password_confirmation',
        // Credentials used by server/gateway APIs (e.g. DirectAdmin passwd, LogicBoxes api-key)
        'passwd', 'passwd2', 'pass', 'api-key', 'api_key', 'apikey', 'key', 'secret', 'client_secret', 'token', 'access_token',
        // Virtualizor sends its admin credentials in the query string
        'adminapikey', 'adminapipass',
    ];

    /**
     * Words that mark a key as a credential wherever they appear in it (refresh_token, x-api-key, set-cookie, ...)
     */
    private const sensitiveWords = [
        'pass', 'passwd', 'password', 'secret', 'token', 'key', 'apikey', 'authorization', 'cookie', 'signature', 'credential', 'credentials',
    ];

    /**
     * Handle the event.
     *
     * @param  object  $event
     * @return void
     */
    public function handle(ConnectionFailed|ResponseReceived $event)
    {
        if (!config('settings.debug', false)) {
            return;
        }
        if ($event instanceof ConnectionFailed) {
            $this->recordFailedRequest($event);
        } elseif ($event instanceof ResponseReceived) {
            $this->recordResponse($event);
        }
    }

    /**
     * Record a HTTP Client connection failed request event.
     *
     * @return void
     */
    public function recordFailedRequest(ConnectionFailed $event)
    {
        DebugLog::create([
            'type' => 'http',
            'context' => $this->encodeContext([
                'method' => $event->request->method(),
                'url' => $this->url($event->request->url()),
                'headers' => $this->headers($event->request->headers()),
                'payload' => $this->payload($this->input($event->request)),
                'response' => 'Connection Failed',
            ]),
        ]);
    }

    /**
     * Record a HTTP Client response.
     *
     * @return void
     */
    public function recordResponse(ResponseReceived $event)
    {
        DebugLog::create([
            'type' => 'http',
            'context' => $this->encodeContext([
                'method' => $event->request->method(),
                'url' => $this->url($event->request->url()),
                'headers' => $this->headers($event->request->headers()),
                'payload' => $this->payload($this->input($event->request)),
                'response_status' => $event->response->status(),
                'response_headers' => $this->headers($event->response->headers()),
                'response' => $this->response($event->response),
                'duration' => $this->duration($event->response),
            ]),
        ]);
    }

    protected function encodeContext(array $context)
    {
        array_walk_recursive($context, function (&$item) {
            if (is_string($item)) {
                $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
            }
        });

        return $context;
    }

    /**
     * Determine if the content is within the set limits.
     *
     * @param  string  $content
     * @return bool
     */
    public function contentWithinLimits($content)
    {
        $limit = 64;

        return mb_strlen($content) / 1000 <= $limit;
    }

    /**
     * Format the given response object.
     *
     * @return array|string
     */
    protected function response(Response $response)
    {
        $content = $response->body();

        $stream = $response->toPsrResponse()->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        if (is_string($content)) {
            if (
                is_array(json_decode($content, true)) &&
                json_last_error() === JSON_ERROR_NONE
            ) {
                return $this->contentWithinLimits($content)
                    ? $this->hideParameters(json_decode($content, true), self::hiddenParamaters)
                    : 'Hidden Content';
            }

            if (Str::startsWith(strtolower($response->header('Content-Type') ?? ''), 'text/plain')) {
                return $this->contentWithinLimits($content) ? $content : 'Hidden Content';
            }
        }

        if ($response->redirect()) {
            return 'Redirected to ' . $this->url($response->header('Location'));
        }

        if (empty($content)) {
            return 'Empty Response';
        }

        return 'HTML Response';
    }

    /**
     * Format the given headers.
     *
     * @param  array  $headers
     * @return array
     */
    protected function headers($headers)
    {
        $headerNames = collect($headers)->keys()->map(function ($headerName) {
            return strtolower($headerName);
        })->toArray();

        $headerValues = collect($headers)
            ->map(fn ($header) => implode(', ', $header))
            ->all();

        $headers = array_combine($headerNames, $headerValues);

        return $this->hideParameters(
            $headers,
            self::hiddenParamaters
        );
    }

    /**
     * Format the given payload.
     *
     * @param  array  $payload
     * @return array
     */
    protected function payload($payload)
    {
        return $this->hideParameters(
            $payload,
            self::hiddenParamaters
        );
    }

    /**
     * Hide the given parameters.
     *
     * @param  array  $data
     * @param  array  $hidden
     * @return mixed
     */
    /**
     * Hide credentials sent in the query string (some APIs only accept them there)
     */
    protected function url(string $url): string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (!$query) {
            return $url;
        }

        $hidden = array_map('strtolower', self::hiddenParamaters);
        $parts = array_map(function ($pair) use ($hidden) {
            [$name] = explode('=', $pair, 2);

            $name = urldecode(preg_replace('/\[\d*\]$/', '', $name));

            return in_array(strtolower($name), $hidden, true) || $this->isSensitive($name) ? $name . '=********' : $pair;
        }, explode('&', $query));

        return str_replace('?' . $query, '?' . implode('&', $parts), $url);
    }

    protected function hideParameters($data, $hidden)
    {
        if (!is_array($data)) {
            return $data;
        }

        $hidden = array_map('strtolower', $hidden);

        foreach ($data as $key => $value) {
            if (is_string($key) && (in_array(strtolower($key), $hidden, true) || $this->isSensitive($key))) {
                $data[$key] = '********';
            } elseif (is_array($value)) {
                $data[$key] = $this->hideParameters($value, $hidden);
            } elseif (is_string($value) && preg_match('/^https?:\/\/\S+\?/i', $value)) {
                // Login links returned by panels carry their token in the query string
                $data[$key] = $this->url($value);
            }
        }

        return $data;
    }

    private function isSensitive(string $key): bool
    {
        // Split snake, kebab and camel case into lowercase words
        $words = preg_split('/[^a-z0-9]+/', strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key)));

        return array_intersect($words, self::sensitiveWords) !== [];
    }

    /**
     * Extract the input from the given request.
     *
     * @return array
     */
    protected function input(Request $request)
    {
        if (!$request->isMultipart()) {
            return $request->data();
        }

        return collect($request->data())->mapWithKeys(function ($data) {
            if ($data['contents'] instanceof File) {
                $value = [
                    'name' => $data['filename'] ?? $data['contents']->getClientOriginalName(),
                    'size' => ($data['contents']->getSize() / 1000) . 'KB',
                    'headers' => $data['headers'] ?? [],
                ];
            } elseif (is_resource($data['contents'])) {
                $filesize = @filesize(stream_get_meta_data($data['contents'])['uri']);

                $value = [
                    'name' => $data['filename'] ?? null,
                    'size' => $filesize ? ($filesize / 1000) . 'KB' : null,
                    'headers' => $data['headers'] ?? [],
                ];
            } elseif (json_encode($data['contents']) === false) {
                $value = [
                    'name' => $data['filename'] ?? null,
                    'size' => (strlen($data['contents']) / 1000) . 'KB',
                    'headers' => $data['headers'] ?? [],
                ];
            } else {
                $value = $data['contents'];
            }

            return [$data['name'] => $value];
        })->toArray();
    }

    /**
     * Get the request duration in milliseconds.
     *
     * @return int|null
     */
    protected function duration(Response $response)
    {
        if (
            property_exists($response, 'transferStats') &&
            $response->transferStats &&
            $response->transferStats->getTransferTime()
        ) {
            return floor($response->transferStats->getTransferTime() * 1000);
        }
    }
}
