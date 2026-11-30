<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Katalog funkcí s hodnotou pro dům (app/catalog_data.php, app/ext/katalog_lib.php, stránka /funkce). */
final class CatalogTest extends TestCase
{
    /** Obrazovky administrace, které nejsou funkcí domu (rozcestníky, nastavení, nápověda). */
    private const NOT_FEATURES = ['/admin', '/admin/pruvodce', '/admin/napoveda', '/admin/nastaveni', '/admin/novinky'];

    public function testEveryEntryIsComplete(): void
    {
        $keys = [];
        foreach (catalog_flat() as $it) {
            $k = $it['key'];
            $keys[] = $k;
            $this->assertNotSame('', trim((string) ($it['name'] ?? '')), "$k: name");
            foreach (['problem', 'gain'] as $f) {
                $this->assertGreaterThan(20, mb_strlen((string) ($it[$f] ?? '')), "$k: $f");
            }
            $this->assertNotEmpty($it['for'], $k);
            $this->assertSame([], array_diff($it['for'], array_keys(CATALOG_FOR)), $k);
            if (isset($it['plan'])) {
                $this->assertArrayHasKey($it['plan'], PLAN_FEATURES, "$k: plan");
            }
            if (isset($it['help'])) {
                $this->assertFileExists(dirname(__DIR__, 2) . '/app/help/' . $it['help'] . '.php', "$k: návod");
            }
            $this->assertDoesNotMatchRegularExpression('/\d\s?Kč/u', $it['problem'] . $it['gain'], "$k: ceny patří do ceníku");
        }
        $this->assertSame(count($keys), count(array_unique($keys)), 'klíče jsou jedinečné');
    }

    /** Každá funkce edic (PLAN_FEATURES) má v katalogu záznam. */
    public function testEveryPlanFeatureIsInCatalog(): void
    {
        $plans = array_filter(array_column(catalog_flat(), 'plan'));
        $missing = array_diff(array_keys(PLAN_FEATURES), $plans, ['vzhledy-plus']);   // vzhledy-plus je součást „Šablony, barvy a logo“
        $this->assertSame([], array_values($missing), 'funkce bez záznamu v katalogu');
    }

    /** Každá obrazovka z menu administrace (základní i rozšíření) patří k některé funkci katalogu. */
    public function testEveryAdminScreenIsInCatalog(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        preg_match('/\$adminNav = \[(.*?)\];/s', $layout, $m);
        preg_match_all("~'(/admin[a-z/-]*)' =>~", $m[1] ?? '', $mm);
        $screens = array_unique(array_merge($mm[1], array_keys($GLOBALS['EXT_ADMIN_NAV'] ?? [])));
        $this->assertGreaterThan(20, count($screens));
        $covered = array_merge(...array_column(catalog_flat(), 'admin'));
        $missing = array_diff($screens, $covered, self::NOT_FEATURES);
        $this->assertSame([], array_values($missing), 'obrazovky bez záznamu v katalogu');
    }

    /** CSP povoluje jen skripty ze souborů: filtr katalogu je v app.js, ne vložený ve stránce (oprava: filtr nefungoval). */
    public function testFilterScriptIsNotInline(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringNotContainsString('<script', (string) file_get_contents($root . '/app/views/platform/features.php'));
        $this->assertStringContainsString('[data-cat-for]', (string) file_get_contents($root . '/assets/app.js'));
    }

    public function testEditionComesFromPlanFeatures(): void
    {
        $byKey = array_column(catalog_flat(), null, 'key');
        $this->assertSame('premium', $byKey['vydaje']['edition']);
        $this->assertSame('Edice Premium', $byKey['vydaje']['edition_label']);
        $this->assertSame('standard', $byKey['plan-oprav']['edition']);
        $this->assertSame('free', $byKey['hlasovani']['edition']);
        $this->assertStringContainsString('z kreditu služeb', $byKey['ai']['edition_label']);
    }
}
