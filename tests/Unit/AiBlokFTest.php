<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * AI blok F: strojový překlad obsahu (app/ext/aipreklad_lib.php) a čtení dokumentů (app/ext/aidoc_lib.php).
 * Bez sítě: v hlavním procesu není klíč, v samostatných procesech se místo knihovny Anthropic načte BlokFFakeClient.
 */
final class AiBlokFTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['DEMO']);
        parent::tearDown();
    }

    private static function fakeSdk(): void
    {
        ini_set('error_log', ROOT_STORAGE . '/php-error.log');
        file_put_contents(ROOT_STORAGE . '/config.php', "<?php\nreturn ['platform' => ['domain' => 'test.invalid'], 'ai' => ['api_key' => 'sk-ant-test-123']];\n");
        spl_autoload_register(function (string $class): void {
            if ($class === 'Anthropic\\Client') {
                class_alias(BlokFFakeClient::class, 'Anthropic\\Client');
            }
        }, true, true);
        BlokFFakeClient::$calls = [];
        BlokFFakeClient::$reply = '{}';
    }

    private static function set(string $key, ?string $value): void
    {
        q('DELETE FROM settings WHERE `key` = ?', [$key]);
        if ($value !== null) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
        }
        setting('__reset');
    }

    /** Dokument s textovým souborem v úložišti. */
    private static function doc(string $text, string $name = 'dokument.txt', ?int $unit = null): array
    {
        $file = bin2hex(random_bytes(16)) . '.' . pathinfo($name, PATHINFO_EXTENSION);
        @mkdir(UPLOAD_DIR, 0700, true);
        file_put_contents(UPLOAD_DIR . '/' . $file, $text);
        q('INSERT INTO documents (title, category, visibility, filename, original_name, size, unit_id) VALUES (?,?,?,?,?,?,?)',
            [pathinfo($name, PATHINFO_FILENAME), 'oznameni', 'residents', $file, $name, strlen($text), $unit]);
        return one('SELECT * FROM documents WHERE id = ?', [(int) db()->lastInsertId()]);
    }

    private const INVOICE = "FAKTURA – DAŇOVÝ DOKLAD\nČíslo faktury: 2026-0457\nDodavatel: Výtahy Novák s.r.o., IČO: 12345678\n"
        . "Odběratel: Společenství vlastníků, IČO: 87654321\nDatum vystavení: 3. 11. 2026\nDatum splatnosti: 17.11.2026\nVariabilní symbol: 20260457\n"
        . "Servis výtahu za říjen 2026\nCelkem k úhradě: 12 345,50 Kč\n";
    private const REVISION = "Zpráva o revizi elektrické instalace\nRevizní technik: Jan Dvořák\nDatum provedení revize: 12. října 2026\n"
        . "Zjištěné závady:\n- Chybí kryt rozvodnice ve 3. patře\n- Uvolněná svorka v rozvaděči suterénu\n\nZávěr: instalace je schopna bezpečného provozu.\n"
        . "Příští revize: 12. 10. 2031\n";
    private const CONTRACT = "Smlouva o dílo č. 15/2026\nSmluvní strany: Společenství vlastníků a Úklid Plus s.r.o., IČO 11223344\n"
        . "Smlouva se uzavírá na dobu určitou do 31. 12. 2027 a automaticky se prodlužuje.\nVýpovědní lhůta je tři měsíce.\nV Táboře dne 1. 2. 2026\n";

    // ---------- Bez AI: regulární výrazy ----------

    public function testDatesAmountsAndJson(): void
    {
        $this->assertSame(['2026-11-03', '2026-11-17', '2026-10-12', '2031-01-05'], array_column(aidoc_dates('3. 11. 2026, 17.11.2026, 12. října 2026, 2031-01-05, 31. 2. 2026'), 1));
        $this->assertSame(12345.5, aidoc_amount('12 345,50'));
        $this->assertSame(12345.5, aidoc_amount('12.345,50'));
        $this->assertSame(1200.0, aidoc_amount('1200'));
        $this->assertNull(aidoc_amount('abc'));
        $this->assertSame(['a' => 1], aif_json("```json\n{\"a\": 1}\n```"));
        $this->assertSame(['a' => 1], aif_json("Tady je výsledek: {\"a\": 1} hotovo"));
        $this->assertNull(aif_json('bez json'));
        $long = str_repeat('a', 5000) . str_repeat('b', 5000);
        $ex = aidoc_excerpt($long);
        $this->assertLessThanOrEqual(AIDOC_MAX_CHARS, mb_strlen($ex));
        $this->assertStringEndsWith('bbb', $ex, 'konec dokumentu (součty) zůstane');
    }

    public function testRegexFindsInvoiceRevisionContract(): void
    {
        $f = aidoc_regex(self::INVOICE);
        $this->assertSame('faktura', $f['kind']);
        $this->assertSame(['number' => '2026-0457', 'issued_on' => '2026-11-03', 'due_on' => '2026-11-17', 'amount' => 12345.5, 'supplier' => ''], $f['faktura']);
        $this->assertSame('12345678', $f['ico']);

        $r = aidoc_regex(self::REVISION);
        $this->assertSame('revize', $r['kind']);
        $this->assertSame('technicke', $r['category']);
        $this->assertSame('2026-10-12', $r['revize']['done_date']);
        $this->assertSame('2031-10-12', $r['revize']['next_date']);
        $this->assertSame(['Chybí kryt rozvodnice ve 3. patře', 'Uvolněná svorka v rozvaděči suterénu'], $r['revize']['findings']);

        $c = aidoc_regex(self::CONTRACT);
        $this->assertSame('smlouva', $c['kind']);
        $this->assertSame('2027-12-31', $c['smlouva']['end_date']);
        $this->assertSame(3, $c['smlouva']['notice_value']);
        $this->assertSame('m', $c['smlouva']['notice_unit']);
        $this->assertTrue($c['smlouva']['auto_renew']);
        $this->assertSame('', aidoc_regex('Pozvánka na grilování')['kind']);
    }

    public function testCoreDocumentRecognisedWithoutAi(): void
    {
        $this->assertSame('stanovy', aidoc_core_guess('Stanovy SVJ 2024', 'stanovy.pdf'));
        $this->assertSame('domovni-rad', aidoc_core_guess('dokument', 'Domovni_rad-2025.pdf'));
        $this->assertSame('penb', aidoc_core_guess('Scan 001', 'scan001.pdf', 'PRŮKAZ ENERGETICKÉ NÁROČNOSTI BUDOVY'));
        $this->assertSame('pozarni-rad', aidoc_core_guess('Požární řád domu', 'x.pdf'));
        $this->assertSame('prohlaseni', aidoc_core_guess('Prohlášení vlastníka budovy', 'p.pdf'));
        $this->assertSame('', aidoc_core_guess('Faktura za výtah', 'f.pdf', self::INVOICE));
        foreach (array_keys(AIDOC_CORE_PATTERNS) as $k) {
            $this->assertArrayHasKey($k, CORE_DOCS, "$k je místo Základního dokumentu");
        }
    }

    public function testSetCoreDoesNotOverwriteWithoutConfirmation(): void
    {
        $a = self::doc('Stanovy společenství', 'stanovy-a.txt');
        $b = self::doc('Stanovy společenství', 'stanovy-b.txt');
        $orig = setting('core_doc_stanovy');
        try {
            self::set('core_doc_stanovy', null);
            $this->assertSame('ok', aidoc_set_core((int) $a['id'], 'stanovy'));
            $this->assertSame('zakladni', val('SELECT category FROM documents WHERE id = ?', [$a['id']]));
            $this->assertSame('taken', aidoc_set_core((int) $b['id'], 'stanovy'));
            $this->assertSame((string) $a['id'], setting('core_doc_stanovy'), 'obsazené místo zůstalo');
            $this->assertSame('ok', aidoc_set_core((int) $b['id'], 'stanovy', true));
            $this->assertSame((string) $b['id'], setting('core_doc_stanovy'));
            $this->assertSame('unknown', aidoc_set_core((int) $b['id'], 'neexistuje'));
        } finally {
            self::set('core_doc_stanovy', $orig !== '' ? $orig : null);
            q('DELETE FROM documents WHERE id IN (?, ?)', [$a['id'], $b['id']]);
        }
    }

    public function testCleanRejectsNonsenseFromModel(): void
    {
        $s = aidoc_clean(['title' => str_repeat('x', 300), 'category' => 'hack', 'doc_date' => '2026-02-31', 'kind' => 'jine', 'core' => 'nic',
            'faktura' => ['amount' => '1 200,00', 'due_on' => 'zítra'], 'revize' => ['findings' => ['a', ['b'], '']]]);
        $this->assertSame(200, mb_strlen($s['title']));
        $this->assertSame('', $s['category']);
        $this->assertSame('', $s['doc_date']);
        $this->assertSame('', $s['kind']);
        $this->assertSame('', $s['core']);
        $this->assertSame(1200.0, $s['faktura']['amount']);
        $this->assertSame('', $s['faktura']['due_on']);
        $this->assertSame(['a'], $s['revize']['findings']);
    }

    // ---------- Edice, vypínače, záloha ----------

    public function testPlanSwitchesAndBackup(): void
    {
        // Od 2027 je čtení dokumentů ve všech edicích (platí se použitím v ceně nebo AI kredity), adresy edice nehlídá.
        $this->assertArrayNotHasKey('ai-dokumenty', PLAN_FEATURES);
        $this->assertNull(plan_feature_for('/admin/dokumenty/5/z-dokumentu'));
        $this->assertNull(plan_feature_for('/admin/dokumenty/5'));
        $tables = backup_ext_tables();
        $this->assertContains('aif_translations', $tables);
        $this->assertContains('docai_results', $tables);
        // Bez klíče (hlavní proces) je vše vypnuté a nic se nevolá.
        $this->assertFalse(aif_tr_on());
        $this->assertFalse(aidoc_on());
        $this->assertSame(['error' => 'Strojový překlad není na tomto webu zapnutý.'], aif_translate('intro', 0));
        $this->assertSame('', aif_tr_form_hint('post', 0));
        $rows = [['id' => 1, 'title' => 'Odstávka', 'body' => 'Text']];
        $this->assertSame($rows, aif_tr_apply('post', $rows));
        $this->assertSame('/admin/dokumenty', aidoc_after_upload(0));
    }

    // ---------- Ukázkový web: žádné volání AI ----------

    public function testDemoTranslatesAndReadsWithoutAi(): void
    {
        $GLOBALS['DEMO'] = true;
        $used = ai_used();
        $this->assertTrue(aif_tr_on());
        q('INSERT INTO posts (title, body, published_at) VALUES (?,?,?)', ['Brigáda', 'V sobotu uklízíme dvůr.', date('Y-m-d')]);
        $pid = (int) db()->lastInsertId();
        $doc = self::doc(self::INVOICE, 'faktura_vytah-2026.txt');
        try {
            $r = aif_translate('post', $pid);
            $this->assertTrue($r['demo']);
            $t = aif_tr_get('post', $pid);
            $this->assertSame('[Translation sample] Brigáda', $t['data']['en']['title']);
            $this->assertSame('[Зразок перекладу] Brigáda', $t['data']['uk']['title']);

            $this->assertTrue(aidoc_on());
            $res = aidoc_analyze($doc);
            $this->assertSame('ok', $res['status']);
            $this->assertTrue($res['data']['demo']);
            $this->assertSame('Faktura vytah 2026', $res['data']['title']);
            $this->assertSame(12345.5, $res['data']['faktura']['amount']);
            $this->assertStringContainsString('Ukázka', $res['data']['summary']);
            aidoc_batch();   // hromadná analýza v ukázce nic nečerpá
            $this->assertSame($used, ai_used(), 'v ukázce se nic nepočítá do limitu');
        } finally {
            q('DELETE FROM posts WHERE id = ?', [$pid]);
            q('DELETE FROM aif_translations WHERE kind = ? AND item_id = ?', ['post', $pid]);
            q('DELETE FROM docai_results');
            q('DELETE FROM documents WHERE id = ?', [$doc['id']]);
        }
    }

    // ---------- Překlad s náhradním klientem ----------

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTranslationOneCallCachedByHashAndShownToResident(): void
    {
        self::fakeSdk();
        $_COOKIE['svj_lang'] = 'en';
        $GLOBALS['PATH'] = '/aktuality/1';
        $this->assertTrue(aif_tr_on());
        q('INSERT INTO posts (title, body, published_at) VALUES (?,?,?)', ['Odstávka vody', "Ve středu **8–12 h** nepoteče voda.", date('Y-m-d')]);
        $pid = (int) db()->lastInsertId();
        $json = fn(string $suffix) => json_encode(array_fill_keys(['sk', 'en', 'uk', 'vi'], ['title' => 'Water outage' . $suffix, 'body' => 'No water on Wednesday **8–12**.']));
        BlokFFakeClient::$reply = "```json\n" . $json('') . "\n```";
        $used = ai_used();

        $this->assertSame(['ok' => true, 'cached' => false], aif_translate('post', $pid));
        $this->assertCount(1, BlokFFakeClient::$calls, 'jedno volání pro všechny jazyky');
        $call = BlokFFakeClient::$calls[0];
        $this->assertSame(AIF_TR_SYSTEM, $call['system']);
        $this->assertSame(['effort' => 'low'], $call['outputConfig']);
        $this->assertLessThan(2000, $call['maxTokens'], 'krátký text = malý limit tokenů');
        $prompt = $call['messages'][0]['content'];
        foreach (['sk', 'en', 'uk', 'vi'] as $l) {
            $this->assertStringContainsString('"' . $l . '": {', $prompt);
        }
        $this->assertStringContainsString('Odstávka vody', $prompt);
        $this->assertSame($used + 1, ai_used(), 'započteno jedno použití');

        // Stejný text = žádné další volání (ani při uložení beze změny).
        $this->assertSame(['ok' => true, 'cached' => true], aif_translate('post', $pid));
        aif_tr_queue('post', $pid);
        $this->assertCount(1, BlokFFakeClient::$calls);

        // Obyvatel s angličtinou vidí překlad a poznámku s odkazem na originál; originál na ?puvodni=1.
        $_SERVER['REQUEST_URI'] = '/aktuality/' . $pid;
        $post = aif_tr_one('post', one('SELECT * FROM posts WHERE id = ?', [$pid]));
        $this->assertSame('Water outage', $post['title']);
        $this->assertSame('en', $post['_tr']);
        $note = aif_tr_note($post);
        $this->assertStringContainsString('Machine translation – original in Czech.', $note);
        $this->assertStringContainsString('href="/aktuality/' . $pid . '?puvodni=1"', $note);
        $_GET['puvodni'] = '1';
        $orig = aif_tr_one('post', one('SELECT * FROM posts WHERE id = ?', [$pid]));
        $this->assertSame('Odstávka vody', $orig['title']);
        $this->assertStringContainsString('Show translation', aif_tr_note($orig));
        unset($_GET['puvodni']);

        // Ruční oprava výboru.
        $this->assertNull(aif_tr_save_manual('post', $pid, 'en', ['title' => 'Water shut-off', 'body' => 'Fixed <b>text</b>']));
        $post = aif_tr_one('post', one('SELECT * FROM posts WHERE id = ?', [$pid]));
        $this->assertSame('Water shut-off', $post['title']);
        $this->assertSame('ok', aif_tr_state('post', $pid));

        // Změna textu: starý překlad se nezobrazuje, nový se spočítá jedním voláním.
        q('UPDATE posts SET body = ? WHERE id = ?', ['Ve čtvrtek nepoteče voda.', $pid]);
        $this->assertSame('stale', aif_tr_state('post', $pid));
        $this->assertSame('Odstávka vody', aif_tr_one('post', one('SELECT * FROM posts WHERE id = ?', [$pid]))['title']);
        BlokFFakeClient::$reply = $json(' 2');
        $this->assertSame(['ok' => true, 'cached' => false], aif_translate('post', $pid));
        $this->assertCount(2, BlokFFakeClient::$calls);
        $this->assertSame('Water outage 2', aif_tr_one('post', one('SELECT * FROM posts WHERE id = ?', [$pid]))['title']);

        // Neúplná odpověď se neuloží jako překlad.
        q('UPDATE posts SET title = ? WHERE id = ?', ['Odstávka plynu', $pid]);
        BlokFFakeClient::$reply = '{"en": {"title": "Gas"}}';
        $this->assertArrayHasKey('error', aif_translate('post', $pid));
        $this->assertSame('error', aif_tr_state('post', $pid));

        // Příliš dlouhý text: AI se nevolá.
        q('UPDATE posts SET body = ? WHERE id = ?', [str_repeat('slovo ', 1200), $pid]);
        $n = count(BlokFFakeClient::$calls);
        $this->assertStringContainsString('příliš dlouhý', aif_translate('post', $pid)['error']);
        $this->assertCount($n, BlokFFakeClient::$calls);

        // Vypínače: dílčí nastavení a hlavní vypínač AI domu.
        self::set('ai_translate', '0');
        $this->assertFalse(aif_tr_on());
        self::set('ai_translate', null);
        self::set('ai_enabled', '0');
        $this->assertFalse(aif_tr_on());
        $this->assertFalse(aidoc_on());
        self::set('ai_enabled', null);
        q('DELETE FROM posts WHERE id = ?', [$pid]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminPagesAreNotTranslated(): void
    {
        self::fakeSdk();
        $_COOKIE['svj_lang'] = 'en';
        $GLOBALS['PATH'] = '/admin/aktuality';
        $this->assertNull(aif_tr_lang());
    }

    // ---------- Čtení dokumentu s náhradním klientem ----------

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDocumentAnalysisRegexFirstCachedAndBatch(): void
    {
        self::fakeSdk();
        aidoc_ready();
        q('DELETE FROM docai_results');
        $this->assertTrue(aidoc_on());
        $inv = self::doc(self::INVOICE, 'faktura.txt');
        BlokFFakeClient::$reply = json_encode(['title' => 'Faktura za servis výtahu', 'category' => 'oznameni', 'doc_date' => '2026-11-03', 'summary' => 'Servis výtahu za říjen.',
            'kind' => 'faktura', 'faktura' => ['supplier' => 'Výtahy Novák s.r.o.', 'number' => 'X', 'amount' => 99]]);
        $used = ai_used();
        $res = aidoc_analyze($inv);
        $this->assertSame('ok', $res['status']);
        $s = $res['data'];
        $this->assertSame('Faktura za servis výtahu', $s['title']);
        $this->assertSame('Výtahy Novák s.r.o.', $s['faktura']['supplier'], 'zbytek doplní AI');
        $this->assertSame('2026-0457', $s['faktura']['number'], 'údaj nalezený bez AI má přednost');
        $this->assertSame(12345.5, $s['faktura']['amount']);
        $this->assertSame('2026-11-17', $s['faktura']['due_on']);
        $prompt = BlokFFakeClient::$calls[0]['messages'][0]['content'];
        $this->assertStringContainsString('Tyto údaje už známe', $prompt);
        $this->assertLessThanOrEqual(2500, BlokFFakeClient::$calls[0]['maxTokens']);
        $this->assertSame($used + 1, ai_used());

        // Stejný soubor se znovu nečte; nová verze (jiný soubor) ano.
        aidoc_analyze($inv);
        $this->assertCount(1, BlokFFakeClient::$calls);
        $this->assertNotNull(aidoc_result($inv));
        q('UPDATE documents SET filename = ? WHERE id = ?', [bin2hex(random_bytes(16)) . '.txt', $inv['id']]);
        $inv2 = one('SELECT * FROM documents WHERE id = ?', [$inv['id']]);
        $this->assertNull(aidoc_result($inv2), 'výsledek patří ke starému souboru');

        // Sken bez textu a Základní dokument: bez volání AI. Dokument jednotky se neposílá vůbec.
        $scan = self::doc("\x00\x01", 'sken.jpg');
        $this->assertSame('notext', aidoc_analyze($scan)['status']);
        $core = self::doc("DOMOVNÍ ŘÁD\nČl. 1 Úvodní ustanovení ze dne 1. 3. 2024", 'domovni_rad.txt');
        $cr = aidoc_analyze($core);
        $this->assertSame('domovni-rad', $cr['data']['core']);
        $this->assertSame('Domovní řád', $cr['data']['title']);
        $this->assertSame('zakladni', $cr['data']['category']);
        $this->assertCount(1, BlokFFakeClient::$calls);
        $unitId = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $unitDoc = self::doc(self::INVOICE, 'vyuctovani.txt', $unitId);
        $this->assertArrayHasKey('error', aidoc_analyze($unitDoc));

        // Hromadná analýza: počet nezpracovaných, zastavení při vyčerpání limitu, pokračování příště.
        $pending = aidoc_pending_count();
        $this->assertGreaterThanOrEqual(1, $pending, 'nová verze faktury čeká');
        $rev = self::doc(self::REVISION, 'revize.txt');
        $this->assertSame($pending + 1, aidoc_pending_count());
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", ['ai_used_' . date('Y-m'), (string) ai_settings()['limit']]);
        setting('__reset');
        $b = aidoc_batch();
        $this->assertStringStartsWith('Měsíční limit AI', (string) $b['stopped']);
        $this->assertSame($pending + 1, aidoc_pending_count(), 'nic se neoznačilo jako hotové');
        self::set('ai_used_' . date('Y-m'), '0');
        BlokFFakeClient::$reply = json_encode(['title' => 'Revize elektro', 'category' => 'technicke', 'kind' => 'revize', 'summary' => 'Revize s 2 závadami.',
            'revize' => ['subject' => 'Elektroinstalace', 'contractor' => 'Jan Dvořák']]);
        for ($i = 0; $i < 10 && aidoc_pending_count(); $i++) {
            $b = aidoc_batch();
            $this->assertNull($b['stopped']);
            $this->assertSame(0, $b['errors'], 'úspěšně přečtený dokument se nepočítá jako chyba');
            $this->assertLessThanOrEqual(AIDOC_BATCH, $b['done'] + $b['notext'] + $b['errors'], 'nejvýš jedna dávka na klepnutí');
        }
        $this->assertSame(0, aidoc_pending_count(), 'příště pokračuje od nezpracovaných, až jsou hotové všechny');

        // Návrh revize potvrzený správcem: revize, protokol a nálezy.
        $revDoc = one('SELECT * FROM documents WHERE id = ?', [$rev['id']]);
        $open = array_column(aidoc_open_suggestions(100), null, 'id');
        $this->assertSame('Revize elektro', $open[(int) $rev['id']]['data']['title'] ?? null, 'návrh čeká na správce');
        $rs = aidoc_result($revDoc)['data'];
        $this->assertSame('2031-10-12', $rs['revize']['next_date']);
        $this->assertStringContainsString('příští revize 12. 10. 2031', aidoc_summary_line(aidoc_clean($rs)));
        [$mid, $err] = aidoc_create_revision($revDoc, ['maintenance_id' => 0, 'title' => $rs['revize']['subject'], 'done_date' => $rs['revize']['done_date'],
            'next_date' => $rs['revize']['next_date'], 'findings' => implode("\n", $rs['revize']['findings']), 'severity' => 'drobna']);
        $this->assertSame([], $err);
        $m = one('SELECT * FROM maintenance WHERE id = ?', [$mid]);
        $this->assertSame(['Elektroinstalace', '2026-10-12', '2031-10-12'], [$m['title'], $m['last_date'], $m['next_date']]);
        $this->assertSame((int) $rev['id'], (int) val('SELECT document_id FROM revf_protocols WHERE maintenance_id = ?', [$mid]));
        $this->assertSame(2, (int) val("SELECT COUNT(*) FROM revf_findings WHERE maintenance_id = ? AND status = 'open'", [$mid]));
        $this->assertSame($mid, aidoc_result($revDoc)['data']['created']['revize']);

        // Použít / Zahodit: nic se nepřepíše samo.
        $this->assertArrayNotHasKey((int) $rev['id'], array_column(aidoc_open_suggestions(100), null, 'id'), 'založením revize je návrh vyřízený');
        $this->assertSame(['Vyberte kategorii.'], aidoc_apply((int) $rev['id'], ['title' => 'X', 'category' => 'hack']));
        $this->assertSame([], aidoc_apply((int) $rev['id'], ['title' => 'Revize elektro 2026', 'category' => 'technicke', 'doc_date' => '2026-10-12']));
        $this->assertSame('Revize elektro 2026', val('SELECT title FROM documents WHERE id = ?', [$rev['id']]));
        aidoc_decide((int) $inv['id'], 'dismissed');
        $this->assertNotContains((int) $inv['id'], array_map(fn($o) => (int) $o['id'], aidoc_open_suggestions(100)));

        // Vypnuté čtení dokumentů: dávka nic nedělá.
        self::set('ai_docread', '0');
        $this->assertFalse(aidoc_on());
        $this->assertNotNull(aidoc_batch()['stopped']);
        self::set('ai_docread', null);
        q('DELETE FROM revf_findings WHERE maintenance_id = ?', [$mid]);
        q('DELETE FROM revf_protocols WHERE maintenance_id = ?', [$mid]);
        q('DELETE FROM maintenance WHERE id = ?', [$mid]);
        q('DELETE FROM docai_results');
        q('DELETE FROM documents WHERE id IN (?,?,?,?,?)', [$inv['id'], $scan['id'], $core['id'], $unitDoc['id'], $rev['id']]);
    }
}

/** Náhradní klient knihovny Anthropic pro blok F: zapíše požadavek a vrátí připravený text (žádná síť). */
final class BlokFFakeClient
{
    public static array $calls = [];
    public static string $reply = '';
    public object $beta;

    public function __construct(string $apiKey = '', ?string $baseUrl = null)
    {
        $this->beta = new \stdClass();
        $this->beta->messages = new BlokFFakeMessages();
    }
}

final class BlokFFakeMessages
{
    public function create(mixed ...$args): object
    {
        BlokFFakeClient::$calls[] = $args;
        return (object) ['stopReason' => 'end_turn', 'content' => [(object) ['type' => 'text', 'text' => BlokFFakeClient::$reply]],
            'usage' => (object) ['inputTokens' => 100, 'outputTokens' => 50]];
    }
}
