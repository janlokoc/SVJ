<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Drobná zjednodušení administrace domu (12/2026): spodní lišta Přehled / Napsat / Lidé / Finance / Vše, plakát a vzory
 * jen na jednom místě, Smazat v řádcích jako nebezpečná akce v nabídce „…“, předvyplněný dokument při nahrání,
 * surový text pro AI pod „Pro pokročilé“ a ukázkové stanovy s diakritikou.
 */
final class AdminZjednoduseniTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function layout(string $path): string
    {
        $GLOBALS['PATH'] = $path;
        $content = '<p>obsah</p>';
        $title = 'Test';
        ob_start();
        require $this->root() . '/app/views/layout.php';
        return (string) ob_get_clean();
    }

    private function view(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require $this->root() . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    public function testDockHasWriteAndPeopleMenus(): void
    {
        $all = ADMIN_NAV_BASE;
        $dock = admin_dock($all);
        $this->assertSame(['prehled', 'napsat', 'lide', 'finance'], array_keys($dock), 'Vše přidá šablona');
        $this->assertSame(['/admin/aktuality/nova', '/admin/zpravy/nova', '/admin/dokumenty/novy'], array_column($dock['napsat'][3], 0));
        $this->assertSame(['Nová aktualita', 'Zpráva e-mailem', 'Nahrát dokument'], array_column($dock['napsat'][3], 1));
        $this->assertSame(['/admin/uzivatele', '/admin/jednotky'], array_column($dock['lide'][3], 0));
        $this->assertSame('lide', $dock['lide'][2], 'Lidé svítí v oblasti Lidé a jednotky');
        $this->assertSame([], $dock['prehled'][3]);
        // Vypnutá funkce (stránka není v menu domu) v nabídce chybí; prázdná nabídka zmizí celá.
        $noDocs = admin_dock(array_diff_key($all, ['/admin/dokumenty' => 1]));
        $this->assertSame(['/admin/aktuality/nova', '/admin/zpravy/nova'], array_column($noDocs['napsat'][3], 0));
        $none = admin_dock(array_diff_key($all, array_flip(['/admin/aktuality', '/admin/zpravy', '/admin/dokumenty'])));
        $this->assertArrayNotHasKey('napsat', $none);
    }

    public function testDockInLayout(): void
    {
        $this->loginAs('admin');
        $html = $this->layout('/admin/jednotky');
        $this->assertSame(1, preg_match('~<nav class="admin-dock"[^>]*>(.*?)</nav>~s', $html, $m));
        $dock = $m[1];
        foreach (['Přehled', 'Napsat', 'Lidé', 'Finance', 'Vše'] as $label) {
            $this->assertStringContainsString('<span>' . $label . '</span>', $dock, $label);
        }
        $this->assertStringNotContainsString('Rozhodování', $dock, 'ostatní oblasti jsou pod Vše');
        $this->assertStringNotContainsString('<span>Technika</span>', $dock);
        $this->assertSame(2, substr_count($dock, 'data-admin-dock-pop'), 'Napsat a Lidé jsou nabídky');
        foreach (['/admin/aktuality/nova', '/admin/zpravy/nova', '/admin/dokumenty/novy', '/admin/uzivatele', '/admin/jednotky'] as $href) {
            $this->assertStringContainsString('href="' . url($href) . '"', $dock, $href);
        }
        $this->assertMatchesRegularExpression('~<summary aria-current="true">[^<]*<svg[^>]*>.*?</svg><span>Lidé</span>~s', $dock, 'na Jednotkách svítí Lidé');
        $this->assertStringContainsString('data-admin-dock-menu', $dock, 'Vše otevře celé menu');
        $js = (string) file_get_contents($this->root() . '/assets/app.js');
        $this->assertStringContainsString('[data-admin-dock-pop]', $js);
        $css = (string) file_get_contents($this->root() . '/assets/style.css');
        $this->assertStringContainsString('.admin-dock-menu { position: fixed; left: .5rem; right: .5rem;', $css, 'nabídka přes šířku obrazovky, nic se neořízne');
    }

    public function testPosterOnlyOnceAndTemplatesUnderPrint(): void
    {
        $hrefs = array_column(array_merge(...array_values(moda_print_catalog('2026-12-02'))), 1);
        foreach ($hrefs as $h) {
            $this->assertDoesNotMatchRegularExpression('~^/admin/plakat(\?|$)~', $h, 'plakát je jen záložkou Tisku a nástěnky');
        }
        $this->assertStringNotContainsString('/admin/plakat', (string) file_get_contents($this->root() . '/app/views/admin/settings.php'), 'v Nastavení odkaz na plakát není');
        // Vzory: v menu nejsou, adresa platí, patří k Tisku a nástěnce a vede na ně odkaz odtud.
        $this->assertContains('/admin/vzory', ADMIN_MENU_HIDDEN);
        $this->assertNotContains('/admin/vzory', ADMIN_AREAS['rozhodovani'][2]);
        $this->assertSame('komunikace', admin_area_of('/admin/vzory'));
        $this->assertStringContainsString("\$route('GET', '/admin/vzory'", (string) file_get_contents($this->root() . '/app/ext/routes_vzory_dum.php'));
        $hub = $this->view('ext/moda/print_hub', ['groups' => moda_print_catalog('2026-12-02')]);
        $this->assertStringContainsString('href="' . url('/admin/vzory') . '">Vzory pro papírovou agendu</a>', $hub);
        $this->loginAs('admin');
        $html = $this->layout('/admin/tisk');
        $menu = substr($html, (int) strpos($html, 'id="admin-menu"'), (int) strpos($html, '<nav class="admin-dock"') - (int) strpos($html, 'id="admin-menu"'));
        $this->assertStringNotContainsString('href="' . url('/admin/vzory') . '"', $menu, 'Vzory nejsou v menu');
        $this->assertStringContainsString('href="' . url('/admin/tisk') . '"', $menu);
    }

    public function testRowDeleteIsDangerActionBehindMenu(): void
    {
        $html = row_delete('/admin/kontakty/5/smazat', 'Opravdu smazat kontakt „<b>Jana</b>“?', '<b>Jana</b>');
        $this->assertStringStartsWith('<details class="row-more" data-row-more>', $html);
        $this->assertStringContainsString('<form method="post" action="' . url('/admin/kontakty/5/smazat') . '" data-confirm="Opravdu smazat kontakt „&lt;b&gt;Jana&lt;/b&gt;“?">', $html, 'potvrzení zůstává, escapované');
        $this->assertStringContainsString('name="_csrf"', $html);
        $this->assertStringContainsString('class="row-delete"', $html);
        $this->assertStringContainsString('Další akce: &lt;b&gt;Jana&lt;/b&gt;', $html, 'čtečka pozná řádek');
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('Smazat hlášení</button>', row_delete('/admin/zavady/1/smazat', 'Opravdu?', '', 'Smazat hlášení'));
        // Všechny hlavní seznamy používají stejnou šablonu – žádné „Smazat“ jako odkaz vedle Upravit.
        foreach (['contacts', 'documents', 'posts', 'crud_list', 'tickets'] as $v) {
            $src = (string) file_get_contents($this->root() . '/app/views/admin/' . $v . '.php');
            $this->assertStringContainsString('row_delete(', $src, $v);
            $this->assertStringNotContainsString('class="link-danger" type="submit">Smazat', $src, $v);
        }
        $css = (string) file_get_contents($this->root() . '/assets/style.css');
        $this->assertStringContainsString('.row-delete { display: inline-flex;', $css);
        $this->assertStringContainsString('details.row-more > summary::after, details.admin-dock-pop > summary::after { content: none;', $css, 'bez „Zobrazit / Skrýt“');
        $this->assertStringContainsString('[data-row-more]', (string) file_get_contents($this->root() . '/assets/app.js'));
    }

    public function testRowDeleteInRenderedLists(): void
    {
        $this->loginAs('admin');
        $contacts = all("SELECT * FROM contacts WHERE grp <> 'vybor' ORDER BY sort, id");
        $this->assertNotEmpty($contacts, 'ukázkový dům má kontakty');
        $def = crud_defs()['odecty'];
        $rows = all("SELECT * FROM {$def['table']} ORDER BY {$def['order']} LIMIT 3");
        $html = $this->view('admin/crud_list', ['title' => $def['title'], 'slug' => 'odecty', 'def' => $def, 'rows' => $rows]);
        if ($rows) {
            $this->assertSame(count($rows), substr_count($html, 'class="row-delete"'), 'u každého odečtu');
            $this->assertStringContainsString('/admin/odecty/' . $rows[0]['id'] . '/smazat', $html);
        }
        $docs = all('SELECT * FROM documents ORDER BY id LIMIT 2');
        $html = $this->view('admin/documents', ['title' => 'Dokumenty', 'docs' => $docs, 'cat' => '']);
        $this->assertSame(count($docs), substr_count($html, 'class="row-delete"'));
        $this->assertStringContainsString('>Upravit</a>', $html, 'Upravit zůstává vidět');
    }

    public function testDocumentPrefillFromFilename(): void
    {
        $this->assertSame('Zapis ze shromazdeni 2025 06', doc_title_from_filename('zapis_ze_shromazdeni-2025-06.pdf'));
        $this->assertSame('Vyúčtování služeb 2025', doc_title_from_filename('Vyúčtování_služeb__2025.PDF'));
        $this->assertSame('Stanovy', doc_title_from_filename('C:\\fakepath\\stanovy.docx'));
        $this->assertSame('', doc_title_from_filename('.pdf'));
        foreach (['Vyúčtování_služeb_2025.pdf' => 'oznameni', 'rozvaha-2025.pdf' => 'uzaverky', 'revize-vytahu.pdf' => 'technicke', 'Zápis_shromáždění.pdf' => 'zapisy', 'stanovy-SVJ.pdf' => 'zakladni',
            'smlouva_o_dilo.pdf' => 'zakladni', 'Pozvanka-revize-plynu.pdf' => 'pozvanky', 'PENB.pdf' => 'technicke', 'plna_moc.pdf' => 'formulare',
            'nabidka-okna.pdf' => 'nabidky', 'foto.jpg' => ''] as $file => $cat) {
            $this->assertSame($cat, doc_category_guess($file), $file);
            $this->assertTrue($cat === '' || isset(CATEGORIES[$cat]), $cat);
        }
        foreach (DOC_CATEGORY_WORDS as [$word, $cat]) {
            $this->assertSame(search_norm($word), $word, 'slova bez diakritiky, malými písmeny');
            $this->assertArrayHasKey($cat, CATEGORIES);
        }
        $form = $this->view('admin/document_form', ['title' => 'Nahrát dokument', 'errors' => [],
            'doc' => ['id' => 0, 'title' => '', 'category' => 'oznameni', 'visibility' => 'public', 'doc_date' => '2026-12-20', 'filename' => null, 'original_name' => '', 'external_url' => null, 'unit_id' => null]]);
        $this->assertStringContainsString('data-doc-prefill="' . e(json_encode(DOC_CATEGORY_WORDS)) . '"', $form);
        $this->assertStringContainsString('data-doc-title', $form);
        $this->assertStringContainsString('data-doc-category', $form);
        $js = (string) file_get_contents($this->root() . '/assets/app.js');
        $this->assertStringContainsString("[data-doc-prefill]", $js);
        $this->assertStringContainsString("doc_title_from_filename((string) \$up[1])", (string) file_get_contents($this->root() . '/app/routes_admin.php'), 'bez JavaScriptu název doplní server');
    }

    public function testAiRulesRawTextOnlyForAdvanced(): void
    {
        $html = $this->view('ext/aictx/rules', ['rules' => ['text' => '- Čl. 8: Shromáždění je usnášeníschopné.', 'manual' => false, 'doc' => null, 'title' => '', 'stale' => false, 'at' => ''],
            'draft' => null, 'error' => '', 'house' => "Údaje o domě:\n<dum>\nSpolečenství: SVJ\n</dum>", 'houseOn' => true, 'doc' => null]);
        $this->assertStringContainsString('<textarea name="rules"', $html, 'čitelné pole pravidel je vidět');
        $this->assertSame(1, preg_match('~<details class="card aictx-advanced">\s*<summary><strong>Pro pokročilé:</strong>(.*?)</details>~s', $html, $m));
        $this->assertStringContainsString('&lt;dum&gt;', $m[1], 'surový text jen v rozbalovací části');
        $this->assertSame(1, substr_count($html, '&lt;dum&gt;'));
    }

    /** Ukázkové stanovy dřív neměly diakritiku (PDF se standardním písmem bez češtiny) – a tak ani výtah pro AI. */
    public function testDemoStatutesKeepDiacritics(): void
    {
        require_once $this->root() . '/app/seed_demo.php';
        $f = tempnam(sys_get_temp_dir(), 'stanovy') . '.pdf';
        file_put_contents($f, demo_pdf('Stanovy společenství', ['Článek 8 Shromáždění. Shromáždění svolává výbor „pozvánkou“ (vyvěšenou) – 15 dnů předem.',
            'Shromáždění je usnášeníschopné, jsou-li přítomni vlastníci s většinou hlasů.']));
        $text = doc_text_extract($f, 'pdf');
        @unlink($f);
        $this->assertStringContainsString('Stanovy společenství', $text);
        $this->assertStringContainsString('Shromáždění svolává výbor „pozvánkou“ (vyvěšenou) – 15 dnů předem.', $text);
        $this->assertSame('- Čl. 8: Shromáždění je usnášeníschopné, jsou-li přítomni vlastníci s většinou hlasů.', aictx_rules_extract($text));
        $seed = (string) file_get_contents($this->root() . '/app/seed_demo.php');
        $this->assertStringContainsString("'Shromáždění je usnášeníschopné, jsou-li přítomni vlastníci s většinou hlasů.'", $seed);
        $this->assertStringNotContainsString("'Shromazdeni je", $seed);
        $this->assertGreaterThanOrEqual(9, DEMO_CONTENT_VERSION, 'ukázka se po nasazení založí znovu s novými stanovami');
    }
}
