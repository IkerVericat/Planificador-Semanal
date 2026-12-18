<?php

namespace Tests\Unit;

use App\Services\ReminderMessage;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReminderMessageTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function times(): array
    {
        return [
            'en punto' => ['09:00', '9 AM'],
            'con minutos' => ['19:30', '7:30 PM'],
            'mediodía' => ['12:00', '12 PM'],
            'medianoche' => ['00:05', '12:05 AM'],
        ];
    }

    #[DataProvider('times')]
    public function test_formats_time_in_12h(string $time, string $expected): void
    {
        $this->assertSame($expected, ReminderMessage::time12h($time));
    }

    public function test_day_labels(): void
    {
        $now = CarbonImmutable::parse('2026-10-15 23:30', 'Europe/Madrid');

        $this->assertSame('Hoy', ReminderMessage::dayLabel(CarbonImmutable::parse('2026-10-15', 'Europe/Madrid'), $now));
        $this->assertSame('Mañana', ReminderMessage::dayLabel(CarbonImmutable::parse('2026-10-16', 'Europe/Madrid'), $now));
        $this->assertSame('Lunes 19 de octubre', ReminderMessage::dayLabel(CarbonImmutable::parse('2026-10-19', 'Europe/Madrid'), $now));
    }

    public function test_time_labels(): void
    {
        $this->assertSame('Todo el día', ReminderMessage::timeLabel(null, null));
        $this->assertSame('9 AM', ReminderMessage::timeLabel('09:00', null));
        $this->assertSame('9 AM – 10:30 AM', ReminderMessage::timeLabel('09:00', '10:30'));
    }
}
