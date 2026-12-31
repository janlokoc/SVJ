<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Velká oprava od A do Z: postup (app/ext/oprpostup_lib.php) a nabídky přečtené pomocí AI (app/ext/oprnabidky_lib.php). AI se nevolá, $GLOBALS['AIF_FAKE'] vrací připravenou odpověď. */
final class VelkaOpravaTest extends TestCase
{
    private array $made = [];
    private array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['MAJORITY' => 'routes_presence', 'HELP' => 'routes_help'] as $const => $file) {
            if (!defined($const)) {
                $route = function (): void {};   // trasy se jen načtou kvůli funkcím
                require_once dirname(__DIR__, 2) . '/app/' . $file . '.php';
            }
        }
        if (!function_exists('survey_load')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_more.php';
        }
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        foreach ($this->made as $id) {
            opr_delete($id);
        }
        parent::tearDown();
    }

    private function repair(array $over = []): array
    {
        $id = opr_save($over + ['title' => 'Oprava střechy ' . bin2hex(random_bytes(3))] + opr_blank());
        $this->made[] = $id;
        return opr_get($id);
    }
    private function offer(int $rid, string $firm, float $price = 0.0): int
    {
        return opr_offer_save($rid, ['supplier_name' => $firm, 'price' => $price] + opr_offer_blank());
    }
    private function fake(array ...$replies): void
    {
        $GLOBALS['AIF_FAKE'] = function (string $system, string $prompt) use (&$replies): array {
            $this->prompts[] = $prompt;
            $x = count($replies) > 1 ? array_shift($replies) : $replies[0];
            return isset($x['error']) ? $x : ['text' => json_encode($x, JSON_UNESCAPED_UNICODE)];
        };
    }
    private function view(string $name, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/opravy/' . $name . '.php';
        return (string) ob_get_clean();
    }
    private function steps(array $r): array
    {
        $r = opr_get((int) $r['id']);
        return array_column(opr_postup_data($r, opr_offers((int) $r['id']), opr_choice((int) $r['id']))['steps'], null, 'key');
    }

    // ---------- Kdo rozhoduje ----------

    /** § 13 odst. 2 nařízení vlády č. 366/2013 Sb.: výbor do 1 000 Kč v průměru na jednotku včetně, jinak shromáždění. */
    public function testCommitteeLimit(): void
    {
        $this->assertSame('vybor', opr_decision('', 24000, 24)['who'], 'přesně na hranici ještě rozhoduje výbor');
        $this->assertSame('shromazdeni', opr_decision('', 24000.01, 24)['who']);
        $this->assertStringContainsString('těsně pod hranicí', opr_decision('', 22000, 24)['why']);
        $this->assertStringNotContainsString('těsně pod hranicí', opr_decision('', 5000, 24)['why']);
        $this->assertSame('', opr_decision('', 0, 24)['who'], 'bez ceny web nehádá');
        $this->assertSame('', opr_decision('', 5000, 0)['who'], 'bez jednotek limit nejde spočítat');
    }
    public function testExceptionsFromLimit(): void
    {
        $this->assertSame('vybor', opr_decision('havarie', 900000, 24)['who'], 'po havárii limit neplatí');
        $this->assertSame('shromazdeni', opr_decision('', 5000, 24, true)['who'], 'úvěr schvaluje shromáždění vždy');
        $this->assertSame('shromazdeni', opr_decision('shromazdeni', 5000, 24)['who'], 'stanovy mohou limit snížit');
        $this->assertSame('vybor', opr_decision('vybor', 900000, 24)['who']);
    }

    // ---------- Postup ----------

    public function testStepsFollowTheRepair(): void
    {
        $r = $this->repair();
        $s = $this->steps($r);
        $this->assertSame('ted', $s['cena']['state']);
        $this->assertArrayNotHasKey('shromazdeni', $s);
        q('UPDATE opr_repairs SET estimate = 900000 WHERE id = ?', [$r['id']]);
        $s = $this->steps($r);
        $this->assertSame(['hotovo', 'hotovo', 'ted'], [$s['cena']['state'], $s['rozhodnuti']['state'], $s['nabidky']['state']]);
        $this->assertArrayHasKey('shromazdeni', $s);
        foreach (['A', 'B', 'C'] as $i => $f) {
            $oid = $this->offer((int) $r['id'], 'Firma ' . $f, 800000 + $i);
        }
        $this->assertSame('ted', $this->steps($r)['vyber']['state']);
        opr_offer_choose((int) $r['id'], $oid, 'Důvod');
        $this->assertSame('ted', $this->steps($r)['shromazdeni']['state']);
        q("UPDATE opr_repairs SET status = 'objednano', ordered_on = '2026-12-01' WHERE id = ?", [$r['id']]);
        $s = $this->steps($r);
        $this->assertSame('pozor', $s['shromazdeni']['state'], 'objednáno bez schválení');
        $this->assertStringContainsString('schválení ale není zapsané', $s['shromazdeni']['text']);
        opr_steps_set((int) $r['id'], ['approved_on' => '2026-11-20']);
        $s = $this->steps($r);
        $this->assertSame(['hotovo', 'ted'], [$s['shromazdeni']['state'], $s['prevzeti']['state']]);
    }
    /** Opravy dokončené dřív, než postup vznikl, web zpětně nevyčítá. */
    public function testOldFinishedRepairHasNothingToDo(): void
    {
        $r = $this->repair(['status' => 'hotovo', 'done_on' => '2025-05-01', 'cost' => 900000.0, 'supplier_name' => 'Firma']);
        $states = array_column(array_filter($this->steps($r), fn($x) => $x['key'] !== 'zaruka'), 'state');
        $this->assertSame(['hotovo'], array_values(array_unique($states)));
        $r = $this->repair(['status' => 'hotovo', 'done_on' => '2025-05-01']);
        $this->assertSame('hotovo', $this->steps($r)['cena']['state']);
    }

    public function testRepairStartsFromPlan(): void
    {
        modf_ready();
        modf_funding_ready();
        q("INSERT INTO modf_repairs (title, year, cost, priority, status, note) VALUES ('Výměna oken', 2028, 640000, 2, 'planned', 'Schodiště')");
        $pid = (int) db()->lastInsertId();
        $p = array_column(modf_repairs(), null, 'id')[$pid];
        $this->assertStringContainsString('/admin/opravy/nova?plan=' . $pid, opr_plan_link($p));
        $f = opr_from_plan($pid);
        $this->assertSame(['Výměna oken', 'Schodiště', 640000.0, $pid], [$f['title'], $f['description'], $f['estimate'], $f['plan_repair_id']]);
        $r = $this->repair(['plan_repair_id' => $pid]);
        $this->assertStringContainsString('/admin/opravy/' . $r['id'] . '"', opr_plan_link($p));
        $this->assertSame('', opr_plan_link(['status' => 'done'] + $p));
        $this->assertSame([], opr_from_plan(99999999));
        q('DELETE FROM modf_repairs WHERE id = ?', [$pid]);
    }

    // ---------- Shromáždění ----------

    private function assembly(string $date): int
    {
        assembly_ready();
        q('INSERT INTO events (title, event_date, event_time, place, program, kind) VALUES (?,?,?,?,?,?)', ['Zkušební shromáždění ' . bin2hex(random_bytes(3)), $date, '18:00', 'Sklep', '', ASSEMBLY_KIND]);
        $id = (int) db()->lastInsertId();
        assembly_points_save($id, ['title' => ['Zahájení', 'Různé a diskuze', 'Závěr']]);
        return $id;
    }
    public function testRepairGoesToAssemblyAndResultComesBack(): void
    {
        $r = $this->repair(['estimate' => 900000.0]);
        $ev = $this->assembly(date('Y-m-d', strtotime('+40 days')));
        $this->assertStringContainsString('doplňte cenu', (string) opr_to_assembly($r, $ev, opr_motion($r, opr_choice((int) $r['id']))));
        $oid = $this->offer((int) $r['id'], 'Střechy Vzor', 850000);
        opr_offer_choose((int) $r['id'], $oid);
        $motion = opr_motion($r, opr_choice((int) $r['id']));
        $this->assertStringContainsString('firmou Střechy Vzor za cenu nejvýše', $motion);
        $this->assertNull(opr_to_assembly($r, $ev, $motion));
        $this->assertStringContainsString('už v programu', (string) opr_to_assembly($r, $ev, $motion));
        $pts = assembly_points($ev);
        $this->assertSame(['Zahájení', 'Oprava domu: ' . $r['title'], 'Různé a diskuze', 'Závěr'], array_column($pts, 'title'), 'bod je před závěrečnými');
        $this->assertSame(1, $pts[1]['vote']);
        $this->assertSame('ceka', opr_approval(opr_steps((int) $r['id']))['state']);
        q("INSERT INTO meeting_motions (event_id, title, sort, status, result) VALUES (?,?,1,'closed',?)", [$ev, opr_steps((int) $r['id'])['motion'], json_encode(['passed' => true])]);
        $this->assertSame('ano', opr_approval(opr_steps((int) $r['id']))['state'], 'výsledek hlasování web převezme');
        q('UPDATE meeting_motions SET result = ? WHERE event_id = ?', [json_encode(['passed' => false]), $ev]);
        $this->assertSame('ne', opr_approval(opr_steps((int) $r['id']))['state']);
        q('DELETE FROM meeting_motions WHERE event_id = ?', [$ev]);
        q('DELETE FROM events WHERE id = ?', [$ev]);
        $this->assertSame('', opr_approval(opr_steps((int) $r['id']))['state'], 'smazané shromáždění');
    }
    public function testInvitedAssemblyIsNotChanged(): void
    {
        $r = $this->repair(['estimate' => 900000.0]);
        $ev = $this->assembly(date('Y-m-d', strtotime('+40 days')));
        assembly_meta_save($ev, date('Y-m-d'), 'nástěnka');
        $this->assertStringContainsString('už je rozeslaná', (string) opr_to_assembly($r, $ev, 'Shromáždění schvaluje opravu.'));
        $this->assertCount(3, assembly_points($ev));
        q('DELETE FROM events WHERE id = ?', [$ev]);
    }
    public function testMotionFitsLimit(): void
    {
        $m = opr_motion(['title' => str_repeat('Velmi dlouhý název opravy ', 7)], ['chosen_at' => '2026-12-01', 'supplier' => str_repeat('Firma s dlouhým názvem ', 4), 'price' => 1234567.0]);
        $this->assertLessThanOrEqual(300, mb_strlen($m));
        $this->assertStringEndsWith('bez DPH.', $m);
    }

    // ---------- Převzetí a záruka ----------

    public function testHandoverDefectsAndWarranty(): void
    {
        $this->assertSame('2027-02-28', opr_add_months('2027-01-31', 1));
        $this->assertSame('2029-02-28', opr_add_months('2024-02-29', 60));
        $r = $this->repair(['status' => 'objednano', 'supplier_name' => 'Firma']);
        $id = (int) $r['id'];
        $this->assertNotEmpty(opr_handover_save($r, ['handover_on' => '2027-01-01', 'warranty_months' => 'pět', 'cost' => 'hodně', 'defect' => ['Rýha'], 'due' => ['brzy']], '2026-12-28'));
        $this->assertSame('objednano', opr_get($id)['status']);
        $this->assertSame([], opr_defects($id), 'při chybě se neuloží nic');
        $this->assertSame([], opr_handover_save($r, ['handover_on' => '2026-12-20', 'warranty_months' => '60', 'cost' => '850 000', 'defect' => ['Chybí okapový svod', ''], 'due' => ['2027-01-10', '']], '2026-12-28'));
        $r = opr_get($id);
        $this->assertSame(['hotovo', '2026-12-20', 850000.0], [$r['status'], $r['done_on'], (float) $r['cost']]);
        $this->assertSame('2031-12-20', opr_steps($id)['warranty_until']);
        $this->assertSame(60, opr_months_between('2026-12-20', '2031-12-20'));
        $this->assertNotSame('hotovo', $this->steps($r)['prevzeti']['state'], 'otevřená vada drží krok otevřený');

        $keys = fn(string $today) => array_column(array_filter(ap_src_repairs($today), fn($x) => str_contains($x['href'], '/' . $id . '/')), 'due');
        $this->assertSame([], $keys('2026-12-22'));
        $this->assertSame(['2027-01-10'], $keys('2027-01-02'));
        q("UPDATE opr_defects SET done_on = '2027-01-09' WHERE repair_id = ?", [$id]);
        $this->assertSame([], $keys('2027-01-11'));
        $this->assertSame('hotovo', $this->steps($r)['prevzeti']['state']);
        $this->assertSame(['2031-12-20'], $keys('2031-11-01'), 'konec záruky 60 dní předem');
        $this->assertSame([], $keys('2031-12-21'));
        $this->assertContains('ap_src_repairs', CEKA_SOURCES);
    }

    // ---------- Čtení nabídek ----------

    private const REPLY = ['supplier' => 'Střechy Vzor, s.r.o.', 'price_net' => 100000, 'price_gross' => 112000, 'vat_rate' => 12, 'firm' => 'odhad', 'items' => [['name' => 'Krytina', 'amount' => 70000], ['name' => 'Práce', 'amount' => 30000]],
        'includes' => ['oplechování'], 'excludes' => ['lešení'], 'deadline' => '2027-06-30', 'term' => '6 týdnů', 'warranty_months' => 60, 'valid_until' => '2099-01-31', 'advance_percent' => 30, 'payment' => '', 'note' => ''];

    public function testPriceIsCheckedByWeb(): void
    {
        $p = fn(array $x) => opr_read_price(opr_read_clean($x + self::REPLY));
        $this->assertSame([100000.0, []], $p([]));
        [$price, $w] = $p(['price_net' => null]);
        $this->assertSame(100000.0, $price, 'cenu bez DPH dopočítá web');
        $this->assertStringContainsString('přepočetl', $w[0]);
        [$price, $w] = $p(['price_net' => null, 'vat_rate' => null]);
        $this->assertSame(0.0, $price, 'bez sazby se nehádá');
        $this->assertStringContainsString('doplňte', $w[0]);
        $this->assertStringContainsString('neodpovídají', $p(['price_gross' => 150000])[1][0]);
        $this->assertStringContainsString('Součet položek', $p(['items' => [['name' => 'a', 'amount' => 1000], ['name' => 'b', 'amount' => 2000]]])[1][0]);
        $this->assertSame([], $p(['items' => [['name' => 'a', 'amount' => 100000], ['name' => 'b', 'amount' => 12000]]])[1], 'položky s DPH sedí s cenou s DPH');
        $this->assertSame([0.0, ['Celkovou cenu jsme v nabídce nenašli.']], opr_read_price(opr_read_clean([])));
    }
    public function testCleanDropsNonsense(): void
    {
        $d = opr_read_clean(['supplier' => ['x'], 'price_net' => '1 250 000,50 Kč', 'vat_rate' => 900, 'firm' => 'nejlepší', 'includes' => 'text', 'excludes' => [['x'], ' lešení ', 'lešení'], 'deadline' => 'na jaře', 'valid_until' => '2027-02-30', 'warranty_months' => -5]);
        $this->assertSame(['', 1250000.5, null, '', [], ['lešení'], '', '', 0], [$d['supplier'], $d['price_net'], $d['vat_rate'], $d['firm'], $d['includes'], $d['excludes'], $d['deadline'], $d['valid_until'], $d['warranty_months']]);
    }
    public function testOffersGoFromFileToComparison(): void
    {
        $r = $this->repair();
        $id = (int) $r['id'];
        $asked = $this->offer($id, 'Střechy Vzor s. r. o.');
        q("UPDATE opr_offers SET asked_on = '2026-12-01' WHERE id = ?", [$asked]);
        $this->assertNull(opr_read_add($id, 'a.csv', "Krytina;70000"));
        $this->assertStringContainsString('už tu je', (string) opr_read_add($id, 'b.csv', "Krytina;70000"));
        $this->assertStringContainsString('nepřečte', (string) opr_read_add($id, 'x.exe', 'MZ'));
        $this->assertNull(opr_read_add($id, 'c.csv', "Krytina;90000"));
        $this->fake(self::REPLY, ['supplier' => 'Jiná firma', 'price_net' => 120000, 'excludes' => []] + self::REPLY);
        $this->assertSame([1, 1, []], opr_read_waiting($r), 'jeden požadavek = jedna nabídka');
        $this->assertSame([1, 0, []], opr_read_waiting($r));
        $this->assertStringContainsString('Krytina;70000', $this->prompts[0]);
        $this->assertSame(0.0, (float) opr_offer_get($id, $asked)['price'], 'bez potvrzení se nic neuloží');

        $drafts = opr_read_drafts($r);
        [$d1, $d2] = array_keys($drafts);
        $this->assertSame([$asked, 0], [$drafts[$d1]['offer_id'], $drafts[$d2]['offer_id']], 'oslovená firma se pozná i s jinak napsanou právní formou');
        $form = fn(array $x) => ['take' => '1', 'offer_id' => (string) $x['offer_id'], 'supplier_name' => $x['supplier_name'], 'price' => (string) $x['price'], 'deadline' => $x['deadline'], 'warranty_months' => (string) $x['warranty_months'], 'note' => $x['note']];
        $this->assertSame([0, []], opr_read_apply($r, [$d1 => ['take' => ''] + $form($drafts[$d1])]));
        [$n, $err] = opr_read_apply($r, [$d1 => $form($drafts[$d1]), $d2 => ['price' => 'levně'] + $form($drafts[$d2])]);
        $this->assertSame(1, $n);
        $this->assertStringContainsString('c.csv', $err[0]);
        $this->assertSame([1, []], opr_read_apply($r, [$d2 => $form($drafts[$d2])]));
        $offers = opr_offers($id);
        $this->assertCount(2, $offers);
        $this->assertSame([100000.0, '2026-12-01', 'a.csv', 60], [(float) $offers[0]['price'], $offers[0]['asked_on'], $offers[0]['file']['original_name'], (int) $offers[0]['warranty_months']]);
        $this->assertStringContainsString('V ceně není: lešení.', $offers[0]['note']);
        $this->assertStringContainsString('lešení', implode(' ', opr_offer_flags($offers, opr_read_by_offer($id))[$asked]));

        $other = (int) $offers[1]['id'];
        $this->fake(['rows' => [['item' => 'Lešení', 'values' => [(string) $asked => 'ne', (string) $other => 'možná', '999999' => 'ano']], ['item' => '', 'values' => []]], 'questions' => [['id' => $asked, 'text' => 'Kolik stojí lešení?'], ['id' => 999999, 'text' => 'Cizí']]]);
        $this->assertNull(opr_compare_run($r));
        $c = opr_compare($r, opr_choice($id), opr_offers($id), opr_read_by_offer($id));
        $this->assertSame([['item' => 'Lešení', 'values' => [$asked => 'ne', $other => 'neuvedeno']]], $c['rows'], 'neznámá firma a hodnota se zahodí');
        $this->assertSame([$asked => ['Kolik stojí lešení?']], $c['questions']);
        $this->assertFalse($c['stale']);
        q('UPDATE opr_offers SET warranty_months = 12 WHERE id = ?', [$other]);
        $this->assertTrue(opr_compare($r, opr_choice($id), opr_offers($id), opr_read_by_offer($id))['stale']);

        opr_offer_delete($id, $other);
        $this->assertCount(1, opr_reads($id), 'se smazanou firmou zmizí i její čtení');
        $file = UPLOAD_DIR . '/' . opr_reads($id)[0]['filename'];
        $this->assertFileExists($file);
        opr_delete($id);
        $this->assertFileDoesNotExist($file);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM opr_offer_docs WHERE repair_id = ?', [$id]));
    }
    /** Nově nahraný soubor firmy nahradí starý; co AI přečetla z původního, se k firmě už neukazuje. */
    public function testManualFileReplacesReading(): void
    {
        $r = $this->repair();
        $id = (int) $r['id'];
        opr_read_add($id, 'a.csv', 'x;1');
        $this->fake(self::REPLY);
        opr_read_waiting($r);
        $draft = opr_read_drafts($r);
        $k = array_key_first($draft);
        opr_read_apply($r, [$k => ['take' => '1', 'supplier_name' => 'Firma', 'price' => '5']]);
        $o = opr_offers($id)[0];
        $new = opr_file_add($id, 'nabidka', [bin2hex(random_bytes(16)) . '.pdf', 'nova.pdf', 5]);
        opr_offer_save($id, ['file_id' => $new] + $o, (int) $o['id']);
        $this->assertSame([], opr_read_by_offer($id));
    }
    public function testServiceErrorKeepsOfferWaiting(): void
    {
        $r = $this->repair();
        opr_read_add((int) $r['id'], 'a.csv', 'x;1');
        opr_read_add((int) $r['id'], 'b.csv', 'x;2');
        $this->fake(['error' => 'Došel kredit.']);
        [$n, $left, $err] = opr_read_waiting($r);
        $this->assertSame([0, 2, ['a.csv: Došel kredit.']], [$n, $left, $err], 'po chybě služby se další nabídky nezkouší');
        $this->fake(['supplier' => '', 'note' => 'Je to faktura.']);
        opr_read_waiting($r);
        [, $left, $err] = opr_read_waiting($r);
        $this->assertSame(0, $left);
        $this->assertStringContainsString('není nabídka', $err[0]);
    }

    // ---------- Obrazovky ----------

    public function testScreensEscapeTextFromOffers(): void
    {
        $this->loginAs('admin');
        $r = $this->repair(['estimate' => 900000.0]);
        $id = (int) $r['id'];
        opr_read_add($id, 'a.csv', 'x;1');
        $this->fake(['supplier' => '<script>alert(1)</script>', 'note' => '<b>x</b>', 'includes' => ['<i>y</i>']] + self::REPLY);
        opr_read_waiting($r);
        $html = $this->view('nabidky_ai', ['r' => $r, 'docs' => opr_reads($id), 'drafts' => opr_read_drafts($r), 'offers' => []]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>x', $html);
        $this->assertStringNotContainsString('<i>y', $html);
        $html = $this->view('_postup', ['r' => $r, 'id' => $id, 'choice' => opr_choice($id), 'p' => opr_postup_data($r, [], opr_choice($id))]);
        $this->assertStringContainsString('aria-current="step"', $html);
        $this->assertStringContainsString('Kdo rozhoduje', $html);
        $html = $this->view('protokol', ['r' => $r, 's' => opr_steps($id), 'defects' => [['text' => '<u>v</u>', 'due_on' => '', 'done_on' => '']], 'choice' => opr_choice($id)]);
        $this->assertStringNotContainsString('<u>', $html);
    }
    public function testNewsDraftHasNoPrices(): void
    {
        $r = $this->repair(['estimate' => 900000.0, 'status' => 'objednano', 'supplier_name' => 'Střechy Vzor']);
        $n = opr_news((int) $r['id']);
        $this->assertSame('residents', $n['visibility']);
        $this->assertStringContainsString('Střechy Vzor', $n['body']);
        $this->assertStringNotContainsString('Kč', $n['body']);
        $this->assertSame([], opr_news(99999999));
    }

    // ---------- Hlasování mimo zasedání, anketa a stránka pro obyvatele (app/ext/oprdum_lib.php) ----------

    /** Hlasování k opravě se zadaným podílem jednotek pro návrh. */
    private function poll(string $opens, string $closes, float $yes, int $threshold = 50): int
    {
        q('INSERT INTO polls (title, body, opens_at, closes_at, threshold, online, published) VALUES (?,?,?,?,?,1,1)', ['Zkouška', '', $opens, $closes, $threshold]);
        $id = (int) db()->lastInsertId();
        q('INSERT INTO poll_items (poll_id, question, sort) VALUES (?,?,0)', [$id, 'Shromáždění schvaluje opravu.']);
        $item = (int) db()->lastInsertId();
        $units = all_units();
        foreach (array_slice($units, 0, (int) round(count($units) * $yes)) as $u) {
            q('INSERT INTO poll_votes (item_id, unit_id, choice) VALUES (?,?,?)', [$item, $u['id'], 'yes']);
        }
        return $id;
    }
    public function testVoteOutsideMeetingDecidesTheRepair(): void
    {
        $r = $this->repair(['estimate' => 900000.0]);
        $rid = (int) $r['id'];
        $day = fn(string $s) => date('Y-m-d', strtotime($s));
        opr_steps_set($rid, ['event_id' => $this->assembly($day('+40 days')), 'motion' => 'x']);

        $open = $this->poll($day('-1 day'), $day('+14 days'), 1.0);
        opr_poll_link($rid, $open);
        $app = opr_approval(opr_steps($rid));
        $this->assertSame(['ceka', null], [$app['state'], $app['event']], 'běžící hlasování ještě nerozhodlo a nahradilo shromáždění');
        $this->assertStringContainsString('Hlasuje se mimo zasedání do', $this->steps($r)['shromazdeni']['text']);

        // Rozepsané (nespuštěné) hlasování: sousedům se nehlásí jako běžící a po termínu nemá výsledek.
        $public = fn() => opr_public_steps($r, opr_postup_data($r, [], opr_choice($rid)))[1]['text'];
        $this->assertStringContainsString('Hlasuje se mimo zasedání do', $public());
        q('UPDATE polls SET published = 0 WHERE id = ?', [$open]);
        $this->assertSame('O opravě rozhodnou vlastníci.', $public());
        q('UPDATE polls SET opens_at = ?, closes_at = ? WHERE id = ?', [$day('-20 days'), $day('-1 day'), $open]);
        $this->assertSame('ceka', opr_approval(opr_steps($rid))['state']);

        $won = $this->poll($day('-20 days'), $day('-1 day'), 1.0);
        opr_poll_link($rid, $won);
        $this->assertSame('hotovo', $this->steps($r)['shromazdeni']['state']);
        $this->assertSame($day('-1 day'), opr_approval(opr_steps($rid))['date']);

        $lost = $this->poll($day('-20 days'), $day('-1 day'), 0.0, 1);
        opr_poll_link($rid, $lost);
        $this->assertSame('pozor', $this->steps($r)['shromazdeni']['state']);
        $this->assertStringContainsString('neprošel', $this->steps($r)['shromazdeni']['text']);

        // Po neúspěchu jde oprava na shromáždění: platí poslední zvolená cesta.
        $ev = $this->assembly($day('+50 days'));
        $this->assertNull(opr_to_assembly($r, $ev, 'Shromáždění schvaluje opravu za 900 000 Kč.'));
        $this->assertSame(0, opr_links($rid)['poll_id']);
        $this->assertSame($ev, (int) opr_approval(opr_steps($rid))['event']['id']);

        // Smazané hlasování opravu nerozbije.
        opr_poll_link($rid, $won);
        q('DELETE FROM polls WHERE id IN (?,?,?)', [$open, $won, $lost]);
        $this->assertSame('', opr_approval(opr_steps($rid))['state']);
    }
    /** § 1214 OZ: i s nižší hranicí nastavenou u hlasování je potřeba většina všech hlasů. */
    public function testLowThresholdDoesNotApprove(): void
    {
        $id = $this->poll(date('Y-m-d', strtotime('-20 days')), date('Y-m-d', strtotime('-1 day')), 0.25, 10);
        $this->assertTrue(poll_results($id)['items'][0]['passed'], 'nastavenou hranici 10 % návrh překročil');
        $this->assertSame('ne', opr_poll_result($id)['state']);
        q('DELETE FROM polls WHERE id = ?', [$id]);
        $this->assertNull(opr_poll_result($id));
    }
    public function testVotePrefillAsksForMissingParts(): void
    {
        $r = $this->repair(['estimate' => 900000.0, 'description' => 'Zatéká.']);
        $f = opr_poll_prefill($r);
        $this->assertStringContainsString($r['title'], $f['items']);
        $this->assertStringContainsString('Zatéká.', $f['body']);
        $this->assertNotSame('', opr_poll_unfilled($f['title'], $f['body'], $f['items']));
        $this->assertSame('', opr_poll_unfilled('Oprava', 'Podklady jsou v Dokumentech.', 'Schvaluje opravu.'));
        opr_offer_choose((int) $r['id'], $this->offer((int) $r['id'], 'Střechy Vzor', 800000), 'Nejdelší záruka');
        $f = opr_poll_prefill($r);
        $this->assertStringContainsString('Střechy Vzor', $f['items']);
        $this->assertStringContainsString('Nejdelší záruka', $f['body']);
    }
    public function testSurveyShowsTheLead(): void
    {
        $r = $this->repair();
        $f = opr_survey_prefill($r);
        $this->assertGreaterThanOrEqual(2, count(explode("\n", $f['options'])));
        $this->assertLessThanOrEqual(250, mb_strlen(opr_survey_prefill(['title' => str_repeat('ž', 191)])['title']));
        q("INSERT INTO surveys (title, body, closes_at, anonymous, published, created_at) VALUES ('Kdy?', '', '', 1, 1, '2026-12-28 09:00:00')");
        $sid = (int) db()->lastInsertId();
        $opt = [];
        foreach (['Jaro', 'Léto'] as $i => $label) {
            q('INSERT INTO survey_options (survey_id, label, sort) VALUES (?,?,?)', [$sid, $label, $i]);
            $opt[] = (int) db()->lastInsertId();
        }
        $this->assertSame('', opr_survey($sid)['lead'], 'bez odpovědí');
        $users = array_column(all('SELECT id FROM users ORDER BY id LIMIT 3'), 'id');
        q('INSERT INTO survey_answers (survey_id, user_id, option_id, answered_at) VALUES (?,?,?,?)', [$sid, $users[0], $opt[1], '2026-12-28 10:00:00']);
        $this->assertSame('Léto', opr_survey($sid)['lead']);
        q('INSERT INTO survey_answers (survey_id, user_id, option_id, answered_at) VALUES (?,?,?,?)', [$sid, $users[1], $opt[0], '2026-12-28 10:00:00']);
        $this->assertSame('', opr_survey($sid)['lead'], 'při shodě nic nevede');
        q('DELETE FROM surveys WHERE id = ?', [$sid]);
        $this->assertNull(opr_survey($sid));
    }
    /** Obyvatelé vidí jen zapnuté opravy, a nikdy ceny, nabídky, popis ani text vad. */
    public function testResidentsSeeStepsWithoutPrices(): void
    {
        $this->loginAs('admin');
        // Pevný název: náhodná přípona z repair() občas obsahovala „876“ a test hledající ceny pak spadl.
        $r = $this->repair(['title' => 'Oprava střechy bez cen', 'estimate' => 987654.0, 'description' => 'Tajný popis']);
        $rid = (int) $r['id'];
        $this->offer($rid, 'Neúspěšná firma', 876543);
        $ids = fn() => array_map(fn($x) => (int) $x['r']['id'], opr_public_list());
        $this->assertNotContains($rid, $ids(), 'výchozí stav je skryto');
        opr_links_set($rid, ['shown' => 1]);
        $this->assertContains($rid, $ids());
        $html = $this->view('dum', ['list' => opr_public_list()]);
        $this->assertStringContainsString(e($r['title']), $html);
        q("UPDATE opr_repairs SET status = 'hotovo', supplier_name = 'Střechy Vzor', ordered_on = '2026-10-01', done_on = '2026-12-01', cost = 765432 WHERE id = ?", [$rid]);
        q("INSERT INTO opr_defects (repair_id, text, due_on, done_on) VALUES (?, 'Tajná vada', '2027-01-10', '')", [$rid]);
        $html .= $this->view('dum', ['list' => opr_public_list()]) . opr_asist()[2];
        $this->assertStringContainsString('Střechy Vzor', $html);
        foreach (['987', '876', '765', 'Kč', 'Tajný popis', 'Tajná vada', 'Neúspěšná firma'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringContainsString('/opravy', opr_news($rid)['body'], 'aktualita odkáže na postup');
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $page = translate_html($this->view('dum', ['list' => opr_public_list()]), $lang);
            foreach (['Firma je vybraná', 'provede firma', 'Firma ještě', 'Příprava</', 'Co se v domě'] as $cs) {
                $lang === 'sk' && $cs === 'Firma je vybraná' || $this->assertStringNotContainsString($cs, $page, $lang);
            }
        }
        opr_links_set($rid, ['shown' => 0]);
        $this->assertNotContains($rid, $ids());
    }
    public function testAssistantKnowsRepairs(): void
    {
        $this->assertSame(['opravy'], asist_intents('Jak pokračuje oprava střechy?'));
        $this->assertSame([], asist_intents('Jak opravit kapající kohoutek?'));
    }
}
