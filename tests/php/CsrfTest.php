<?php

declare(strict_types=1);

namespace Tests;

use App\Core\ArraySession;
use App\Core\Csrf;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    private function post(array $post): Request
    {
        return new Request('POST', '/x', [], $post);
    }

    public function testTokenIsStablePerSessionAndLongRandomHex(): void
    {
        $csrf = new Csrf(new ArraySession());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $csrf->token());
        $this->assertSame($csrf->token(), $csrf->token());
        $this->assertNotSame($csrf->token(), (new Csrf(new ArraySession()))->token());
    }

    public function testFieldIsAHiddenInputWithTheToken(): void
    {
        $csrf = new Csrf(new ArraySession());
        $this->assertSame(
            '<input type="hidden" name="_csrf" value="' . $csrf->token() . '">',
            $csrf->field()
        );
    }

    public function testRightTokenIsAccepted(): void
    {
        $csrf = new Csrf(new ArraySession());
        $this->assertTrue($csrf->check($this->post(['_csrf' => $csrf->token()])));
    }

    public function testMissingWrongOrNonStringTokenIsRejected(): void
    {
        $csrf = new Csrf(new ArraySession());
        $csrf->token();
        $this->assertFalse($csrf->check($this->post([])));
        $this->assertFalse($csrf->check($this->post(['_csrf' => 'wrong'])));
        $this->assertFalse($csrf->check($this->post(['_csrf' => ''])));
        $this->assertFalse($csrf->check($this->post(['_csrf' => [$csrf->token()]])));
    }

    public function testNothingIsAcceptedBeforeATokenWasIssued(): void
    {
        $csrf = new Csrf(new ArraySession());
        $this->assertFalse($csrf->check($this->post(['_csrf' => ''])));
        $this->assertFalse($csrf->check($this->post([])));
    }

    public function testATokenFromAnotherSessionIsRejected(): void
    {
        $other = new Csrf(new ArraySession());
        $mine = new Csrf(new ArraySession());
        $mine->token();
        $this->assertFalse($mine->check($this->post(['_csrf' => $other->token()])));
    }
}
