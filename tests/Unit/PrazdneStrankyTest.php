<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Stránka, na které ještě nic není (app/prazdno_lib.php): co tu bude, příklad a jediný první krok; bez hledání, filtrů a prázdné tabulky. */
final class PrazdneStrankyTest extends TestCase
{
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
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    /** @return array<string, array{string, array<string, mixed>, string}> šablona, data prázdného domu, první krok */
    public static function adminPages(): array
    {
        $none = ['otevrene' => 0, 'moje' => 0, 'po-terminu' => 0, 'vse' => 0];
        $out = ['aktuality' => ['admin/posts', ['posts' => []], '/admin/aktuality/nova'], 'hlasování' => ['admin/polls', ['polls' => []], '/admin/hlasovani/nove'],
            'dokumenty' => ['admin/documents', ['docs' => [], 'cat' => ''], '/admin/dokumenty/novy'], 'jednotky' => ['admin/units', ['units' => [], 'people' => []], '/admin/jednotky/import'],
            'závady' => ['admin/tickets', ['tickets' => [], 'counts' => $none, 'filter' => 'otevrene', 'files' => [], 'log' => [], 'admins' => [], 'suppliers' => []], '/zavady?zpet=admin']];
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

    public function testResidentPages(): void
    {
        $pages = [['posts', ['posts' => []]], ['polls', ['polls' => []]], ['documents', ['groups' => [], 'cat' => '', 'search' => '', 'hidden' => 0]]];
        foreach ([['resident', 0], ['admin', 1]] as [$role, $steps]) {
            $this->loginAs($role);
            foreach ($pages as [$view, $data]) {
                $html = $this->view($view, $data);
                $this->assertStringContainsString('class="empty-state"', $html, $view);
                $this->assertSame($steps, substr_count($html, 'class="empty-new"'), "$role · $view");
                $this->assertStringNotContainsString('class="chips"', $html);
                $this->assertStringNotContainsString('type="search"', $html);
                foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
                    preg_match_all('/>([^<>]*\p{L}{2}[^<>]*)</u', substr($html, (int) strpos($html, '<section class="empty-state"')), $m);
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
