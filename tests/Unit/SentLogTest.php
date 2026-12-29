<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #26: záznam odeslaných e-mailů (adresát, předmět, bez obsahu) a SMS pro výbor. */
final class SentLogTest extends TestCase
{
    public function testMailIsLoggedWithoutBody(): void
    {
        sentlog_ready();
        $tag = 'Pozvánka ' . uniqid();
        send_mail('soused@example.test', $tag, 'Tajný obsah zprávy');
        $row = one('SELECT * FROM mail_log WHERE subject = ?', [$tag]);
        $this->assertNotNull($row, 'e-mail se zapsal');
        $this->assertSame('soused@example.test', $row['to_addr']);
        $this->assertStringNotContainsString('Tajný obsah', implode(' ', $row), 'obsah se neukládá');
        $list = sentlog_list($tag);
        $this->assertSame('email', $list[0]['channel']);
        $this->assertSame([], sentlog_list('neexistuje-' . uniqid()));
    }

    /** Bez zvoleného období stránka ukazovala nula dní, tedy skoro nic. */
    public function testPeriodDefaultsToNinetyDays(): void
    {
        $this->assertSame([90, 90, 90, 90, 30, 365], array_map('sentlog_days', [null, '', '0', ['30'], '30', '365']));
        $this->assertStringContainsString("sentlog_days(\$_GET['dni'] ?? null)", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_odeslane.php'));
        sentlog_ready();
        $tag = 'Před měsícem ' . uniqid();
        q('INSERT INTO mail_log (at, to_addr, subject, ok) VALUES (?, ?, ?, 1)', [date('Y-m-d H:i:s', strtotime('-40 days')), 'soused@example.test', $tag]);
        $this->assertCount(1, sentlog_list($tag, sentlog_days(null)));
        $this->assertSame([], sentlog_list($tag, 30));
    }

    public function testRetentionAndPage(): void
    {
        sentlog_ready();
        q("INSERT INTO mail_log (at, to_addr, subject, ok) VALUES ('2000-01-01 00:00:00', 'old@example.test', 'Starý', 1)");
        sentlog_daily();
        $this->assertNull(one("SELECT * FROM mail_log WHERE to_addr = 'old@example.test'"), 'po 400 dnech se maže');
        $rows = sentlog_list();
        $q = '';
        $days = 90;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/odeslane/list.php';
        $this->assertStringContainsString('Odeslané e-maily a SMS', (string) ob_get_clean());
        $this->assertStringContainsString('require_admin();', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_odeslane.php'));
    }
}
