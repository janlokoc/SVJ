<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Vánoční vzhled webu domu: výbor zapne, jen 1. 12. – 6. 1., návštěvník si vypne v patičce. */
final class FestiveTest extends TestCase
{
    protected function tearDown(): void
    {
        q("DELETE FROM settings WHERE `key` = 'site_festive'");
        setting('__reset');
        unset($_COOKIE['svj_festive']);
        parent::tearDown();
    }

    public function testPeriodAndSwitches(): void
    {
        $this->assertTrue(festive_period('2027-12-01'));
        $this->assertTrue(festive_period('2028-01-06'));
        $this->assertFalse(festive_period('2028-01-07'));
        $this->assertFalse(festive_period('2027-11-30'));
        q("DELETE FROM settings WHERE `key` = 'site_festive'");
        setting('__reset');
        $this->assertFalse(festive_on('2027-12-24'), 'výchozí stav: vypnuto');
        q("INSERT INTO settings (`key`, value) VALUES ('site_festive', '1')");
        setting('__reset');
        $this->assertTrue(festive_on('2027-12-24'));
        $this->assertFalse(festive_on('2028-02-01'), 'mimo období nic');
        $_COOKIE['svj_festive'] = 'off';
        $this->assertFalse(festive_on('2027-12-24'), 'návštěvník si vypnul');
        $this->assertTrue(festive_available('2027-12-24'), 'přepínač v patičce zůstává');
    }

    /** Provozovatel 1. 1. 2027: motiv vypnout všude hned (i když období běží do 6. 1.) a do dalších Vánoc ho nenabízet. */
    public function testOffEverywhereUntilNextChristmas(): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('site_festive', '1')");
        setting('__reset');
        $GLOBALS['FESTIVE_PAGE'] = true;
        try {
            foreach (['2027-01-01', '2027-01-06', '2027-06-15', '2027-11-30'] as $day) {
                $this->assertFalse(festive_available($day), $day . ': nenabízí se v panelu Vzhled webu');
                $this->assertFalse(festive_on($day), $day . ': neukazuje se');
            }
            $this->assertTrue(festive_on('2027-12-01'), 'na další Vánoce se vrátí sám');
            if (!festive_period()) {
                $this->assertStringNotContainsString('Vánoční', theme_switch());
            }
        } finally {
            unset($GLOBALS['FESTIVE_PAGE']);
        }
    }

    /** Mimo období volba v Nastavení není; uložení části Vzhled nesmí domu vymazat, že motiv na Vánoce chce. */
    public function testSavingLookOutOfSeasonKeepsChoice(): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('site_festive', '1')");
        setting('__reset');
        $keep = [];
        foreach (['site_look', 'site_lang'] as $k) {
            $keep[$k] = one('SELECT value FROM settings WHERE `key` = ?', [$k])['value'] ?? null;
        }
        try {
            $this->assertSame([], house_settings_save(['site_look' => site_look_used(), 'site_lang' => 'cs'], [], 'vzhled')['errors']);
            setting('__reset');
            $this->assertSame(festive_period() ? '0' : '1', setting('site_festive'));
        } finally {
            foreach ($keep as $k => $v) {
                q('DELETE FROM settings WHERE `key` = ?', [$k]);
                if ($v !== null) {
                    q('INSERT INTO settings (`key`, value) VALUES (?, ?)', [$k, $v]);
                }
            }
            setting('__reset');
        }
        $this->assertStringContainsString("<?php if (festive_period()): /* mimo", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/settings.php'));
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("'site_festive', 'meeting_negative'];", (string) file_get_contents($root . '/app/house_settings_lib.php'), 'ukládá se jako zaškrtávátko');
        $this->assertStringContainsString('vanoce|bez-ozdob', (string) file_get_contents($root . '/index.php'));
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce) { .festive-lights i, .festive-chain i, .festive-snow::before, .festive-snow::after { animation: none; }', $css);
        $this->assertStringContainsString('pointer-events: none', $css);
        $this->assertStringContainsString('.festive-lights i:nth-child(n+25) { display: none; }', $css, 'nejvýš 24 světýlek – řídce');
    }
}
