<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Výběr dodavatele u opravy (app/ext/opravy_lib.php, návrh #54): oslovené firmy a jejich nabídky, porovnání
 * (nejnižší cena, nejkratší termín), výběr převede firmu a cenu do opravy, záznam o výběru k tisku, oprávnění
 * (kontrolní komise jen čte), smazání opravy smaže i nabídky, bezpečný výpis názvu firmy.
 */
final class OpravyVyberTest extends TestCase
{
    private function repair(array $over = []): array
    {
        [$d, $err] = opr_validate($over + ['title' => 'Oprava střechy ' . bin2hex(random_bytes(3)), 'description' => 'Zatéká u komína.', 'status' => 'poptavka'], '2026-12-22');
        $this->assertSame([], $err);
        return opr_get(opr_save($d));
    }
    private function offer(int $repairId, array $over = [], int $id = 0): int
    {
        [$d, $err] = opr_offer_validate($over + ['supplier_name' => 'Firma ' . bin2hex(random_bytes(3)), 'asked_on' => '2026-12-01']);
        $this->assertSame([], $err);
        return opr_offer_save($repairId, $d, $id);
    }
    private function view(string $name, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/opravy/' . $name . '.php';
        return (string) ob_get_clean();
    }
    private function section(array $r): string
    {
        $r = opr_get((int) $r['id']);
        return $this->view('_nabidky', ['r' => $r, 'id' => (int) $r['id'], 'offers' => opr_offers((int) $r['id']), 'choice' => opr_choice((int) $r['id'])]);
    }

    public function testOfferValidation(): void
    {
        [, $err] = opr_offer_validate(['supplier_name' => '', 'price' => 'levně', 'warranty_months' => '2 roky', 'asked_on' => '2026-02-30', 'deadline' => 'brzy']);
        $this->assertContains('Vyberte firmu z evidence dodavatelů, nebo napište její název.', $err);
        $this->assertContains('Cenu nabídky zadejte jako částku v korunách bez DPH.', $err);
        $this->assertContains('Záruku zadejte jako počet měsíců (celé číslo).', $err);
        $this->assertContains('Datum oslovení není platné datum.', $err);
        $this->assertContains('Termín dokončení není platné datum.', $err);
        [, $err] = opr_offer_validate(['supplier_id' => '99999999']);
        $this->assertSame(['Vybraný dodavatel už neexistuje.'], $err);
        // Firma může být jen oslovená – cena, termín a záruka přijdou později.
        [$d, $err] = opr_offer_validate(['supplier_name' => '  Klempíři Vzor  ', 'price' => '', 'warranty_months' => '']);
        $this->assertSame([], $err);
        $this->assertSame('Klempíři Vzor', $d['supplier_name']);
        $this->assertSame(0.0, $d['price']);
        [$d] = opr_offer_validate(['supplier_name' => 'Klempíři Vzor', 'price' => '125 500,50', 'warranty_months' => '60', 'deadline' => '2027-03-31']);
        $this->assertSame(125500.5, $d['price']);
        $this->assertSame(60, $d['warranty_months']);
        $this->assertSame('2027-03-31', $d['deadline']);
    }

    public function testAddAndEditOffer(): void
    {
        $r = $this->repair();
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Střechy Vzor s.r.o.', 'střecha', '', '', '')");
        $sid = (int) db()->lastInsertId();
        $a = $this->offer((int) $r['id'], ['supplier_id' => (string) $sid, 'supplier_name' => 'přepíše evidence']);
        $b = $this->offer((int) $r['id'], ['supplier_name' => 'Pokrývač Vzor', 'price' => '90 000', 'deadline' => '2027-04-30', 'warranty_months' => '24', 'note' => 'Bez lešení.']);
        $offers = opr_offers((int) $r['id']);
        $this->assertSame([$a, $b], array_map(fn($o) => (int) $o['id'], $offers));
        $this->assertSame('Střechy Vzor s.r.o.', $offers[0]['supplier'], 'název firmy z evidence');
        $this->assertSame('', $offers[0]['supplier_name']);
        $this->assertSame(0.0, (float) $offers[0]['price']);
        $this->assertSame('Pokrývač Vzor', $offers[1]['supplier']);
        $this->assertSame(90000.0, (float) $offers[1]['price']);
        $this->assertSame('Bez lešení.', $offers[1]['note']);
        // Úprava: nabídka od první firmy přišla.
        $this->assertSame($a, $this->offer((int) $r['id'], ['supplier_id' => (string) $sid, 'price' => '84 000', 'deadline' => '2027-05-15', 'warranty_months' => '36'], $a));
        $o = opr_offer_get((int) $r['id'], $a);
        $this->assertSame(84000.0, (float) $o['price']);
        $this->assertSame('2027-05-15', $o['deadline']);
        $this->assertSame(36, (int) $o['warranty_months']);
        $this->assertCount(2, opr_offers((int) $r['id']), 'úprava nezaložila další řádek');
        // Nabídka patří jen své opravě.
        $other = $this->repair();
        $this->assertNull(opr_offer_get((int) $other['id'], $a));
        $this->assertFalse(opr_offer_delete((int) $other['id'], $a));
        $this->assertFalse(opr_offer_choose((int) $other['id'], $a));
        $this->assertTrue(opr_offer_delete((int) $r['id'], $b));
        $this->assertCount(1, opr_offers((int) $r['id']));
        q('DELETE FROM suppliers WHERE id = ?', [$sid]);
        opr_delete((int) $r['id']);
        opr_delete((int) $other['id']);
    }

    public function testCompareMarksLowestPriceAndShortestDeadline(): void
    {
        $r = $this->repair();
        $a = $this->offer((int) $r['id'], ['price' => '120 000', 'deadline' => '2027-03-01']);
        $this->assertSame(['cheapest' => [], 'fastest' => []], opr_offers_compare(opr_offers((int) $r['id'])), 'jediná nabídka se nevyznačuje');
        $b = $this->offer((int) $r['id'], ['price' => '98 500', 'deadline' => '2027-05-01']);
        $c = $this->offer((int) $r['id'], ['price' => '', 'deadline' => '']);   // jen oslovená, bez nabídky
        $best = opr_offers_compare(opr_offers((int) $r['id']));
        $this->assertSame([$b], $best['cheapest'], 'firma bez ceny není nejlevnější');
        $this->assertSame([$a], $best['fastest']);
        $byId = array_column(opr_offers((int) $r['id']), null, 'id');
        $this->assertTrue($byId[$b]['cheapest']);
        $this->assertFalse($byId[$a]['cheapest']);
        $this->assertFalse($byId[$c]['cheapest']);
        $this->assertTrue($byId[$a]['fastest']);
        // Shoda: vyznačí se obě.
        $d = $this->offer((int) $r['id'], ['price' => '98 500', 'deadline' => '2027-06-01']);
        $this->assertSame([$b, $d], opr_offers_compare(opr_offers((int) $r['id']))['cheapest']);
        // Vyznačení je slovem, ne jen barvou – na obrazovce i v tisku.
        $this->loginAs('admin');
        $html = $this->section($r);
        $this->assertSame(2, substr_count($html, '>nejnižší cena</span>'));
        $this->assertSame(1, substr_count($html, '>nejkratší termín</span>'));
        $this->assertStringContainsString('nabídka zatím nepřišla', $html);
        $this->assertStringContainsString('<div class="table-wrap">', $html, 'tabulka má vlastní posuvný obal');
        $this->assertStringContainsString('data-label="Cena bez DPH"', $html);
        $print = $this->view('vyber', ['r' => $r, 'offers' => opr_offers((int) $r['id']), 'choice' => opr_choice((int) $r['id'])]);
        $this->assertStringContainsString('– nejnižší cena', $print);
        $this->assertStringContainsString('– nejkratší termín', $print);
        $this->assertStringContainsString('Dodavatel zatím nebyl vybrán.', $print);
        opr_delete((int) $r['id']);
    }

    public function testChooseCopiesSupplierAndPriceAndKeepsStatus(): void
    {
        $admin = $this->loginAs('admin');
        $r = $this->repair(['supplier_name' => 'Původní odhadce', 'estimate' => '50 000']);
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Tesaři Vzor a.s.', 'střecha', '', '', '')");
        $sid = (int) db()->lastInsertId();
        $a = $this->offer((int) $r['id'], ['supplier_name' => 'Pokrývač Vzor', 'price' => '98 500', 'warranty_months' => '24']);
        $b = $this->offer((int) $r['id'], ['supplier_id' => (string) $sid, 'price' => '101 000,50']);
        $c = $this->offer((int) $r['id'], ['supplier_name' => 'Firma bez ceny']);

        $this->assertTrue(opr_offer_choose((int) $r['id'], $a, '  Nejnižší cena a delší záruka.  ', $admin));
        $now = opr_get((int) $r['id']);
        $this->assertSame(0, (int) $now['supplier_id']);
        $this->assertSame('Pokrývač Vzor', $now['supplier_name']);
        $this->assertSame(98500.0, (float) $now['estimate'], 'cena z nabídky je odhad ceny opravy');
        $this->assertSame(0.0, (float) $now['cost'], 'skutečnou cenu výběr nevyplňuje');
        $this->assertSame('poptavka', $now['status'], 'stav se výběrem nemění');
        $this->assertSame('', $now['ordered_on']);
        $ch = opr_choice((int) $r['id']);
        $this->assertSame($a, (int) $ch['offer_id']);
        $this->assertSame('Pokrývač Vzor', $ch['supplier']);
        $this->assertSame(98500.0, (float) $ch['price']);
        $this->assertSame('Nejnižší cena a delší záruka.', $ch['reason']);
        $this->assertSame((int) $admin['id'], (int) $ch['chosen_by']);
        $this->assertSame($admin['name'], $ch['chosen_by_name']);
        $this->assertSame(date('Y-m-d'), substr($ch['chosen_at'], 0, 10));
        $this->assertTrue(array_column(opr_offers((int) $r['id']), 'chosen', 'id')[$a]);

        // Změna výběru na firmu z evidence: do opravy jde vazba na evidenci, ne opsaný název.
        $this->assertTrue(opr_offer_choose((int) $r['id'], $b, 'Lepší reference.', $admin));
        $now = opr_get((int) $r['id']);
        $this->assertSame($sid, (int) $now['supplier_id']);
        $this->assertSame('', $now['supplier_name']);
        $this->assertSame(101000.5, (float) $now['estimate']);
        $this->assertSame('Tesaři Vzor a.s.', opr_choice((int) $r['id'])['supplier']);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM opr_choice WHERE repair_id = ?', [(int) $r['id']]), 'jeden záznam o výběru na opravu');
        // Firma bez ceny: dodavatel se převezme, odhad zůstane.
        $this->assertTrue(opr_offer_choose((int) $r['id'], $c, '', $admin));
        $this->assertSame(101000.5, (float) opr_get((int) $r['id'])['estimate']);
        $this->assertSame('Firma bez ceny', opr_get((int) $r['id'])['supplier_name']);

        // Záznam k tisku: oprava, firmy, vybraná firma, důvod, datum a kdo vybral.
        opr_offer_choose((int) $r['id'], $a, 'Nejnižší cena a delší záruka.', $admin);
        opr_inquiry_save((int) $r['id'], "Dobrý den,\nprosíme o nabídku.");
        $print = $this->view('vyber', ['r' => opr_get((int) $r['id']), 'offers' => opr_offers((int) $r['id']), 'choice' => opr_choice((int) $r['id'])]);
        foreach (['Záznam o výběru dodavatele', e($r['title']), 'Zatéká u komína.', "Dobrý den,<br />\nprosíme o nabídku.", 'Pokrývač Vzor', 'Tesaři Vzor a.s.', 'Firma bez ceny', 'nabídku nepodala',
            '<strong>Vybraná firma:</strong> Pokrývač Vzor', 'bez DPH', 'záruka 24 měs.', 'Nejnižší cena a delší záruka.', cz_date(date('Y-m-d')), e($admin['name']), 'data-print', 'print-table'] as $needle) {
            $this->assertStringContainsString($needle, $print);
        }
        $this->assertStringNotContainsString('style=', $print, 'CSP: žádné vložené styly');
        $this->assertStringNotContainsString('<form', $print);

        // Smazání vybrané nabídky vyprázdní výběr; dodavatel v opravě zůstane (správce ho případně změní sám).
        opr_offer_delete((int) $r['id'], $a);
        $ch = opr_choice((int) $r['id']);
        $this->assertSame(0, (int) $ch['offer_id']);
        $this->assertSame('', $ch['chosen_at']);
        $this->assertSame("Dobrý den,\nprosíme o nabídku.", $ch['inquiry'], 'text poptávky zůstává');
        $this->assertSame('Pokrývač Vzor', opr_get((int) $r['id'])['supplier_name']);
        q('DELETE FROM suppliers WHERE id = ?', [$sid]);
        opr_delete((int) $r['id']);
    }

    public function testDeletingRepairDeletesOffersChoiceAndFiles(): void
    {
        $r = $this->repair();
        $keep = $this->repair();
        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name, '%PDF-1.4 test');
        $fid = opr_file_add((int) $r['id'], 'nabidka', [$name, 'nabidka-strecha.pdf', 13]);
        [$d] = opr_offer_validate(['supplier_name' => 'Pokrývač Vzor', 'price' => '98 500']);
        $a = opr_offer_save((int) $r['id'], $d + ['file_id' => 0]);
        opr_offer_save((int) $r['id'], ['file_id' => $fid] + $d, $a);
        $this->assertSame('nabidka-strecha.pdf', opr_offers((int) $r['id'])[0]['file']['original_name']);
        // Nový soubor nabídky nahradí starý (starý se smaže i z disku).
        $name2 = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name2, '%PDF-1.4 test 2');
        $fid2 = opr_file_add((int) $r['id'], 'nabidka', [$name2, 'nabidka-v2.pdf', 15]);
        opr_offer_save((int) $r['id'], ['file_id' => $fid2] + $d, $a);
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $name);
        $this->assertCount(1, opr_files((int) $r['id']));
        // Smazání přílohy v seznamu příloh nabídku nesmaže, jen jí odebere soubor.
        $name3 = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name3, '%PDF-1.4 test 3');
        $b = $this->offer((int) $r['id'], ['price' => '110 000']);
        $fid3 = opr_file_add((int) $r['id'], 'nabidka', [$name3, 'druha.pdf', 15]);
        opr_offer_save((int) $r['id'], ['file_id' => $fid3] + opr_offer_get((int) $r['id'], $b), $b);
        opr_file_delete($fid3);
        $this->assertNull(array_column(opr_offers((int) $r['id']), 'file', 'id')[$b]);
        $this->assertSame(0, (int) opr_offer_get((int) $r['id'], $b)['file_id']);

        opr_offer_choose((int) $r['id'], $a, 'Důvod');
        $k = $this->offer((int) $keep['id'], ['price' => '5 000']);
        opr_delete((int) $r['id']);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM opr_offers WHERE repair_id = ?', [(int) $r['id']]));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM opr_choice WHERE repair_id = ?', [(int) $r['id']]));
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $name2);
        $this->assertSame([$k], array_map(fn($o) => (int) $o['id'], opr_offers((int) $keep['id'])), 'nabídky jiné opravy zůstaly');
        opr_delete((int) $keep['id']);
        // Záloha dat domu obsahuje i nové tabulky.
        $this->assertContains(['ready' => 'opr_ready', 'tables' => ['opr_repairs', 'opr_repair_units', 'opr_files', 'opr_offers', 'opr_choice', 'opr_steps', 'opr_links', 'opr_defects', 'opr_offer_docs']], $GLOBALS['EXT_BACKUP']);
    }

    public function testSupplierNameAndTextsAreEscaped(): void
    {
        $this->loginAs('admin');
        $r = $this->repair();
        $evil = '<script>alert(1)</script> "Firma" & syn';
        $a = $this->offer((int) $r['id'], ['supplier_name' => $evil, 'price' => '10 000', 'note' => '<img src=x onerror=alert(2)>']);
        $this->offer((int) $r['id'], ['price' => '12 000']);
        opr_inquiry_save((int) $r['id'], '</textarea><script>alert(3)</script>');
        opr_offer_choose((int) $r['id'], $a, '<b>důvod</b>', ['id' => 1, 'name' => '<i>Správce</i>']);
        $rr = opr_get((int) $r['id']);
        $vars = ['r' => $rr, 'offers' => opr_offers((int) $r['id']), 'choice' => opr_choice((int) $r['id'])];
        $pages = [$this->section($r), $this->view('vyber', $vars),
            $this->view('offer', ['r' => $rr, 'o' => opr_offer_get((int) $r['id'], $a), 'offerId' => $a, 'errors' => [], 'suppliers' => [], 'file' => null])];
        foreach ($pages as $i => $html) {
            $this->assertStringNotContainsString('<script>alert', $html, "stránka $i");
            $this->assertStringNotContainsString('<img src=x', $html, "stránka $i");
            $this->assertStringNotContainsString('<b>důvod</b>', $html, "stránka $i");
            $this->assertStringNotContainsString('<i>Správce</i>', $html, "stránka $i");
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &quot;Firma&quot; &amp; syn', $html, "stránka $i");
            $this->assertStringNotContainsString('style=', $html, 'CSP: žádné vložené styly');
            $this->assertSame(substr_count($html, '<form'), substr_count($html, 'csrf_field') + substr_count($html, 'name="_csrf"'), "každý formulář má CSRF (stránka $i)");
        }
        // Dodavatel převzatý do opravy je uložený jako text; vypisuje se přes e() i v přehledu oprav.
        $this->assertSame($evil, opr_get((int) $r['id'])['supplier_name']);
        opr_delete((int) $r['id']);
    }

    public function testOnlyAdminsChangeAuditCommitteeReads(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_opravy.php');
        // Každá adresa výběru dodavatele začíná kontrolou správce (require_admin pustí kontrolní komisi jen na GET).
        $part = substr($routes, (int) strpos($routes, '// ---------- Výběr dodavatele'));
        $this->assertSame(substr_count($part, 'function ('), substr_count($part, 'require_admin();'));
        $this->assertSame(5, substr_count($part, 'require_admin();'));
        foreach (['/nabidka/nova', '/nabidka/(\d+)', '/nabidka/(\d+)/smazat', '/poptavka', '/vyber'] as $path) {
            $this->assertStringContainsString("\$route('POST', '/admin/opravy/(\\d+)" . $path . "'", $routes);
        }
        $this->assertSame('opravy', plan_feature_for('/admin/opravy/5/nabidka/nova'), 'stejná edice jako opravy');
        $this->assertSame('opravy', plan_feature_for('/admin/opravy/5/vyber'));
        $this->assertSame('standard', PLAN_FEATURES['opravy'][0]);
        // Změny jen ve stavu Poptávka – i na serveru.
        $this->assertSame(3, substr_count($part, 'if (!opr_offers_editable($r)) {'));

        $r = $this->repair();
        $this->offer((int) $r['id'], ['supplier_name' => 'Pokrývač Vzor', 'price' => '98 500']);
        $this->offer((int) $r['id'], ['supplier_name' => 'Klempíř Vzor', 'price' => '99 000']);
        $this->loginAs('admin');
        $html = $this->section($r);
        foreach (['Uložit text poptávky', '+ Přidat oslovenou firmu', '>upravit</a>', '>smazat</button>', 'Vybrat dodavatele', 'Záznam o výběru dodavatele (k tisku)', 'name="reason"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // Kontrolní komise: vidí porovnání a tisk, ale žádný formulář.
        q("INSERT INTO users (name, email, role, kind, password_hash) VALUES ('Kontrolorka', ?, 'kontrola', 'owner', ?)", ['kk-' . bin2hex(random_bytes(3)) . '@example.cz', password_hash('x', PASSWORD_DEFAULT)]);
        $kk = (int) db()->lastInsertId();
        try {
            $this->loginAs('kontrola');
            $this->assertTrue(is_audit());
            $html = $this->section($r);
            $this->assertStringNotContainsString('<form', $html);
            $this->assertStringNotContainsString('Přidat oslovenou firmu', $html);
            $this->assertStringNotContainsString('ai-box', $html);
            $this->assertStringContainsString('Pokrývač Vzor', $html);
            $this->assertStringContainsString('>nejnižší cena</span>', $html);
            $this->assertStringContainsString('Záznam o výběru dodavatele (k tisku)', $html);
        } finally {
            q('DELETE FROM users WHERE id = ?', [$kk]);
        }
        // Po objednání je výběr i pro správce jen ke čtení.
        $this->loginAs('admin');
        q("UPDATE opr_repairs SET status = 'objednano' WHERE id = ?", [(int) $r['id']]);
        $this->assertFalse(opr_offers_editable(opr_get((int) $r['id'])));
        $html = $this->section($r);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('jen ke čtení a k tisku', $html);
        opr_delete((int) $r['id']);
    }

    public function testInquiryTextAndAiHelper(): void
    {
        $r = $this->repair();
        opr_inquiry_save((int) $r['id'], '  Prosíme o nabídku na opravu střechy.  ');
        $this->assertSame('Prosíme o nabídku na opravu střechy.', opr_choice((int) $r['id'])['inquiry']);
        opr_inquiry_save((int) $r['id'], str_repeat('ž', 6000));
        $this->assertSame(5000, mb_strlen(opr_choice((int) $r['id'])['inquiry']));
        $ctx = opr_inquiry_context($r);
        $this->assertStringContainsString($r['title'], $ctx);
        $this->assertStringContainsString('Zatéká u komína.', $ctx);
        // Úkol pomocníka: z popisu opravy v kontextu, i s prázdným polem; ceny bez DPH; nic nevymýšlet.
        $this->assertSame('Navrhnout text poptávky', AI_TASKS['inquiry'][0]);
        $this->assertStringContainsString('cenu bez DPH', AI_TASKS['inquiry'][1]);
        $this->assertStringContainsString('nic nevymýšlej', AI_TASKS['inquiry'][1]);
        $this->assertStringContainsString('[doplnit: …]', AI_TASKS['inquiry'][1]);
        $this->assertStringContainsString("'fb', 'inquiry'], true)", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ai_lib.php'), 'prázdné pole nevadí – oprava je v kontextu');
        $this->assertStringContainsString('bez DPH', ai_demo_text('inquiry', ''));
        // Obrazovka nabízí pomocníka přes společnou šablonu (ta řeší i dům bez kreditu a vypnutou AI).
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/opravy/_nabidky.php');
        $this->assertStringContainsString("\$aiTarget = 'textarea[name=inquiry]'; \$aiTasks = ['inquiry', 'polish']; \$aiContext = opr_inquiry_context(\$r); \$aiFields = []; \$aiOutput = null; require __DIR__ . '/../../admin/_ai.php';", $view);
        // V testech není klíč – AI je vypnutá a obrazovka ji nenabízí; pole pro text zůstává.
        $this->loginAs('admin');
        $this->assertFalse(ai_available());
        $html = $this->section($r);
        $this->assertStringNotContainsString('ai-box', $html);
        $this->assertStringContainsString('name="inquiry"', $html);
        opr_delete((int) $r['id']);
    }

    public function testChangelogEntry(): void
    {
        $all = changelog(true);
        $mine = array_values(array_filter($all, fn($c) => str_contains((string) $c['title'], 'Výběr dodavatele')));
        $this->assertCount(1, $mine);
        $this->assertSame('new', $mine[0]['items'][0][0]);
    }
}
