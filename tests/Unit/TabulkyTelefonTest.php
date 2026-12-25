<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Na telefonu se řádky tabulky skládají pod sebe a záhlaví zmizí: buňka bez popisku (data-label) je pak jen holé číslo. */
final class TabulkyTelefonTest extends TestCase
{
    /** Tisková listina s volitelným sloupcem a přehled používání, který má na telefonu vlastní buňku. */
    private const VYJIMKY = ['admin/attendance_print.php', 'platform/usage.php'];

    public function testStackedTablesHaveLabels(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views';
        $bad = [];
        $checked = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), '/kompas/')
                || in_array(substr($f->getPathname(), strlen($root) + 1), self::VYJIMKY, true)) {
                continue;
            }
            // Bez kódu PHP, ať „>“ v podmínkách neukončí značku; značka zůstane jako zástupný znak.
            $s = preg_replace('/<\?(?:php|=).*?\?>/s', '¤', (string) file_get_contents($f->getPathname()));
            preg_match_all('~<table[^>]*class="table[ "][^>]*>(.*?)</table>~s', (string) $s, $tables);
            foreach ($tables[1] as $t) {
                if (!preg_match('~<thead.*?</thead>(.*)$~s', $t, $m)) {
                    continue;
                }
                $checked++;
                preg_match_all('~<tr[ >].*?</tr>~s', $m[1], $rows);
                foreach ($rows[0] as $r) {
                    preg_match_all('~<td(?=[ >])([^>]*)>(.*?)</td>~s', $r, $cells, PREG_SET_ORDER);
                    $data = array_filter($cells, fn($c) => trim($c[2]) !== '' && !str_contains($c[1], 'colspan') && !str_contains($c[1], 't-actions'));
                    $plain = array_filter($data, fn($c) => !str_contains($c[1], 'data-label'));
                    // Jedna buňka bez popisku smí být (sloupec bez názvu, tlačítka).
                    if (count($data) > 2 && count($plain) > 1) {
                        $bad[] = substr($f->getPathname(), strlen($root) + 1) . ': ' . mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags($r))), 0, 60, '…');
                    }
                }
            }
        }
        $this->assertGreaterThan(50, $checked);
        $this->assertSame([], $bad);
    }

    public function testStatusPageLabels(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/stav/page.php');
        foreach (['Teď', 'Tento měsíc', 'Minulý měsíc', '90 dní'] as $l) {
            $this->assertStringContainsString('data-label="' . $l . '"', $s);
        }
    }
}
