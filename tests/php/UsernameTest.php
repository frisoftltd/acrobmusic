<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Username;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsernameTest extends TestCase
{
    #[DataProvider("validNames")]
    public function testValidNames(string $name): void
    {
        $this->assertTrue(Username::isValid($name), $name);
    }

    /** @return array<string,array{string}> */
    public static function validNames(): array
    {
        return [
            'letters' => ['alex'],
            'minimum length' => ['abc'],
            'maximum length' => [str_repeat('a', 40)],
            'digits' => ['guitar99'],
            'dot underscore hyphen' => ['a.b_c-d'],
            'mixed case is fine before normalising' => ['Alex_G'],
        ];
    }

    #[DataProvider("invalidNames")]
    public function testInvalidNames(string $name): void
    {
        $this->assertFalse(Username::isValid($name), $name);
    }

    /** @return array<string,array{string}> */
    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'too short' => ['ab'],
            'too long' => [str_repeat('a', 41)],
            'contains @' => ['alex@home'],
            'looks like an email' => ['alex@example.com'],
            'space inside' => ['alex g'],
            'leading space' => [' alex'],
            'trailing newline' => ["alex\n"],
            'slash' => ['alex/g'],
            'accented letter' => ['alé'],
            'emoji' => ['alex🎸'],
        ];
    }

    public function testNormaliseTrimsAndLowercases(): void
    {
        $this->assertSame('alex_g', Username::normalise('  Alex_G '));
    }
}
