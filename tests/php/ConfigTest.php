<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigTest extends TestCase
{
    public function testParsesKeysCommentsAndQuotes(): void
    {
        $v = Config::parse([
            '# comment',
            '',
            'APP_ENV=local',
            'DB_PASS="p@ss = word"',
            "APP_URL='http://x.test'",
            'EMPTY=',
            'not a pair',
            'bad key=1',
        ]);
        $this->assertSame('local', $v['APP_ENV']);
        $this->assertSame('p@ss = word', $v['DB_PASS']);
        $this->assertSame('http://x.test', $v['APP_URL']);
        $this->assertSame('', $v['EMPTY']);
        $this->assertCount(4, $v);
    }

    public function testGetDefaultAndRequire(): void
    {
        $c = new Config(['A' => '1', 'B' => '']);
        $this->assertSame('1', $c->get('A'));
        $this->assertSame('d', $c->get('ZZ_UNSET_KEY', 'd'));
        $this->assertSame('1', $c->require('A'));
        $this->expectException(RuntimeException::class);
        $c->require('B');
    }

    public function testMissingFileGivesEmptyConfig(): void
    {
        $c = Config::fromFile(__DIR__ . '/does-not-exist.env');
        $this->assertNull($c->get('ZZ_UNSET_KEY'));
    }

    public function testIsLocal(): void
    {
        $this->assertTrue((new Config(['APP_ENV' => 'local']))->isLocal());
        $this->assertFalse((new Config(['APP_ENV' => 'production']))->isLocal());
    }
}
