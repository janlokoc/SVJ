<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #24: opakované termíny – data opakování, založení řady bez duplicit, zrušení budoucích. */
final class EventRepeatTest extends TestCase
{
    public function testDates(): void
    {
        $this->assertSame(['2031-01-08', '2031-01-15'], event_repeat_dates('2031-01-01', 'week', '2031-01-15'));
        $this->assertSame(['2031-01-15', '2031-01-29'], event_repeat_dates('2031-01-01', '2weeks', '2031-02-01'));
        $this->assertSame(['2031-02-28', '2031-03-31', '2031-04-30'], event_repeat_dates('2031-01-31', 'month', '2031-04-30'), 'poslední den kratšího měsíce');
        $this->assertSame(['2032-02-28', '2033-02-28'], event_repeat_dates('2031-02-28', 'year', '2033-03-01'), 'rok');
        $this->assertSame([], event_repeat_dates('2031-01-01', 'xxx', '2031-12-31'));
        $this->assertSame([], event_repeat_dates('2031-01-01', 'week', '2030-12-31'));
        $this->assertCount(EVENT_REPEAT_MAX, event_repeat_dates('2031-01-01', 'week', '2040-01-01'));
    }

    public function testCreateAndDeleteSeries(): void
    {
        q("INSERT INTO events (title, event_date, event_time, place, note, rsvp) VALUES ('Úklid test', '2031-03-02', '9:00', 'Sklep', 'Rukavice', 1)");
        $id = (int) db()->lastInsertId();
        try {
            $this->assertSame(3, event_repeat_create($id, 'month', '2031-06-30'));
            $this->assertSame(0, event_repeat_create($id, 'month', '2031-06-30'), 'podruhé bez duplicit');
            $future = event_series_future($id, '2031-01-01');
            $this->assertSame(['2031-04-02', '2031-05-02', '2031-06-02'], array_column($future, 'event_date'));
            $this->assertSame('Rukavice', $future[0]['note']);
            $this->assertSame(0, (int) $future[0]['rsvp'], 'opakování nesbírá účast');
            $this->assertSame(3, count(event_series_future((int) $future[0]['id'], '2031-01-01')), 'řada je vidět i z kopie');
            $this->assertSame(3, event_series_delete_future($id), 'zruší budoucí opakování');
            $this->assertSame([], event_series_future($id, '2000-01-01'));
            $this->assertNotNull(one('SELECT id FROM events WHERE id = ?', [$id]), 'původní termín zůstane');
        } finally {
            q("DELETE FROM events WHERE title = 'Úklid test'");
        }
    }
}
