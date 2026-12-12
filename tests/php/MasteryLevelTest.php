<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Progress\MasteryLevel;
use PHPUnit\Framework\TestCase;

final class MasteryLevelTest extends TestCase
{
    public function testNamesAndValuesMatchTheArchitectureDoc(): void
    {
        $labels = [];
        foreach (MasteryLevel::cases() as $level) {
            $labels[$level->value] = $level->label();
        }
        $this->assertSame(
            [0 => 'Not started', 1 => 'Introduced', 2 => 'Practising', 3 => 'Proficient', 4 => 'Mastered'],
            $labels
        );
    }

    public function testFromIntRejectsUnknownLevels(): void
    {
        $this->assertSame(MasteryLevel::Mastered, MasteryLevel::from(4));
        $this->assertNull(MasteryLevel::tryFrom(5));
    }
}
