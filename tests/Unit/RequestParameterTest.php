<?php

declare(strict_types=1);

namespace Tests\Unit;

use Naf\Exceptions\InvalidParameterException;
use Naf\Support\RequestParameter;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class RequestParameterTest extends TestCase
{
    public function testTypedReadsPreserveSourceLookupAndDefaults(): void
    {
        $input = new RequestParameter((new ServerRequest('POST', '/'))
            ->withQueryParams(['id' => '00042', 'a.b' => 'literal', 'a' => ['b' => 'other'], 'flag' => 'OFF'])
            ->withParsedBody(['id' => -1, 'a' => ['b' => 'nested'], 'flag' => true, 'min' => (string) PHP_INT_MIN]));
        self::assertSame(42, $input->queryInt('id'));
        self::assertSame(-1, $input->bodyInt('id'));
        self::assertSame(PHP_INT_MIN, $input->bodyInt('min'));
        self::assertSame('literal', $input->queryString('a.b'));
        self::assertSame('nested', $input->bodyString('a.b'));
        self::assertFalse($input->queryBool('flag', true));
        self::assertTrue($input->bodyBool('flag'));
        self::assertSame(7, $input->queryInt('min', 7));
        self::assertSame('', $input->bodyString('missing'));
        self::assertFalse($input->queryBool('missing'));
        self::assertSame('00042', $input->query('id'));
    }

    public function testInvalidValuesNeverFallBackOrExposeInput(): void
    {
        foreach ([
            'bodyString' => [null, [], 0, false],
            'queryInt' => ['', '1x', '1.1', '1e2', "1\n", PHP_INT_MAX . '0', true, null, []],
            'bodyBool' => ['', 'private', 2, 1.0, [], null],
        ] as $method => $values) {
            foreach ($values as $value) {
                $data  = ['key' => $value];
                $input = new RequestParameter((new ServerRequest('POST', '/'))->withParsedBody($data)->withQueryParams($data));
                try {
                    $input->$method('key');
                    self::fail('Expected invalid parameter');
                } catch (InvalidParameterException $error) {
                    self::assertSame(400, $error->getStatusCode());
                    self::assertStringNotContainsString('private', $error->getMessage());
                }
            }
        }
    }

    public function testSourcesStaySeparateAndCombinedLookupKeepsItsMergeRules(): void
    {
        $query = ['id' => 'url', 'filter' => ['name' => 'Ada'], 5 => 'first'];
        $body  = ['id' => 'form', 'filter' => ['team' => 'Support'], 9 => 'second'];
        $input = new RequestParameter((new ServerRequest('POST', '/'))
            ->withQueryParams($query)
            ->withParsedBody($body));

        self::assertSame($query, $input->query());
        self::assertSame($body, $input->body());
        self::assertSame('url', $input->query('id'));
        self::assertSame('form', $input->body('id'));
        self::assertSame('Ada', $input->query('filter.name'));
        self::assertSame('Support', $input->body('filter.team'));
        self::assertSame('missing', $input->body('filter.name', 'missing'));
        self::assertNull($input->query('filter.team'));
        self::assertSame('form', $input->get('id'));
        self::assertNull($input->get('filter.name'));
        self::assertFalse($input->has('filter.name'));
        self::assertTrue($input->has('filter.team'));
        self::assertSame(['id' => 'form', 'filter' => ['team' => 'Support'], 'first', 'second'], $input->all());
    }

    public function testLiteralKeysAndNullTakePrecedenceOverPathsAndDefaults(): void
    {
        $values = ['' => 'empty key', 'a.b' => 'literal', 'a' => ['b' => 'nested', 'c' => null]];
        $input  = new RequestParameter((new ServerRequest('PUT', '/'))
            ->withQueryParams($values)
            ->withParsedBody($values));

        foreach (['get', 'query', 'body'] as $method) {
            self::assertSame('empty key', $input->$method(''));
            self::assertSame('literal', $input->$method('a.b'));
            self::assertNull($input->$method('a.c', 'fallback'));
            self::assertSame(false, $input->$method('a.b.c', false));
        }
    }

    public function testHasDistinguishesMissingKeysFromNullAndFalsyValues(): void
    {
        $input = new RequestParameter((new ServerRequest('GET', '/'))->withQueryParams([
            'literal.key' => null,
            'nested' => ['null' => null, 'flag' => false, 'zero' => 0, 'empty' => ''],
        ]));

        foreach (['literal.key', 'nested', 'nested.null', 'nested.flag', 'nested.zero', 'nested.empty'] as $key) {
            self::assertTrue($input->has($key), $key);
        }
        self::assertFalse($input->has('literal'));
        self::assertFalse($input->has('nested.missing'));
        self::assertFalse($input->has('nested.null.child'));
    }

    public function testJsonIsTheBodyFallbackAndNeverReadsMissingFieldsFromTheUrl(): void
    {
        $request = (new ServerRequest('PATCH', '/', ['Content-Type' => 'application/json; charset=utf-8'], '{"id":42}'))
            ->withQueryParams(['id' => 'url', 'role' => 'admin']);
        $input = new RequestParameter($request->withParsedBody([]));

        self::assertSame(['id' => 42], $input->body());
        self::assertSame('url', $input->query('id'));
        self::assertNull($input->body('role'));
        self::assertSame(['id' => 42, 'role' => 'admin'], $input->all());

        $parsed = new RequestParameter($request->withParsedBody(['id' => 'parsed']));
        self::assertSame('parsed', $parsed->body('id'));
        self::assertSame('parsed', $parsed->get('id'));
    }

    public function testInvalidOrScalarJsonContributesNoFields(): void
    {
        foreach (['{', 'false', '"text"', 'null'] as $json) {
            $request = new ServerRequest('POST', '/', ['Content-Type' => 'application/json'], $json);
            $input   = new RequestParameter($request->withQueryParams(['id' => 'url']));

            self::assertSame([], $input->body());
            self::assertSame(['id' => 'url'], $input->all());
        }
    }
}
