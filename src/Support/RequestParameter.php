<?php

declare(strict_types=1);

namespace Naf\Support;

use Psr\Http\Message\ServerRequestInterface;
use stdClass;

class RequestParameter
{
    protected array $data = [];
    private array $query = [];
    private array $body = [];

    public function __construct(ServerRequestInterface $request)
    {
        $this->data = $this->parse($request);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return self::lookup($this->data, $key, $default);
    }

    /** Check the combined input, including keys whose value is null. */
    public function has(string $key): bool
    {
        $missing = new stdClass();

        return self::lookup($this->data, $key, $missing) !== $missing;
    }

    public function all(): array
    {
        return $this->data;
    }

    /** Read only URL parameters, or return all of them when no key is given. */
    public function query(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->query : self::lookup($this->query, $key, $default);
    }

    /** Read only parsed body or JSON values, regardless of the HTTP method. */
    public function body(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->body : self::lookup($this->body, $key, $default);
    }

    protected function parse(ServerRequestInterface $request): array
    {
        $this->query = $request->getQueryParams();
        $body        = $request->getParsedBody();

        if (empty($body) && str_contains($request->getHeaderLine('Content-Type'), 'application/json')) {
            $body = json_decode((string) $request->getBody(), true);
        }
        $this->body = is_array($body) ? $body : [];

        // Keep the original top-level merge, including numeric key reindexing.
        return array_merge($this->query, $this->body);
    }

    private static function lookup(array $values, string $key, mixed $default): mixed
    {
        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        $value = $values;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
