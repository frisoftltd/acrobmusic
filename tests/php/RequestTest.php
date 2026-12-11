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
}
