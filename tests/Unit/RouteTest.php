<?php

namespace Tests\Unit;

use LogicException;
use Naf\Core\Route;
use Naf\Exceptions\MethodNotAllowedException;
use Naf\Exceptions\RouteNotFoundException;
use Tests\NafTestCase;

class RouteTest extends NafTestCase
{
    public function testShouldAddRoute()
    {
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        });
        $result = $route->find('/test', 'GET');
        $this->assertTrue(is_callable($result['action']));
    }

    public function testShouldReturnNotFoundException()
    {
        $this->expectException(RouteNotFoundException::class);
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        });
        $route->find('/other', 'GET');
    }

    public function testShouldIgnoreWrongMethod()
    {
        $this->expectException(MethodNotAllowedException::class);
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        });
        $route->find('/test', 'POST');
    }

    public function testShouldThrowExceptionForMissingName()
    {
        $this->expectException(LogicException::class);
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        });
        $route->add('GET', '/test2', function () {
            return 'test';
        });
    }

    public function testShouldAllowMultipleRoutes()
    {
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        }, 'name');
        $route->add('GET', '/test2', function () {
            return 'test';
        }, 'name2');
        $this->assertIsCallable($route->find('/test', 'GET')['action']);
        $this->assertIsCallable($route->find('/test2', 'GET')['action']);
    }

    public function testShouldReturnRouteByName()
    {
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        }, 'testname');
        $this->assertSame('/test', $route->url('testname'));
    }

    public function testShouldReturnRouteByNameWithParams()
    {
        $route = new Route();
        $route->add('GET', '/test/{id}', function ($id) {
            return $id;
        }, 'testname');
        $this->assertSame('/test/1', $route->url('testname', ['id' => 1]));
    }

    public function testUrlShouldThrowExceptionWhenRouteNotFound()
    {
        $this->expectException(RouteNotFoundException::class);
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        }, 'testname');
        $route->url('wrong_testname');
    }

    public function testNumericRouteNamesRemainStringsDuringMatchingAndUrlGeneration(): void
    {
        $route = new Route();
        $route->add('GET', '/items/{id}', static fn() => null, '123');
        $route->add('GET', '/zero', static fn() => null, '0');

        self::assertSame('/items/0', $route->url('123', ['id' => 0]));
        self::assertSame('/zero', $route->url('0'));
        self::assertSame('0', $route->find('/zero', 'GET')['name']);
        self::assertSame('active', $route->active('0'));
        self::assertTrue($route->remove('0'));
        self::assertNull($route->current());
        foreach (['GET', 'HEAD'] as $method) {
            self::assertSame('123', $route->find('/items/0', $method)['name']);
            self::assertSame('123', $route->current());
            self::assertSame('active', $route->active('123'));
        }
        self::assertTrue($route->remove('123'));
        self::assertNull($route->current());

        $this->expectException(RouteNotFoundException::class);
        $route->url('123', ['id' => 0]);
    }

    public function testRawValuesRoundTripWithoutChangingPathBoundaries(): void
    {
        $route = new Route();
        $route->add('GET', '/files/{name}/edit', static fn() => null, 'file');
        foreach ([
            'a/b?c#d% e' => 'a%2Fb%3Fc%23d%25%20e',
            'a%2Fb' => 'a%252Fb',
            'a+b' => 'a%2Bb',
            'Grüße' => 'Gr%C3%BC%C3%9Fe',
            '%252F' => '%25252F',
        ] as $raw => $encoded) {
            $url = $route->url('file', ['name' => $raw]);
            self::assertSame('/files/' . $encoded . '/edit', $url);
            self::assertSame(['name' => $raw], $route->find($url, 'GET')['params']);
            self::assertSame(['name' => $raw], $route->find($url, 'HEAD')['params']);
        }
        self::assertSame(['name' => 'a+b'], $route->find('/files/a+b/edit', 'GET')['params']);
        self::assertSame(['name' => 'a%2Fb'], $route->find('/files/a%252Fb/edit', 'GET')['params']);
        self::assertSame(['name' => '%invalid'], $route->find('/files/%invalid/edit', 'GET')['params']);
    }

    public function testHelperFunction()
    {
        \Naf\route()->add('GET', '/test', function () {
            return 'test';
        }, 'test');

        $this->assertSame('/test', \Naf\route('test'));
    }

    public function testShouldTreatLiteralPathAsLiteral()
    {
        $route = new Route();
        $route->add('GET', '/.well-known/jwks.json', function () {
            return 'keys';
        }, 'jwks');

        $this->assertIsArray($route->find('/.well-known/jwks.json', 'GET'));

        // A dot is a dot. Without escaping it matches any character, and this
        // route would answer for paths nobody registered.
        foreach (['/Xwell-known/jwks.json', '/.well-known/jwksXjson'] as $uri) {
            try {
                $route->find($uri, 'GET');
                $this->fail('Matched a path that was never registered: ' . $uri);
            } catch (RouteNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testShouldStillMatchPlaceholdersNextToMetacharacters()
    {
        $route = new Route();
        $route->add('GET', '/files/{name}.json', function () {
            return 'file';
        }, 'file');

        $result = $route->find('/files/report.json', 'GET');

        $this->assertSame(['name' => 'report'], $result['params']);

        $this->expectException(RouteNotFoundException::class);
        $route->find('/files/reportXjson', 'GET');
    }

    public function testShouldNotLetAPathSmuggleInAnExpression()
    {
        $route = new Route();
        $route->add('GET', '/search/(.*)', function () {
            return 'search';
        }, 'search');

        $this->assertIsArray($route->find('/search/(.*)', 'GET'));

        $this->expectException(RouteNotFoundException::class);
        $route->find('/search/anything-at-all', 'GET');
    }

    public function testAnUnnamedRouteIsKeyedByAnEmptyString()
    {
        $route = new Route();
        $route->add('GET', '/test', function () {
            return 'test';
        });

        $this->assertSame([''], array_keys($route->all()));

        $route->find('/test', 'GET');
        $this->assertSame('', $route->current());
    }

    public function testRemovingANamedRouteTakesItOutOfMatching()
    {
        $route = new Route();
        $route->add('GET', '/kept', function () {
            return 'kept';
        }, 'kept');
        $route->add('GET', '/dropped', function () {
            return 'dropped';
        }, 'dropped');

        $this->assertTrue($route->remove('dropped'));
        $this->assertSame(['kept'], array_keys($route->all()));
        $this->assertIsArray($route->find('/kept', 'GET'));

        $this->expectException(RouteNotFoundException::class);
        $route->find('/dropped', 'GET');
    }

    public function testRemovingAnUnknownRouteIsFalseAndChangesNothing()
    {
        $route = new Route();
        $route->add('GET', '/kept', function () {
            return 'kept';
        }, 'kept');

        $this->assertFalse($route->remove('never-registered'));
        $this->assertSame(['kept'], array_keys($route->all()));
    }

    public function testRemovingTheCurrentRouteForgetsIt()
    {
        $route = new Route();
        $route->add('GET', '/kept', function () {
            return 'kept';
        }, 'kept');
        $route->find('/kept', 'GET');

        $this->assertSame('kept', $route->current());
        $this->assertTrue($route->remove('kept'));
        $this->assertNull($route->current());
    }

    public function testLowercaseRouteMethodIsNormalizedOnRegistration(): void
    {
        $route = new Route();
        $route->add('get', '/normalized', static fn() => 'ok', 'normalized');

        $this->assertSame('normalized', $route->find('/normalized', 'GET')['name']);
        $this->assertSame('normalized', $route->find('/normalized', 'HEAD')['name']);
    }

    public function testTrailingNewlineDoesNotMatchRoutePath(): void
    {
        $route = new Route();
        $route->add('GET', '/exact', static fn() => 'ok', 'exact');

        $this->expectException(RouteNotFoundException::class);
        $route->find("/exact\n", 'GET');
    }
}
