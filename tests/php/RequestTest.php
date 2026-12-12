<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    public function testNormalisesPathAndMethod(): void
    {
        $r = new Request('get', '/health/?x=1');
        $this->assertSame('GET', $r->method);
        $this->assertSame('/health', $r->path);
    }

    public function testRootStaysRoot(): void
    {
        $this->assertSame('/', (new Request('GET', '/?a=b'))->path);
        $this->assertSame('/', (new Request('GET', ''))->path);
    }

    public function testDecodesPath(): void
    {
        $this->assertSame('/a b', (new Request('GET', '/a%20b'))->path);
    }

    public function testPostCookiesIpAndHttpsDefaultsAndValues(): void
    {
        $plain = new Request('GET', '/');
        $this->assertSame([], $plain->post);
        $this->assertSame([], $plain->cookies);
        $this->assertSame('', $plain->ip);
        $this->assertFalse($plain->isHttps);

        $r = new Request('POST', '/login', [], ['a' => '1'], ['c' => '2'], '10.1.2.3', true);
        $this->assertSame(['a' => '1'], $r->post);
        $this->assertSame(['c' => '2'], $r->cookies);
        $this->assertSame('10.1.2.3', $r->ip);
        $this->assertTrue($r->isHttps);
    }
}
