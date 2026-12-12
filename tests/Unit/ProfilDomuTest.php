<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Profil domu: katalog revizí jen pro to, co dům má, a upozornění na chybějící revize (12/2026). */
final class ProfilDomuTest extends TestCase
{
    private array $saved = [];
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (all("SELECT `key`, value FROM settings WHERE `key` LIKE 'prof\\_%' ESCAPE '\\' OR `key` = 'ap_jmhz'") as $r) {
            $this->saved[$r['key']] = $r['value'];
        }
        q("DELETE FROM settings WHERE `key` LIKE 'prof\\_%' ESCAPE '\\' OR `key` = 'ap_jmhz'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        q("DELETE FROM settings WHERE `key` LIKE 'prof\\_%' ESCAPE '\\' OR `key` = 'ap_jmhz'");
        foreach ($this->saved as $k => $v) {
            q('INSERT INTO settings (`key`, value) VALUES (?, ?)', [$k, $v]);
        }
        foreach ($this->added as $id) {
            q('DELETE FROM maintenance WHERE id = ?', [$id]);
        }
        setting('__reset');
        parent::tearDown();
    }

    private function view(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    public function testEmptyProfileChangesNothing(): void
    {
        $this->assertFalse(profil_filled());
        $this->assertSame([], profil_missing_revisions(), 'bez profilu web nic nevyčítá');
        $this->assertSame([], ap_src_profil(date('Y-m-d')));
        $cat = revize_catalog();
        $this->assertSame('', profil_catalog_applies('vytah-zkouska', $cat['vytah-zkouska']));
        $this->assertSame('ano', profil_catalog_applies('elektro', $cat['elektro']), 'elektřina se týká každého domu');
        $html = $this->view('ext/revkatalog/form', ['catalog' => $cat, 'have' => []]);
        $this->assertStringContainsString('Odborná zkouška výtahu', $html, 'bez profilu katalog ukazuje vše');
        $this->assertStringContainsString('Vyplnit profil domu', $html);
        foreach (PROFIL_CATALOG as $k => $q) {
            $this->assertArrayHasKey($q, PROFIL_QUESTIONS);
            $this->assertTrue(isset($cat[$k]) || in_array($k, array_column($cat, 0), true), $k . ': skupina nebo položka katalogu existuje');
        }
    }

    public function testHouseWithoutLiftIsNotOfferedLiftRevisions(): void
    {
        profil_save(['vytah' => 'ne', 'plyn' => 'ano', 'komin' => 'x', 'kotelna' => 'ne', 'kotelna70' => 'ano', 'hromosvod' => '', 'odmeny' => 'ano']);
        $p = profil_get();
        $this->assertSame(['ne', 'ano', '', '', 'ne', 'ne', '', 'ano'], array_values($p), 'neplatná odpověď = nevím; bez kotelny není výkon nad 70 kW');
        $this->assertSame('1', setting('ap_jmhz'), 'odměny výboru zapnou připomínání JMHZ');
        $cat = revize_catalog();
        $this->assertSame('ne', profil_catalog_applies('vytah-prohlidka', $cat['vytah-prohlidka']));
        $this->assertSame('ne', profil_catalog_applies('vytapeni-70kw', $cat['vytapeni-70kw']));
        $this->assertSame('', profil_catalog_applies('hromosvod-revize', $cat['hromosvod-revize']));
        // Komín: plynový podle otázky na plyn, na pevná paliva podle vlastní otázky (nevím = web nic nevyčítá).
        $this->assertSame('ano', profil_catalog_applies('komin-plyn', $cat['komin-plyn'], ['komin' => 'ano', 'plyn' => 'ano', 'komin_tuha' => '']));
        $this->assertSame('ne', profil_catalog_applies('komin-plyn', $cat['komin-plyn'], ['komin' => 'ano', 'plyn' => 'ne', 'komin_tuha' => 'ano']));
        $this->assertSame('', profil_catalog_applies('komin-tuha', $cat['komin-tuha'], ['komin' => 'ano', 'plyn' => 'ano', 'komin_tuha' => '']));
        $this->assertSame('ne', profil_catalog_applies('komin-tuha', $cat['komin-tuha'], ['komin' => 'ne', 'plyn' => 'ano', 'komin_tuha' => 'ano']));

        $have = array_map('mb_strtolower', array_column(all('SELECT title FROM maintenance'), 'title'));
        $html = $this->view('ext/revkatalog/form', ['catalog' => $cat, 'have' => $have]);
        if (!in_array(mb_strtolower($cat['vytah-zkouska'][1]), $have, true)) {
            $this->assertStringNotContainsString('value="vytah-zkouska"', $html, 'dům bez výtahu revizi výtahu v katalogu nevidí');
            $this->assertStringContainsString('netýká a není tu vidět', $html);
        }
        $this->assertStringContainsString('value="plyn-revize"', $html);

        // Chybějící revize: jen pro to, co dům má (plyn) a co se týká každého domu; ne pro výtah.
        q("DELETE FROM maintenance WHERE lower(title) = lower(?)", [$cat['plyn-revize'][1]]);
        $missing = profil_missing_revisions();
        $this->assertArrayHasKey('plyn-revize', $missing);
        $this->assertArrayNotHasKey('vytah-zkouska', $missing);
        $this->assertArrayNotHasKey('hromosvod-revize', $missing, 'u „nevím“ web nic nevyčítá');
        if (plan_has('revize')) {
            $items = ap_src_profil(date('Y-m-d'));
            $this->assertNotEmpty($items);
            $this->assertStringContainsString('Plyn', implode(' | ', array_column($items, 'title')));
            $this->assertSame('technika', kokpit_area($items[0]));
            $this->assertSame('/admin/revize/katalog', $items[0]['href']);
        }
        // Po přidání z katalogu upozornění zmizí.
        revize_catalog_add(['plyn-revize'], []);
        $this->added[] = (int) val('SELECT MAX(id) FROM maintenance');
        $this->assertArrayNotHasKey('plyn-revize', profil_missing_revisions());

        profil_save(['odmeny' => 'ne']);
        $this->assertSame('0', setting('ap_jmhz'));
        $watch = array_column(kokpit_watch(), 1, 0);
        $this->assertSame('na', $watch['Hlášení o odměnách výboru (JMHZ)'], 'bez odměn se JMHZ domu netýká');
        $this->assertStringContainsString('require_admin()', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_revkatalog.php'));
        $page = $this->view('ext/revkatalog/profil', ['profil' => profil_get(), 'missing' => []]);
        foreach (PROFIL_QUESTIONS as [$q]) {
            $this->assertStringContainsString(e($q), $page);
        }
        $this->assertStringContainsString('csrf', $page);
    }
}
