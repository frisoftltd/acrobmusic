<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class AssetTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/src/Core/functions.php';
        $this->dir = sys_get_temp_dir() . '/gm-asset-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/css', 0777, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/css/a.css');
        @rmdir($this->dir . '/css');
        @rmdir($this->dir);
    }

    public function testTheVersionChangesWhenTheFileChanges(): void
    {
        file_put_contents($this->dir . '/css/a.css', 'body{}');
        $first = asset('/css/a.css', $this->dir);
        $this->assertMatchesRegularExpression('#^/css/a\.css\?v=[0-9a-f]{10}$#', $first);
        $this->assertSame($first, asset('/css/a.css', $this->dir), 'stable while the file is unchanged');

        file_put_contents($this->dir . '/css/a.css', 'body{color:red}');
        touch($this->dir . '/css/a.css', time() + 5);
        clearstatcache();
        $this->assertNotSame($first, asset('/css/a.css', $this->dir));
    }

    public function testAMissingFileGetsThePlainPath(): void
    {
        $this->assertSame('/css/missing.css', asset('/css/missing.css', $this->dir));
    }

    public function testRealAssetsAreVersioned(): void
    {
        $this->assertMatchesRegularExpression('#^/assets/css/app\.css\?v=[0-9a-f]{10}$#', asset('/assets/css/app.css'));
        $this->assertMatchesRegularExpression('#^/assets/js/modules/fretboard-page\.js\?v=[0-9a-f]{10}$#', asset('/assets/js/modules/fretboard-page.js'));
    }
}
