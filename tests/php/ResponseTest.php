<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testHtmlSendsTheSecurityHeaders(): void
    {
        $r = Response::html('<p>x</p>');
        $this->assertSame(200, $r->status);
        $this->assertSame("default-src 'self'; frame-ancestors 'none'; form-action 'self'", $r->headers['Content-Security-Policy']);
        $this->assertSame('DENY', $r->headers['X-Frame-Options']);
        $this->assertSame('same-origin', $r->headers['Referrer-Policy']);
        $this->assertSame('text/html; charset=utf-8', $r->headers['Content-Type']);
    }

    public function testExtraHeadersCanBeAttached(): void
    {
        $r = Response::html('x', 200, ['Cache-Control' => 'no-store']);
        $this->assertSame('no-store', $r->headers['Cache-Control']);
        $this->assertArrayHasKey('X-Frame-Options', $r->headers);
    }

    public function testRedirectDefaultsToSeeOther(): void
    {
        $r = Response::redirect('/login');
        $this->assertSame(303, $r->status);
        $this->assertSame('/login', $r->headers['Location']);
        $this->assertSame('', $r->body);
        $this->assertSame(302, Response::redirect('/x', 302)->status);
    }
}
