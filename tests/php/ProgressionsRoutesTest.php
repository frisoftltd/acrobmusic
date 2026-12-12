<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\ArraySession;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Services;
use App\Modules\Fretboard\FretboardModule;
use App\Modules\Progressions\ProgressionsModule;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeFretboardRepository;
use Tests\Support\FakeProgressionsRepository;
use Tests\Support\FakeUserStore;

final class ProgressionsRoutesTest extends TestCase
{
    private ArraySession $session;

    protected function setUp(): void
    {
        $this->session = new ArraySession();
    }

    /** @param array<string,mixed> $query */
    private function get(string $uri, array $query = []): Response
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        $app = new App($config, $services, [
            new FretboardModule(FakeFretboardRepository::fromSeed()),
            new ProgressionsModule(FakeProgressionsRepository::fromSeed()),
        ]);
        return $app->handle(new Request('GET', $uri, $query));
    }

    public function testNeedsASignedInUser(): void
    {
        $res = $this->get('/progressions');
        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function testThePageRenders(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get('/progressions', ['p' => 'andalusian', 'key' => 'A']);
        $this->assertSame(200, $res->status);
        $b = $res->body;
        $this->assertStringContainsString('<a href="/progressions" aria-current="page">Progressions</a>', $b);
        $this->assertStringContainsString('<h2 id="pg-title">Andalusian cadence i-♭VII-♭VI-V in A minor</h2>', $b);
        foreach (['Am', 'G', 'F', 'E'] as $chord) {
            $this->assertStringContainsString('>' . $chord . '</a>', $b);
        }
        $this->assertStringContainsString('<span class="pg-roman">♭VII</span>', $b);
        $this->assertStringNotContainsString(' style=', $b, 'the CSP forbids inline styles');
        preg_match_all('#<script\b([^>]*)>#', $b, $m);
        $this->assertSame([' type="module" src="' . asset('/assets/js/modules/progressions-page.js') . '"', ' type="application/json" id="progressions-data"'], $m[1]);
        preg_match('#<script type="application/json" id="progressions-data">(.*?)</script>#s', $b, $json);
        $data = json_decode($json[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(4, $data['chords']);
    }

    public function testTheChordsInTheKeyTableLinksToTheFretboard(): void
    {
        $this->session->set('uid', 7);
        $b = $this->get('/progressions', ['key' => 'Bb'])->body;
        $this->assertStringContainsString('<h2 id="pg-key-title">Chords in B♭ Major (Ionian)</h2>', $b);
        $this->assertStringContainsString('<a href="/fretboard?root=A&amp;shape=chord%3Am7b5">Am7♭5</a>', $b);
        $this->assertStringContainsString('<a href="/fretboard?root=Bb&amp;shape=chord%3Amaj7">B♭maj7</a>', $b);
        $this->assertStringContainsString('<a href="/fretboard?root=Eb&amp;shape=chord%3Amaj7">E♭maj7</a>', $b);
    }
}
