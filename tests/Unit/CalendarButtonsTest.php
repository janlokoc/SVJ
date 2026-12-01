<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Termíny: jedno hlavní tlačítko, ostatní kalendáře pod „Jiný kalendář“ se srozumitelnými názvy účtů Outlooku. */
final class CalendarButtonsTest extends TestCase
{
    public function testOneMainButtonOthersFolded(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['events', 'event'] as $v) {
            $s = (string) file_get_contents("$root/app/views/$v.php");
            $this->assertStringContainsString('<details class="cal-more"><summary>Jiný kalendář</summary>', $s, $v);
            $this->assertStringContainsString('Outlook – pracovní nebo školní účet', $s, $v);
            $this->assertStringContainsString('Outlook – osobní účet (outlook.com, hotmail)', $s, $v);
            $this->assertStringNotContainsString('>Outlook.com<', $s, $v);
            $this->assertLessThan(strpos($s, 'cal-more'), strpos($s, '.ics'), "$v: hlavní tlačítko (soubor .ics) je první");
        }
        $this->assertStringContainsString('.cal-more[open]', (string) file_get_contents("$root/assets/style.css"));
    }
}
