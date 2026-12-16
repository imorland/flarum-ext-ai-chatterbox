<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\AIChatterbox\Tests\unit;

use Carbon\Carbon;
use Flarum\Ai\Ai;
use Flarum\Settings\SettingsRepositoryInterface;
use IanM\AIChatterbox\Console\TickSchedule;
use IanM\AIChatterbox\Settings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TickScheduleTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[DataProvider('times')]
    public function test_it_is_scheduled_within_the_active_hours(string $start, string $end, string $now, bool $expected): void
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnMap([
            ['ianm-ai-chatterbox.active_start', null, $start],
            ['ianm-ai-chatterbox.active_end', null, $end],
        ]);
        Carbon::setTestNow("2026-06-30 $now");
        $event = new Event($this->createStub(EventMutex::class), 'ai-users:tick');

        (new TickSchedule(new Settings($settings, $this->createStub(Ai::class))))($event);

        $this->assertSame($expected, $event->filtersPass(new Container()));
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function times(): array
    {
        return [
            'same start and end' => ['09:00', '09:00', '15:00', true],
            'inside' => ['09:00', '17:00', '15:00', true],
            'outside' => ['09:00', '17:00', '18:00', false],
            'overnight' => ['22:00', '06:00', '02:00', true],
        ];
    }
}
