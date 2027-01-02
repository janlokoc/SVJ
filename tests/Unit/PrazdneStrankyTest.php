<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Stránka, na které ještě nic není (app/prazdno_lib.php): co tu bude, příklad a jediný první krok; bez hledání, filtrů a prázdné tabulky. */
final class PrazdneStrankyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!function_exists('help_link')) {   // odkaz do nápovědy v hlavičkách stránek
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
    }

    protected function tearDown(): void
    {
        unset($_SESSION['uid'], $_SESSION['pv'], $GLOBALS['PLAN_READONLY']);
        user(true);
        parent::tearDown();
    }

    private function view(string $view, array $data): string
    {
        extract($data);
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array<string, array{string, array<string, mixed>, string}> šablona, data prázdného domu, první krok */
    public static function adminPages(): array
    {
        $none = ['otevrene' => 0, 'moje' => 0, 'po-terminu' => 0, 'vse' => 0];
        $out = ['aktuality' => ['admin/posts', ['posts' => []], '/admin/aktuality/nova'], 'hlasování' => ['admin/polls', ['polls' => []], '/admin/hlasovani/nove'],
            'dokumenty' => ['admin/documents', ['docs' => [], 'cat' => ''], '/admin/dokumenty/novy'], 'jednotky' => ['admin/units', ['units' => [], 'people' => []], '/admin/jednotky/import'],
            'závady' => ['admin/tickets', ['tickets' => [], 'counts' => $none, 'filter' => 'otevrene', 'files' => [], 'log' => [], 'admins' => [], 'suppliers' => []], '/zavady?zpet=admin']];
        $sum = ['count' => 0, 'cost' => 0, 'estimate_open' => 0, 'payout' => 0, 'claims' => 0, 'deductible' => 0, 'net' => 0];
        $out += ['ankety' => ['admin/surveys', ['surveys' => []], '/admin/ankety/nova'], 'termíny' => ['admin/events', ['events' => [], 'assemblies' => 0], '/admin/terminy/novy'],
            'prostory' => ['admin/spaces', ['resources' => [], 'byResource' => []], '/admin/prostory/novy'], 'e-maily' => ['admin/mailings', ['mailings' => []], '/admin/zpravy/nova'],
            'práce dodavatelů' => ['ext/cinnosti/admin', ['tasks' => [], 'grid' => [], 'suppliers' => [], 'pins' => []], '/admin/cinnosti/nova'],
            'shromáždění' => ['ext/shromazdeni/admin_list', ['upcoming' => [], 'past' => []], '/admin/shromazdeni/svolat'],
            'smlouvy' => ['ext/modf/contracts', ['rows' => [], 'kind' => '', 'feed' => ''], '/admin/smlouvy/nova'],
            'úkoly' => ['ext/ukoly/list', ['tasks' => [], 'counts' => $none, 'filter' => 'otevrene', 'ro' => false, 'proposals' => 0], '/admin/ukoly/novy'],
            'opravy' => ['ext/opravy/list', ['rows' => [], 'f' => ['rok' => 2027, 'stav' => '', 'pojistne' => false, 'q' => ''], 'years' => [2027], 'totals' => $sum, 'yearTotals' => $sum, 'none' => true], '/admin/opravy/nova'],
            'faktury' => ['ext/vydaje/list', ['rows' => [], 'f' => ['rok' => 2027, 'kategorie' => '', 'stav' => ''], 'years' => [2027], 'year' => 2027, 'summary' => [], 'pending' => 0, 'late' => 0, 'canApprove' => true, 'none' => true], '/admin/vydaje/nova'],
            'brigády' => ['ext/brigady/admin', ['upcoming' => [], 'past' => [], 'others' => []], '/admin/brigady/nova'],
            'adresy' => ['ext/adresy/list', ['o' => ['rows' => [], 'missing' => 0, 'people' => 0, 'lost' => []], 'ask' => 0, 'errors' => [], 'open' => '', 'in' => []], '/admin/jednotky/import'],
            'nálezy' => ['ext/revize/findings', ['rows' => [], 'filter' => 'open', 'counts' => ['open' => 0, 'overdue' => 0], 'none' => true], '/admin/revize'],
            'naplánované' => ['ext/komunikace/scheduled', ['waiting' => [], 'done' => []], '/admin/zpravy/nova'],
            'pohledávky' => ['ext/ledger/kniha_house', ['book' => ['rows' => [], 'total' => []]], '/admin/ucetnictvi#tabulka']];
        foreach (['revize' => '/admin/revize/katalog', 'klice' => '/admin/klice/novy', 'dodavatele' => '/admin/dodavatele/novy', 'odecty' => '/admin/odecty/dalkove'] as $slug => $first) {
            $out[$slug] = ['admin/crud_list', ['slug' => $slug, 'rows' => []], $first];
        }
        return $out;
    }

    private function adminView(string $view, array $data): string
    {
        return $this->view($view, $data + (isset($data['slug']) ? ['def' => crud_defs()[$data['slug']]] : []));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function testEmptyAdminPageHasOneFirstStepAndNoTools(string $view, array $data, string $first): void
    {
        $this->loginAs('admin');
        $html = $this->adminView($view, $data);
        $this->assertSame(1, substr_count($html, 'class="empty-state"'));
        $this->assertStringContainsString('<div class="empty-sample" aria-hidden="true"><p>Příklad</p>', $html);
        $this->assertSame(1, preg_match_all('~<p class="empty-(?:new|go)"><a class="btn" href="([^"]+)"~', $html, $m), 'jediný první krok');
        $this->assertSame(url($first), html_entity_decode($m[1][0]));
        foreach (['<table', 'class="chips"', 'type="search"', 'class="lead"'] as $tool) {
            $this->assertStringNotContainsString($tool, $html, $tool);
        }
        if (str_contains($html, 'empty-new"><a class="btn"')) {   // na telefonu se přidává jen pod +: věta na něj ukáže a nabídka ho má
            $this->assertStringContainsString('class="empty-plus"', $html);
            $this->assertNotSame([], page_create($html)[1]);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function testAuditorGetsNoFirstStep(string $view, array $data, string $first): void
    {
        $id = (int) val("SELECT id FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1");
        q("UPDATE users SET role = 'kontrola' WHERE id = ?", [$id]);
        try {
            $this->loginAs('kontrola');
            $this->assertTrue(is_audit());
            $html = $this->adminView($view, $data);
            $this->assertStringContainsString('class="empty-state"', $html);
            $this->assertStringNotContainsString('<p class="empty-new">', $html);
            $this->assertStringNotContainsString('class="empty-go"', $html);
            $this->assertStringNotContainsString('class="empty-plus"', $html);
        } finally {
            q("UPDATE users SET role = 'resident' WHERE id = ?", [$id]);
        }
    }

    public function testNothingToAddWhenFeatureIsReadOnly(): void
    {
        $this->loginAs('admin');
        $this->assertTrue(empty_can_add('/admin/aktuality/nova'));
        $GLOBALS['PLAN_READONLY'] = 'revize';
        $this->assertFalse(empty_can_add('/admin/aktuality/nova'));
    }

    /** Stránky, kam záznamy přicházejí od lidí: výbor čeká, tlačítko nemá. */
    public function testPagesFilledByOthersHaveNoStep(): void
    {
        $this->loginAs('admin');
        foreach ([['ext/zadosti/admin', ['rows' => [], 'f' => 'cekaji', 'pending' => 0, 'enabled' => true, 'none' => true]], ['reports/admin_list', ['rows' => [], 'filter' => 'open', 'counts' => [], 'base' => '/admin/hlaseni']],
            ['ext/listing/admin', ['rows' => [], 'reports' => [], 'penb' => ['valid' => true, 'class' => 'C']]]] as [$view, $data]) {
            $html = $this->view($view, $data);
            $this->assertStringContainsString('class="empty-state"', $html, $view);
            $this->assertDoesNotMatchRegularExpression('~class="empty-(new|go|plus)"~', $html, $view);
            $this->assertStringNotContainsString('class="chips"', $html, $view);
        }
    }

    /** Obyvatel smí začít sám jen tam, kde jde o jeho věc: inzerát a zpráva k bytu. */
    public function testResidentOwnFirstStep(): void
    {
        $this->loginAs('resident');
        $ad = fn(bool $can) => $this->view('ext/listing/list', ['rows' => [], 'covers' => [], 'canCreate' => $can, 'mine' => []]);
        $this->assertStringContainsString('Podat první inzerát', $ad(true));
        $this->assertStringNotContainsString('Podat první inzerát', $ad(false));
        $flat = fn(int $other) => $this->view('ext/unitcase/list', ['units' => [1 => ['name' => '101', 'other' => $other]], 'cases' => [], 'side' => 'tenant']);
        $this->assertSame(1, substr_count($flat(1), '/byt/novy'), 'jediné tlačítko');
        $this->assertStringNotContainsString('/byt/novy', $flat(0));
    }

    public function testResidentPages(): void
    {
        $pages = [['posts', ['posts' => []]], ['polls', ['polls' => []]], ['documents', ['groups' => [], 'cat' => '', 'search' => '', 'hidden' => 0]], ['surveys', ['surveys' => []]],
            ['events', ['upcoming' => [], 'past' => [], 'feed' => 'https://dum.example/kalendar.ics']], ['reservations', ['resources' => [], 'rows' => [], 'errors' => []]], ['ext/galerie/list', ['albums' => []]],
            ['ext/cinnosti/residents', ['rows' => []]], ['ext/shromazdeni/resident_list', ['upcoming' => [], 'past' => []]], ['ext/revizedomu/page', ['rows' => []], 0],
            ['payments', ['rows' => [], 'hasUnits' => true, 'showState' => true], 0], ['forum', ['threads' => [], 'blocked' => [], 'reported' => []], 0], ['ext/opravy/dum', ['list' => []], 0],
            ['ext/listing/list', ['rows' => [], 'covers' => [], 'canCreate' => true, 'mine' => []], 0], ['ext/unitcase/list', ['units' => [1 => ['name' => '101', 'other' => 1]], 'cases' => [], 'side' => 'owner'], 0]];
        foreach ([['resident', 0], ['admin', 1]] as [$role, $steps]) {
            $this->loginAs($role);
            foreach ($pages as $page) {
                [$view, $data] = $page;
                $html = $this->view($view, $data);
                $this->assertStringContainsString('class="empty-state"', $html, $view);
                $this->assertSame($page[2] ?? $steps, substr_count($html, 'class="empty-new"'), "$role · $view");
                $this->assertStringNotContainsString('class="chips"', $html);
                $this->assertStringNotContainsString('type="search"', $html);
                foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
                    preg_match_all('/>([^<>]*\p{L}{2}[^<>]*)</u', (string) strstr((string) strstr($html, '<section class="empty-state"'), '</section>', true) . '<', $m);
                    foreach (array_map('trim', $m[1]) as $text) {
                        $this->assertArrayHasKey($text, lang_dictionary($lang), "$lang: $text");
                    }
                }
            }
        }
    }

    public function testHiddenDocumentsAreNotCalledEmpty(): void
    {
        $html = $this->view('documents', ['groups' => [], 'cat' => '', 'search' => '', 'hidden' => 3]);
        $this->assertStringNotContainsString('empty-state', $html);
        $this->assertStringContainsString('Další dokumenty (3)', $html);
    }

    /** Prázdný výběr není prázdná stránka: filtr zůstává, jinak by z něj nevedla cesta zpět. */
    public function testEmptyFilterKeepsTools(): void
    {
        $this->loginAs('admin');
        $docs = $this->view('admin/documents', ['docs' => [], 'cat' => array_key_first(CATEGORIES)]);
        $this->assertStringContainsString('class="chips"', $docs);
        $this->assertStringContainsString('V této kategorii zatím nic není.', $docs);
        $this->assertStringNotContainsString('<table', $docs, 'bez osiřelé hlavičky tabulky');
        $search = $this->view('documents', ['groups' => [], 'cat' => '', 'search' => 'výtah', 'hidden' => 0]);
        $this->assertStringContainsString('type="search"', $search);
        $this->assertStringNotContainsString('empty-state', $search);
    }
}
