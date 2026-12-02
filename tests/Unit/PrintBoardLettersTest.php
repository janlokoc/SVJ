<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Tisk pro sousedy bez internetu (12/2026): vývěska na nástěnku s výběrem částí a pozvánky na web do schránek. */
final class PrintBoardLettersTest extends TestCase
{
    private static function setSetting(string $k, ?string $v): void
    {
        q('DELETE FROM settings WHERE `key` = ?', [$k]);
        if ($v !== null) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
        }
        setting('__reset');
    }

    private static function view(string $file, array $vars): string
    {
        if (!function_exists('help_link')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/moda/' . $file;
        return (string) ob_get_clean();
    }

    public function testLettersOnlyForUnitsWithoutAccountAndQrPreselectsUnit(): void
    {
        $on = setting('join_on');
        $tok = setting('join_token');
        try {
            self::setSetting('join_on', '1');
            self::setSetting('join_token', 'abcdef0123456789abcdef01');
            $all = moda_letters(true);
            $this->assertCount(count(all_units()), $all);
            $without = moda_letters(false);
            $this->assertLessThanOrEqual(count($all), count($without));
            foreach ($without as $l) {
                $this->assertSame(0, $l['accounts'], 'jen jednotky, ke kterým nikdo nemá účet');
            }
            $l = $all[0];
            $this->assertStringEndsWith('/pripojit/abcdef0123456789abcdef01?jednotka=' . (int) $l['unit']['id'], $l['target']);
            $html = self::view('letters.php', ['letters' => [$l], 'all' => true, 'p' => moda_poster(false), 'hasJoin' => true, 'contact' => 'Jan Novák, 777 123 456']);
            $this->assertStringContainsString('Jednotka ' . e($l['label']), $html);
            $this->assertStringContainsString('Nemáte internet?', $html);
            $this->assertStringContainsString('už bude vybraná', $html);
            $this->assertStringNotContainsString('style="', $html, 'CSP: žádné vložené styly');
        } finally {
            self::setSetting('join_on', $on !== '' ? $on : null);
            self::setSetting('join_token', $tok !== '' ? $tok : null);
        }
    }

    public function testJoinFormPreselectsUnitFromQr(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_join.php');
        $this->assertStringContainsString("\$_GET['jednotka']", $src);
        $this->assertStringContainsString("val('SELECT 1 FROM units WHERE id = ?', [\$pre])", $src, 'neexistující jednotka se nepředvybere');
    }

    public function testBoardPrintPartsAndPosts(): void
    {
        q("INSERT INTO posts (title, body, visibility, pinned, published_at) VALUES ('Odstávka vody', 'Ve **středu** od 8 do 12 hodin nepoteče voda.', 'public', 1, ?)", [date('Y-m-d H:i:s')]);
        $pinned = (int) db()->lastInsertId();
        q("INSERT INTO posts (title, body, visibility, pinned, published_at) VALUES ('Stará zpráva', 'x', 'public', 0, '2020-01-01 10:00:00')");
        $old = (int) db()->lastInsertId();
        try {
            $b = moda_board_print();
            $this->assertContains($pinned, $b['selected'], 'připnuté je předvybrané');
            $this->assertNotContains($old, $b['selected'], 'staré oznámení předvybrané není');
            $this->assertLessThanOrEqual(4, count($b['selected']));
            $html = self::view('board_print.php', ['b' => $b, 'parts' => array_keys(BOARD_PRINT_PARTS)]);
            $this->assertStringContainsString('Odstávka vody', $html);
            $this->assertStringContainsString('<strong>středu</strong>', $html, 'oznámení celým textem s formátováním');
            $this->assertStringContainsString('Náš dům má web', $html);
            $this->assertStringNotContainsString('style="', $html);
            // Vypnuté části a vybrané oznámení.
            $b2 = moda_board_print([$old]);
            $html2 = self::view('board_print.php', ['b' => $b2, 'parts' => ['oznameni']]);
            $this->assertStringContainsString('Stará zpráva', $html2);
            $this->assertStringNotContainsString('<h3>Odstávka vody', $html2);
            $this->assertStringNotContainsString('Náš dům má web', $html2, 'registrace vypnutá');
            $this->assertStringContainsString('Víc na webu domu', $html2, 'bez registrace aspoň adresa webu');
        } finally {
            q('DELETE FROM posts WHERE id IN (?, ?)', [$pinned, $old]);
        }
    }

    public function testRoutesAndLinks(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_moda.php');
        $this->assertStringContainsString("'/admin/plakat/schranky'", $routes);
        $this->assertStringContainsString("'/admin/vyveska/tisk'", $routes);
        $this->assertStringContainsString('/admin/vyveska/tisk', (string) file_get_contents($root . '/app/views/admin/board.php'));
        $this->assertStringContainsString('/admin/plakat/schranky', (string) file_get_contents($root . '/app/views/ext/moda/poster.php'));
    }

    public function testPrintHubAndContacts(): void
    {
        $g = moda_print_catalog('2026-12-02');
        $this->assertArrayHasKey('Nástěnka a schránky', $g);
        $this->assertArrayHasKey('Pro výbor', $g);
        $hrefs = array_merge(...array_map(fn($items) => array_column($items, 1), array_values($g)));
        foreach (['/admin/vyveska/tisk', '/admin/plakat/schranky', '/admin/kontakty/tisk', '/admin/odecty/protokol/2026-11'] as $h) {
            $this->assertContains($h, $hrefs);
        }
        $html = self::view('print_hub.php', ['groups' => $g]);
        $this->assertStringContainsString('Tiskové sestavy', $html);
        $this->assertStringNotContainsString('style="', $html);
        $c = moda_contacts_print();
        $this->assertNotEmpty($c, 'ukázkový dům má kontakty');
        $html = self::view('contacts_print.php', ['groups' => $c, 'p' => moda_poster(false)]);
        $first = array_values($c)[0]['rows'][0];
        $this->assertStringContainsString(e($first['name']), $html);
        $this->assertStringNotContainsString('style="', $html);
        $this->assertTrue(admin_nav_active('/admin/tisk', '/admin/tisk'));
        $this->assertContains('/admin/tisk', array_merge(...array_column(ADMIN_HUBS, 1)), 'v menu v části Tisk a nástěnka');
    }

    /** Každá tisková sestava má na každé stránce QR kód stránky, odkud je (okrajové pole @page v samostatném CSS). */
    public function testPrintSourceQrOnEveryPage(): void
    {
        $this->assertSame('/aktuality', print_source_url('/admin/vyveska/tisk'));
        $this->assertSame('/kontakty', print_source_url('/admin/kontakty/tisk'));
        $this->assertSame('/hlasovani/7', print_source_url('/admin/hlasovani/7/listky'));
        $this->assertSame('/admin/predani', print_source_url('/admin/predani'), 'sestavy výboru vedou na sebe');
        $this->assertStringEndsWith('/3', (string) print_source_url('/admin/terminy/3/zapis'), 'zápis vede na stránku shromáždění/termínu');
        $this->assertNull(print_source_url('/admin/jednotky/stitky/1/tisk'), 'štítky na zvonky QR kód nemají');
        $this->assertNull(print_source_url('/admin/terminy'), 'běžná stránka není sestava');
        $css = print_source_css('/admin/kontakty/tisk', '2026-12-02');
        $this->assertStringContainsString('@bottom-right { content: url("data:image/svg+xml;base64,', $css);
        $this->assertStringContainsString('/kontakty  ·  vytištěno 2. 12. 2026', $css);
        $this->assertStringContainsString('margin-bottom: 24mm', $css);
        $this->assertSame('', print_source_css('/admin'));
        $this->assertStringContainsString('/tisk/zdroj.css?z=%2Fadmin%2Fkontakty%2Ftisk', print_source_link('/admin/kontakty/tisk'));
        $this->assertSame('', print_source_link('/admin'));
        foreach (['layout.php', 'layout_bare.php'] as $l) {
            $this->assertStringContainsString('print_source_link(', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/' . $l), $l);
        }
    }
}
