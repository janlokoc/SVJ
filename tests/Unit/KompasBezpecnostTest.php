<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Kompas – bezpečnostní opravy (12/2026): relace po novém hesle a po smazání účtu, absolutní limit relace, brzda pozvánek,
 * stejně dlouhé přihlášení, odkaz dítěte až po tlačítku, dítě nic nemaže, souběh odpovědí, povolené SVG, datum oficiálního testu.
 * Smyšlená data.
 */
final class KompasBezpecnostTest extends TestCase
{
    private const PW = 'modry-slon-skace-42';
    private int $acc;
    private int $kid;
    private array $sessionBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        kompas_exam_schema();
        kompas_pk_schema();
        kompas_family_schema();
        kompas_pdo()->exec('DELETE FROM kompas_accounts');
        kompas_pdo()->exec('DELETE FROM kompas_parent_invite_log');
        $this->sessionBefore = $_SESSION ?? [];
        $_SESSION = [];
        $this->acc = (int) kompas_register('rodic@example.test', self::PW, self::PW)[0];
        $this->kid = (int) kompas_child_add($this->acc, 'Kuba', 70)[0];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->sessionBefore;
        parent::tearDown();
    }

    private function addPasskey(int $account, string $cred = 'klic-1'): void
    {
        kq('INSERT INTO kompas_passkeys (cred_id, account_id, public_key, name, created_at) VALUES (?,?,?,?,?)', [$cred, $account, 'pem', 'Telefon', date('Y-m-d H:i:s')]);
    }

    // ---------- 1. Nové heslo odhlásí ostatní zařízení a smaže otisky ----------

    public function testPasswordResetSignsOutOtherSessionsDevicesAndPasskeys(): void
    {
        kompas_session_login($this->acc);
        $this->assertTrue(kompas_session_valid());
        $this->assertSame($this->acc, $_SESSION['kompas_uid']);
        $parentSession = $_SESSION;

        $_SESSION = [];
        kompas_session_login($this->acc);   // dítě přihlášené odkazem má relaci téhož účtu
        $_SESSION['kompas_kid'] = $_SESSION['kompas_child'] = $this->kid;
        $kidSession = $_SESSION;

        $device = kompas_remember_issue($this->acc);
        $this->addPasskey($this->acc);
        $this->assertCount(1, kompas_pk_list($this->acc));

        $token = (string) kompas_reset_request('rodic@example.test');
        $this->assertNull(kompas_reset_apply($token, 'zeleny-jezek-pise-77', 'zeleny-jezek-pise-77'));

        $_SESSION = $parentSession;
        $this->assertFalse(kompas_session_valid(), 'otevřená relace rodiče po novém hesle neplatí');
        $_SESSION = $kidSession;
        $this->assertFalse(kompas_session_valid(), 'ani relace dítěte');
        $this->assertNull(kompas_remember_check($device), 'zapamatované zařízení je odhlášené');
        $this->assertSame([], kompas_pk_list($this->acc), 'otisky je potřeba přidat znovu');

        $_SESSION = [];
        kompas_session_login((int) kompas_login('rodic@example.test', 'zeleny-jezek-pise-77'));
        $this->assertTrue(kompas_session_valid(), 'nové přihlášení platí');

        kompas_session_logout();
        $this->assertArrayNotHasKey('kompas_uid', $_SESSION);
        $this->assertArrayNotHasKey('kompas_mark', $_SESSION);
        $this->assertFalse(kompas_session_valid());
    }

    public function testResetPageSaysDevicesWereSignedOut(): void
    {
        $site = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/site_kompas.php');
        $this->assertStringContainsString('Všechna ostatní zařízení jsme odhlásili', $site);
        $this->assertStringContainsString('otiskem prstu nebo obličejem je potřeba po přihlášení znovu přidat', $site);
    }

    public function testSessionWithoutMarkOrWithForgedMarkIsRejected(): void
    {
        $_SESSION = ['kompas_uid' => $this->acc, 'kompas_since' => time()];
        $this->assertFalse(kompas_session_valid(), 'relace bez otisku (starší přihlášení) neplatí');
        $_SESSION['kompas_mark'] = str_repeat('0', 64);
        $this->assertFalse(kompas_session_valid());
        $_SESSION = [];
        $this->assertFalse(kompas_session_valid());
    }

    public function testEveryLoginRouteStoresSessionMark(): void
    {
        $site = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/site_kompas.php');
        $this->assertDoesNotMatchRegularExpression('/\$_SESSION\[\'kompas_uid\'\]\s*=/', $site, 'kompas_uid se nastavuje jen přes kompas_session_login()');
        // heslo, otisk, zapamatované zařízení, odkaz dítěte, registrace, pozvaný rodič
        $this->assertGreaterThanOrEqual(6, substr_count($site, 'kompas_session_login('));
        $this->assertStringContainsString("kompas_session_valid()", $site);
    }

    // ---------- 1b. Absolutní limit relace 30 dní; zapamatované zařízení ji obnoví ----------

    public function testSessionExpiresAfterThirtyDaysButRememberedDeviceRenewsIt(): void
    {
        $t0 = 1_800_000_000;
        kompas_session_login($this->acc, $t0);
        $this->assertTrue(kompas_session_valid($t0 + KOMPAS_SESSION_MAX - 1));
        $this->assertFalse(kompas_session_valid($t0 + KOMPAS_SESSION_MAX + 1), 'nejdéle 30 dní od přihlášení');

        $cookie = kompas_remember_issue($this->acc, null, $t0 + 10 * 86400);   // zařízení zapamatované později
        $rem = kompas_remember_check($cookie, $t0 + KOMPAS_SESSION_MAX + 1);
        $this->assertSame(['account' => $this->acc, 'child' => null], $rem, 'cookie platí dál');
        kompas_session_login($rem['account'], $t0 + KOMPAS_SESSION_MAX + 1);
        $this->assertTrue(kompas_session_valid($t0 + KOMPAS_SESSION_MAX + 2), 'relace obnovená z cookie');

        $site = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/site_kompas.php');
        $valid = strpos($site, 'kompas_session_valid()');
        $remember = strpos($site, 'kompas_remember_check((string) ($_COOKIE[KOMPAS_REMEMBER_COOKIE]');
        $this->assertNotFalse($valid);
        $this->assertNotFalse($remember);
        $this->assertLessThan($remember, $valid, 'po neplatné relaci se zkusí zapamatované zařízení');
    }

    // ---------- 2. Číslo smazaného účtu nepřevezme cizí relaci ----------

    public function testRecycledAccountIdDoesNotInheritOldSession(): void
    {
        kompas_child_delete($this->acc, $this->kid);
        kompas_session_login($this->acc);
        $old = $_SESSION;
        $this->assertTrue(kompas_session_valid());

        kompas_account_delete($this->acc);
        $this->assertFalse(kompas_session_valid(), 'smazaný účet');
        $new = (int) kompas_register('cizi@example.test', self::PW, self::PW)[0];
        $this->assertSame($this->acc, $new, 'SQLite bez AUTOINCREMENT dá novému účtu číslo smazaného');

        $_SESSION = $old;
        $this->assertFalse(kompas_session_valid(), 'stará relace se k novému účtu nedostane (ani ve stejné vteřině)');
        $this->assertNotSame($old['kompas_mark'], kompas_session_mark($new));
    }

    // ---------- 3. Nejvýš 5 pozvánek rodičů za 24 hodin ----------

    public function testParentInvitesAreLimitedPerDayEvenWhenCancelled(): void
    {
        $now = 1_800_000_000;
        for ($i = 0; $i < KOMPAS_PARENT_INVITES_DAY; $i++) {
            [$tok, $err] = kompas_parent_invite($this->acc, $this->acc, 'tata@example.test', $now + $i);
            $this->assertSame('', $err, "pozvánka $i");
            kompas_parent_invite_cancel($this->acc, 'tata@example.test');
        }
        [$tok, $err] = kompas_parent_invite($this->acc, $this->acc, 'babicka@example.test', $now + 100);
        $this->assertNull($tok);
        $this->assertStringContainsString('24 hodin', $err);
        $this->assertSame([], kompas_parent_invites($this->acc, $now + 100), 'zrušené pozvánky se do limitu počítají dál');

        $other = (int) kompas_register('jina@example.test', self::PW, self::PW)[0];
        $this->assertSame('', kompas_parent_invite($other, $other, 'tata@example.test', $now + 100)[1], 'limit platí pro každou rodinu zvlášť');

        $this->assertSame('', kompas_parent_invite($this->acc, $this->acc, 'babicka@example.test', $now + 86400 + 1)[1], 'po 24 hodinách zase jde');
    }

    // ---------- 4. Neexistující e-mail: heslo se ověří proti zástupnému otisku ----------

    public function testUnknownEmailLoginTakesAsLongAsWrongPassword(): void
    {
        $info = password_get_info(kompas_dummy_hash());
        $this->assertSame('bcrypt', $info['algoName']);
        $real = (string) kq('SELECT pass_hash FROM kompas_accounts WHERE id = ?', [$this->acc])->fetchColumn();
        $this->assertSame(password_get_info($real)['options']['cost'], $info['options']['cost'], 'stejná náročnost jako skutečná hesla');

        $time = function (string $email): float {
            $best = INF;
            for ($i = 0; $i < 3; $i++) {
                $t = hrtime(true);
                $this->assertNull(kompas_login($email, 'spatne-heslo-123'));
                $best = min($best, (hrtime(true) - $t) / 1e6);
            }
            return $best;
        };
        $known = $time('rodic@example.test');
        $unknown = $time('nikdo@example.test');
        $this->assertGreaterThan($known * 0.5, $unknown, "neexistující e-mail ($unknown ms) nesmí odpovědět výrazně rychleji než špatné heslo ($known ms)");
    }

    // ---------- 5. Odkaz pro dítě přihlásí až tlačítkem (POST) ----------

    public function testChildLinkShowsButtonAndLogsInOnlyOnPost(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/ext/site_kompas.php');
        $start = strpos($site, "preg_match('~^/kompas/dite/");
        $block = substr($site, (int) $start, (int) strpos($site, '// ----- Bez přihlášení -----') - (int) $start);
        $this->assertMatchesRegularExpression('/if \(\$METHOD !== \'POST\'\) \{\s*render\(\'ext\/kompas\/kid_login\'/', $block);
        $this->assertLessThan(strpos($block, 'kompas_session_login('), strpos($block, "render('ext/kompas/kid_login'"), 'GET jen ukáže stránku, nepřihlásí');
        $this->assertLessThan(strpos($block, 'kompas_remember_issue('), strpos($block, "render('ext/kompas/kid_login'"), 'GET nevydá ani zapamatování');
        $this->assertStringContainsString("'name' => (string) \$kidChild['name']", $block);

        $view = (string) file_get_contents($root . '/app/views/ext/kompas/kid_login.php');
        $this->assertStringContainsString('method="post"', $view);
        $this->assertStringContainsString('csrf_field()', $view);
        $this->assertStringContainsString('Přihlásit se jako <?= e($name) ?>', $view);
    }

    // ---------- 6. Dítě přihlášené odkazem nic nemaže ----------

    public function testChildCannotDeleteAnything(): void
    {
        foreach (['/kompas/profil', '/kompas/profily', '/kompas/export', '/kompas/otisk/novy-volby'] as $p) {
            $this->assertTrue(kompas_kid_forbidden($p, 'GET'), $p);
        }
        $this->assertTrue(kompas_kid_forbidden('/kompas/prehled', 'POST', 'test-smazat'));
        $this->assertTrue(kompas_kid_forbidden('/kompas/prehled', 'POST', 'skola-smazat'));
        $this->assertTrue(kompas_kid_forbidden('/kompas/testy', 'POST', 'oficialni-smazat'));

        $this->assertFalse(kompas_kid_forbidden('/kompas/prehled', 'GET'));
        $this->assertFalse(kompas_kid_forbidden('/kompas/prehled', 'POST', 'test'), 'zapsat test smí');
        $this->assertFalse(kompas_kid_forbidden('/kompas/prehled', 'POST', 'skola'));
        $this->assertFalse(kompas_kid_forbidden('/kompas/testy', 'POST', 'start'));
        $this->assertFalse(kompas_kid_forbidden('/kompas', 'GET'));
        $this->assertFalse(kompas_kid_forbidden('/kompas/odhlaseni', 'POST'));
    }

    // ---------- 7. Souběh: dvojí odeslání odpovědi, uložení po odevzdání ----------

    public function testDoubleSubmittedAnswerIsStoredOnce(): void
    {
        $run = kompas_run($this->kid, (int) kompas_run_start($this->kid, 'm', fn(array $a) => $a));
        $input = kompas_right_input(kompas_run_question($run));
        $this->assertNotNull(kompas_answer($run, $input));
        $this->assertNull(kompas_answer($run, $input), 'stejný stav kola podruhé (druhé okno, dvojklik) se nezapíše');
        $this->assertSame(1, (int) kq('SELECT COUNT(*) FROM kompas_answers WHERE run_id = ?', [$run['id']])->fetchColumn());
        $fresh = kompas_run($this->kid, (int) $run['id']);
        $this->assertSame(1, $fresh['pos']);
        $this->assertSame(1, $fresh['score']);
        $this->assertFalse(kompas_pdo()->inTransaction());
        $this->assertNotNull(kompas_answer($fresh, kompas_right_input(kompas_run_question($fresh))), 'další úloha jde');
    }

    public function testAttemptSaveAfterSubmitDoesNotOverwriteAnswers(): void
    {
        $id = (int) kompas_attempt_start($this->kid, 'm9-01', 1000);
        $stale = kompas_attempt($this->kid, $id);
        $choice = array_values(array_filter(kompas_exam('m9-01')['items'], fn($it) => $it['type'] === 'choice'))[0];
        $n = (int) $choice['n'];
        $this->assertTrue(kompas_attempt_save($stale, [$n => 0], 1100));
        $this->assertSame([$n => 0], kompas_attempt($this->kid, $id)['answers']);
        kompas_attempt_close(kompas_attempt($this->kid, $id), 1200);
        $this->assertFalse(kompas_attempt_save($stale, [$n => 1], 1300), 'průběžné uložení, které dorazí po odevzdání, se nezapíše');
        $this->assertSame([$n => 0], kompas_attempt($this->kid, $id)['answers']);
    }

    // ---------- 8. Obrázky SVG jen z povolených prvků a atributů ----------

    public function testSvgAllowlist(): void
    {
        $ok = '<svg class="kf" viewBox="0 0 100 50" role="img" aria-label="Úsečka &amp; bod"><defs><marker id="sip" refX="5" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L10,5 L0,10 z"/></marker></defs>'
            . '<g transform="translate(1,1)"><line x1="0" y1="0" x2="10" y2="10" stroke="#000" stroke-width="1" stroke-dasharray="2 2" marker-end="url(#sip)"/><text x="5" y="5" text-anchor="middle" font-size="12">A<tspan dy="2">1</tspan></text>'
            . '<title>Popis</title><desc>Delší popis &lt;b&gt;</desc></g></svg>';
        $this->assertTrue(kompas_svg_ok($ok));
        $this->assertTrue(kompas_svg_ok('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><circle cx="1" cy="1" r="1"/></svg>'));

        $bad = [
            'onload' => '<svg onload="alert(1)"></svg>',
            'onclick na prvku' => '<svg><circle onclick="alert(1)" r="1"/></svg>',
            'foreignObject' => '<svg><foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject></svg>',
            'image' => '<svg><image width="1" height="1"/></svg>',
            'animate' => '<svg><circle r="1"><animate attributeName="r" to="2"/></circle></svg>',
            'set' => '<svg><set attributeName="x" to="1"/></svg>',
            'href' => '<svg><a href="javascript:alert(1)"><text>x</text></a></svg>',
            'href na povoleném prvku' => '<svg><text href="https://example.test">x</text></svg>',
            'xlink:href' => '<svg xmlns:xlink="http://www.w3.org/1999/xlink"><path xlink:href="#a" d="M0,0"/></svg>',
            'style atribut' => '<svg><rect style="fill:red" width="1" height="1"/></svg>',
            'style prvek' => '<svg><style>rect{fill:red}</style></svg>',
            'script' => '<svg><script>alert(1)</script></svg>',
            'url ve fill' => '<svg><rect fill="url(#g)" width="1" height="1"/></svg>',
            'url mimo kotvu v markeru' => '<svg><line marker-end="url(https://example.test/a.svg#m)"/></svg>',
            'javascript v hodnotě' => '<svg><text class="javascript:alert(1)">x</text></svg>',
            '< v hodnotě' => '<svg aria-label="&lt;img src=x onerror=alert(1)&gt;"></svg>',
            'DOCTYPE a entita' => '<!DOCTYPE svg [<!ENTITY x "y">]><svg>&x;</svg>',
            'komentář' => '<svg><!-- x --></svg>',
            'CDATA' => '<svg><text><![CDATA[x]]></text></svg>',
            'nedobře utvořené' => '<svg><circle r="1"></svg>',
            'jiný kořen' => '<g><circle r="1"/></g>',
            'cizí jmenný prostor' => '<svg><h:div xmlns:h="http://www.w3.org/1999/xhtml">x</h:div></svg>',
            'text za obrázkem' => '<svg></svg><script>alert(1)</script>',
        ];
        foreach ($bad as $why => $svg) {
            $this->assertFalse(kompas_svg_ok($svg), $why);
        }
        $t = kompas_exam('m9-01');
        $t['items'][0]['figure'] = $bad['animate'];
        $this->assertStringContainsString('obrázek', implode(' ', kompas_exam_problems($t)), 'kontrola stavby testu používá stejné pravidlo');
    }

    public function testAllExistingFiguresPassSvgAllowlist(): void
    {
        $n = 0;
        foreach (glob(dirname(__DIR__, 2) . '/app/ext/kompas_testy/*.php') ?: [] as $f) {
            $t = require $f;
            foreach ($t['items'] as $it) {
                foreach (array_merge([$it['figure'] ?? ''], array_column($it['parts'] ?? [], 'figure')) as $svg) {
                    if ($svg !== '') {
                        $n++;
                        $this->assertTrue(kompas_svg_ok($svg), basename($f) . ', úloha ' . $it['n']);
                    }
                }
            }
        }
        foreach (kompas_bank() as $id => $q) {
            if (isset($q['f'])) {
                $n++;
                $this->assertTrue(kompas_svg_ok($q['f']), $id);
            }
        }
        $this->assertGreaterThanOrEqual(20, $n);
    }

    // ---------- 9. Oficiální test: datum nejdřív 2020 ----------

    public function testOfficialResultDateHasLowerBound(): void
    {
        $max = kompas_official_list()['m9-2026-r1']['max'];
        $pts = [];
        foreach ($max as $i => $m) {
            $pts[$i + 1] = (string) $m;
        }
        $this->assertNotNull(kompas_official_add($this->kid, 'm9-2026-r1', '2019-12-31', $pts, '', '2026-12-06'));
        $this->assertNotNull(kompas_official_add($this->kid, 'm9-2026-r1', '0001-01-01', $pts, '', '2026-12-06'));
        $this->assertNull(kompas_official_add($this->kid, 'm9-2026-r1', '2020-01-01', $pts, '', '2026-12-06'));
    }

    // ---------- 10. Stropy počtu záznamů ----------

    public function testRecordLimitsStopFloodingButExplainWhy(): void
    {
        $L = KOMPAS_LIMITS;
        for ($i = 0; $i < $L['tests']; $i++) {
            kq('INSERT INTO kompas_tests (child_id, date, m, cj, note) VALUES (?,?,?,?,?)', [$this->kid, '2026-01-01', 10, 10, '']);
        }
        $this->assertStringContainsString('Starší smažte', (string) kompas_test_add($this->kid, '2026-02-01', '20', '', '', '2026-12-06'));

        for ($i = 0; $i < $L['schools']; $i++) {
            $this->assertNull(kompas_school_add($this->kid, 'Gymnázium ' . $i, '60', '2026'));
        }
        $this->assertStringContainsString('smažte', (string) kompas_school_add($this->kid, 'Další', '60', '2026'));

        $max = kompas_official_list()['m9-2026-r1']['max'];
        kompas_exam_schema();
        for ($i = 0; $i < $L['official']; $i++) {
            kq('INSERT INTO kompas_official (child_id, ref, subject, date, points, score) VALUES (?,?,?,?,?,?)', [$this->kid, 'm9-2026-r1', 'M', '2026-04-14', '[]', 20]);
        }
        $pts = [];
        foreach ($max as $i => $m) {
            $pts[$i + 1] = '0';
        }
        $this->assertStringContainsString('Starší smažte', (string) kompas_official_add($this->kid, 'm9-2026-r1', '2026-04-15', $pts, '', '2026-12-06'));

        // Kola: denní strop, po 24 hodinách se uvolní.
        $now = time();
        for ($i = 0; $i < $L['runs_day']; $i++) {
            kq('INSERT INTO kompas_runs (child_id, mode, queue, started_at) VALUES (?,?,?,?)', [$this->kid, 'mix', '[]', date('Y-m-d H:i:s', $now - 3600)]);
        }
        $this->assertTrue(kompas_runs_exhausted($this->kid, $now));
        $this->assertNull(kompas_run_start($this->kid, 'mix'));
        $this->assertFalse(kompas_runs_exhausted($this->kid, $now + 86400));

        // Testy na nečisto: denní strop.
        $exam = array_key_first(kompas_exams());
        for ($i = 0; $i < $L['attempts_day']; $i++) {
            kq('INSERT INTO kompas_attempts (child_id, exam_id, subject, started_at, deadline, submitted_at) VALUES (?,?,?,?,?,?)', [$this->kid, $exam, 'M', $now - 600, $now, $now]);
        }
        $this->assertNull(kompas_attempt_start($this->kid, $exam, $now));
        $this->assertNotNull(kompas_attempt_start($this->kid, $exam, $now + 86400));

        // Zařízení s otiskem: nejvýš 10 na účet.
        for ($i = 0; $i < $L['passkeys']; $i++) {
            $this->addPasskey($this->acc, 'klic-' . $i);
        }
        $this->assertStringContainsString('Nejdřív některé odeberte', kompas_pk_register(kompas_account($this->acc), '', '', 'Další'));
    }

    public function testChildDoesNotSeeDeleteButtons(): void
    {
        $v = dirname(__DIR__, 2) . '/app/views/ext/kompas/';
        foreach (['overview.php' => ['test-smazat', 'skola-smazat'], 'exams.php' => ['oficialni-smazat']] as $f => $acts) {
            $src = (string) file_get_contents($v . $f);
            foreach ($acts as $a) {
                $pos = strpos($src, 'value="' . $a . '"');
                $this->assertNotFalse($pos);
                $guard = strrpos(substr($src, 0, $pos), "empty(\$GLOBALS['KOMPAS']['kid'])");
                $this->assertNotFalse($guard, "$f: tlačítko $a jen pro rodiče");
                $this->assertLessThan(400, $pos - $guard, "$f: podmínka patří přímo k formuláři $a");
            }
        }
    }
}
