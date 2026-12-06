<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kompas – trénink na přijímačky (app/ext/kompas_lib.php): přístup jen přes odkaz, účty, kola, vyhodnocení a trend. Smyšlená data. */
final class KompasTest extends TestCase
{
    private const PASS = 'modry-slon-skace-42';

    protected function setUp(): void
    {
        parent::setUp();
        kompas_pdo()->exec('DELETE FROM kompas_accounts');   // profily, kola, odpovědi, testy a školy se smažou s účtem
        pset_save('kompas_code', '');
    }

    private function child(string $email = 'rodic@example.test'): array
    {
        [$acc] = kompas_register($email, self::PASS, self::PASS);
        [$cid] = kompas_child_add((int) $acc, 'Kuba', 70);
        return [(int) $acc, (int) $cid];
    }

    private static function plain(array $a): array
    {
        sort($a);
        return $a;
    }

    public function testDisabledUntilOperatorCreatesLink(): void
    {
        $this->assertFalse(kompas_enabled());
        $this->assertFalse(kompas_code_ok(''));
        $code = kompas_code_new();
        $this->assertTrue(kompas_enabled());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{20,}$/', $code);
        $this->assertTrue(kompas_code_ok($code));
        $this->assertFalse(kompas_code_ok($code . 'x'));
        $new = kompas_code_new();
        $this->assertFalse(kompas_code_ok($code), 'starý odkaz po vytvoření nového neplatí');
        $this->assertTrue(kompas_code_ok($new));
    }

    public function testRoutesAreHiddenAndRegistrationNeedsInvite(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../app/ext/site_kompas.php');
        $this->assertStringContainsString("str_starts_with(\$PATH, '/kompas/')) && kompas_enabled()", $src, 'vypnutý Kompas = 404 z webu služby');
        $this->assertStringContainsString("header('X-Robots-Tag: noindex, nofollow')", $src);
        $this->assertStringContainsString("if (empty(\$_SESSION['kompas_invite']))", $src, 'registrace jen po otevření odkazu s kódem');
        $this->assertStringContainsString('kompas_code_ok($m[1])', $src);
        $this->assertStringContainsString('platform_login_blocked($email)', $src, 'přihlášení je chráněné proti zkoušení hesel');
        foreach (['platform/layout', 'platform/site', 'platform/home'] as $v) {
            $f = __DIR__ . '/../../app/views/' . $v . '.php';
            if (is_file($f) && $v !== 'platform/layout') {
                $this->assertStringNotContainsString('/kompas', (string) file_get_contents($f), "$v: na Kompas nesmí vést veřejný odkaz");
            }
        }
        $this->assertStringNotContainsString('kompas', mb_strtolower(platform_robots_txt()), 'adresa se neprozrazuje ani v robots.txt');
    }

    public function testRegisterLoginAndPasswordRules(): void
    {
        [$id, $errors] = kompas_register('Rodic@Example.test', self::PASS, self::PASS);
        $this->assertSame([], $errors);
        $this->assertSame($id, kompas_login('rodic@example.test', self::PASS));
        $this->assertNull(kompas_login('rodic@example.test', 'spatne-heslo-123'));
        $this->assertNull(kompas_login('nikdo@example.test', self::PASS));
        $this->assertNotSame(self::PASS, kompas_pdo()->query('SELECT pass_hash FROM kompas_accounts')->fetchColumn(), 'heslo se ukládá jen jako otisk');
        [$dup, $e2] = kompas_register('rodic@example.test', self::PASS, self::PASS);
        $this->assertNull($dup);
        $this->assertStringContainsString('už existuje', $e2[0]);
        $this->assertNull(kompas_register('x@example.test', 'kratke', 'kratke')[0]);
        $this->assertSame(['Hesla se neshodují.'], kompas_register('y@example.test', self::PASS, self::PASS . 'x')[1]);
        $this->assertSame(['Zadejte platný e-mail.'], kompas_register('neni-email', self::PASS, self::PASS)[1]);
    }

    public function testPasswordResetTokenIsHashedExpiresAndWorksOnce(): void
    {
        [$acc] = $this->child();
        $this->assertNull(kompas_reset_request('nikdo@example.test'));
        $token = kompas_reset_request('rodic@example.test', 1000);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', (string) $token);
        $this->assertNotSame($token, kompas_pdo()->query('SELECT reset_hash FROM kompas_accounts')->fetchColumn());
        $this->assertSame($acc, kompas_reset_account((string) $token, 1000 + KOMPAS_RESET_TTL));
        $this->assertNull(kompas_reset_account((string) $token, 1001 + KOMPAS_RESET_TTL), 'po hodině neplatí');
        $this->assertSame('Hesla se neshodují.', kompas_reset_apply((string) $token, 'nove-heslo-zelene-7', 'jine', 1000));
        $this->assertNull(kompas_reset_apply((string) $token, 'nove-heslo-zelene-7', 'nove-heslo-zelene-7', 1000));
        $this->assertSame($acc, kompas_login('rodic@example.test', 'nove-heslo-zelene-7'));
        $this->assertNotNull(kompas_reset_apply((string) $token, 'dalsi-heslo-cervene-8', 'dalsi-heslo-cervene-8', 1000), 'odkaz jde použít jen jednou');
    }

    public function testChildProfilesBelongToAccount(): void
    {
        [$acc, $cid] = $this->child();
        [$other] = kompas_register('jiny@example.test', self::PASS, self::PASS);
        $this->assertSame('Kuba', kompas_child($acc, $cid)['name']);
        $this->assertNull(kompas_child((int) $other, $cid), 'cizí účet profil nevidí');
        $this->assertNotNull(kompas_child_add($acc, '', 70)[1]);
        $this->assertNotNull(kompas_child_add($acc, 'Ema', 0)[1]);
        kompas_child_update((int) $other, $cid, 'Cizí', 50);
        $this->assertSame('Kuba', kompas_child($acc, $cid)['name'], 'cizí účet profil neupraví');
        for ($i = 2; $i <= KOMPAS_MAX_CHILDREN; $i++) {
            $this->assertNull(kompas_child_add($acc, "Dítě $i")[1]);
        }
        $this->assertStringContainsString('nejvýše', (string) kompas_child_add($acc, 'Navíc')[1]);
    }

    public function testRunPicksRightMixAndPrefersUnseen(): void
    {
        [, $cid] = $this->child();
        $bank = kompas_bank();
        $same = fn(array $a) => $a;
        $subjects = fn(array $ids) => array_count_values(array_map(fn($id) => $bank[$id]['s'], $ids));
        $this->assertSame(['M' => 4, 'CJ' => 4], $subjects(kompas_pick($cid, 'rozcvicka', $same)));
        $this->assertSame(['M' => 10], $subjects(kompas_pick($cid, 'm', $same)));
        $this->assertSame(['CJ' => 10], $subjects(kompas_pick($cid, 'cj', $same)));
        $this->assertSame(['M' => 10, 'CJ' => 10], $subjects(kompas_pick($cid, 'test', $same)));
        $this->assertSame([], kompas_pick($cid, 'chyby', $same));
        $this->assertNull(kompas_run_start($cid, 'chyby'), 'bez chyb není co opravovat');
        $this->assertNull(kompas_run_start($cid, 'neznamy'));

        $first = kompas_pick($cid, 'm', $same);
        $run = kompas_run($cid, (int) kompas_run_start($cid, 'm', $same));
        for ($i = 0; $i < 10; $i++) {
            kompas_answer($run, kompas_right_input(kompas_run_question($run)));
            $run = kompas_run($cid, (int) $run['id']);
        }
        $this->assertSame([], array_intersect($first, kompas_pick($cid, 'm', $same)), 'další kolo nabídne úlohy, které dítě ještě nevidělo');
    }

    public function testAnswersAreScoredOnServerAndRunFinishes(): void
    {
        [$acc, $cid] = $this->child();
        $same = fn(array $a) => $a;
        $run = kompas_run($cid, (int) kompas_run_start($cid, 'rozcvicka', $same));
        $this->assertCount(8, $run['queue']);
        $this->assertSame(self::plain([0, 1, 2, 3]), self::plain(kompas_choice_order((int) $run['id'], 0)));
        $this->assertSame(kompas_choice_order((int) $run['id'], 0), kompas_choice_order((int) $run['id'], 0), 'pořadí možností se po obnovení stránky nemění');

        $q = kompas_run_question($run);
        $wrong = kompas_is_open($q) ? '987654' : ($q['c'] + 1) % 4;
        $r = kompas_answer($run, $wrong, true);
        $this->assertFalse($r['ok']);
        $this->assertFalse($r['done']);
        kompas_reason($cid, $r['id'], 'spech');
        kompas_reason($cid, $r['id'], 'neexistuje');
        $this->assertSame('spech', kompas_pdo()->query('SELECT reason FROM kompas_answers WHERE id = ' . (int) $r['id'])->fetchColumn());
        $this->assertSame([$q['id']], kompas_wrong_ids($cid));
        $this->assertNull(kompas_answer(kompas_run($cid, (int) $run['id']), kompas_is_open(kompas_run_question(kompas_run($cid, (int) $run['id']))) ? '' : 7), 'neplatná volba se nezapíše');

        for ($i = 1; $i < 8; $i++) {
            $run = kompas_run($cid, (int) $run['id']);
            $last = kompas_answer($run, kompas_right_input(kompas_run_question($run)));
        }
        $this->assertTrue($last['done']);
        $run = kompas_run($cid, (int) $run['id']);
        $this->assertSame(7, $run['score']);
        $this->assertNotNull($run['finished_at']);
        $this->assertNull(kompas_run_question($run));
        $this->assertNull(kompas_answer($run, 0), 'do skončeného kola už nejde odpovídat');
        $this->assertCount(8, kompas_run_answers($run));
        $this->assertSame(1, (int) kompas_pdo()->query('SELECT SUM(hinted) FROM kompas_answers')->fetchColumn());

        // Oprava chyb nabídne právě tu jednu úlohu; po správné odpovědi z chyb zmizí.
        $fix = kompas_run($cid, (int) kompas_run_start($cid, 'chyby', $same));
        $this->assertSame([$q['id']], $fix['queue']);
        kompas_answer($fix, kompas_right_input($q));
        $this->assertSame([], kompas_wrong_ids($cid));

        [$other] = kompas_register('jiny@example.test', self::PASS, self::PASS);
        [$oc] = kompas_child_add((int) $other, 'Ema');
        $this->assertNull(kompas_run((int) $oc, (int) $run['id']), 'cizí dítě kolo nevidí');
    }

    public function testOpenQuestionIsScoredFromTypedAnswer(): void
    {
        [, $cid] = $this->child();
        $run = kompas_run($cid, (int) kompas_run_start($cid, 'm', fn(array $a) => $a));
        kq('UPDATE kompas_runs SET queue = ? WHERE id = ?', [json_encode(['m-23', 'm-10', 'g-obd-1', 'm-12']), $run['id']]);   // 2,5 l · 5/6 · obsah · výběr
        $run = kompas_run($cid, (int) $run['id']);
        $this->assertTrue(kompas_is_open(kompas_run_question($run)));
        $this->assertNull(kompas_answer($run, '   '), 'prázdná odpověď se nezapíše');
        $r = kompas_answer($run, '2.5 l');
        $this->assertTrue($r['ok'], 'desetinná tečka a připsaná jednotka platí');
        $this->assertSame('2.5 l', kompas_pdo()->query('SELECT given FROM kompas_answers WHERE id = ' . $r['id'])->fetchColumn());
        $this->assertNull(kompas_pdo()->query('SELECT choice FROM kompas_answers WHERE id = ' . $r['id'])->fetchColumn());

        $run = kompas_run($cid, (int) $run['id']);
        $r = kompas_answer($run, '10/12');
        $this->assertFalse($r['ok'], 'zlomek se má zapsat v základním tvaru');
        $row = kq('SELECT * FROM kompas_answers WHERE id = ?', [$r['id']])->fetch();
        $this->assertSame('10/12', kompas_given_text($r['q'], $row));
        $this->assertSame('5/6', kompas_right_text($r['q']));
        $this->assertSame([$r['q']['id']], kompas_wrong_ids($cid));

        $run = kompas_run($cid, (int) $run['id']);
        $q = kompas_run_question($run);
        $this->assertTrue(kompas_answer($run, kompas_right_input($q))['ok']);
        $run = kompas_run($cid, (int) $run['id']);
        $this->assertNull(kompas_answer($run, 'abc'), 'u výběru se text nezapíše');
        $this->assertNotNull(kompas_answer($run, '3'));
    }

    public function testMiniTestIgnoresHints(): void
    {
        [, $cid] = $this->child();
        $run = kompas_run($cid, (int) kompas_run_start($cid, 'test', fn(array $a) => $a));
        kompas_answer($run, kompas_right_input(kompas_run_question($run)), true);
        $this->assertSame(0, (int) kompas_pdo()->query('SELECT hinted FROM kompas_answers')->fetchColumn());
    }

    public function testTrendStreakAndPercent(): void
    {
        $this->assertSame('', kompas_trend([1, 0, 1, 1, 0]));
        $this->assertSame('up', kompas_trend([0, 0, 1, 0, 0, 1, 1, 1, 1, 1]));
        $this->assertSame('down', kompas_trend([1, 1, 1, 1, 1, 0, 0, 1, 0, 0]));
        $this->assertSame('flat', kompas_trend([1, 0, 1, 1, 1, 1, 1, 0, 1, 1]));
        $this->assertSame(3, kompas_streak(['2026-12-01', '2026-12-03', '2026-12-04', '2026-12-05'], '2026-12-05'));
        $this->assertSame(2, kompas_streak(['2026-12-03', '2026-12-04'], '2026-12-05'), 'série, která skončila včera, se ještě počítá');
        $this->assertSame(0, kompas_streak(['2026-12-01'], '2026-12-05'));
        $this->assertNull(kompas_pct(0, 0));
        $this->assertSame(67, kompas_pct(2, 3));
    }

    public function testStatsByTopicWeeklyAndRecommendation(): void
    {
        [, $cid] = $this->child();
        $ins = fn(string $s, string $t, int $ok, string $at, string $reason = '') => kq('INSERT INTO kompas_answers (child_id, qid, subject, topic, ok, reason, mode, at) VALUES (?,?,?,?,?,?,?,?)',
            [$cid, 'x', $s, $t, $ok, $reason, 'm', $at]);
        foreach ([0, 0, 1, 0] as $ok) {
            $ins('M', 'Procenta', $ok, '2026-11-24 17:00:00', $ok ? '' : 'pocty');
        }
        foreach ([1, 1, 1] as $ok) {
            $ins('CJ', 'Pravopis', $ok, '2026-12-01 17:00:00');
        }
        $ins('M', 'Zlomky', 1, '2026-12-03 17:00:00');
        $ins('M', 'Zlomky', 0, '2026-12-04 17:00:00', 'spech');
        $st = kompas_stats($cid, '2026-12-04');
        $this->assertSame([9, 5, 56], [$st['n'], $st['ok'], $st['pct']]);
        $this->assertSame(['n' => 6, 'ok' => 2, 'hinted' => 0], $st['subjects']['M']);
        $this->assertSame('Procenta', $st['topics'][0]['topic'], 'nejslabší téma první');
        $this->assertSame(25, $st['topics'][0]['pct']);
        $this->assertSame(['Procenta'], array_column($st['weak'], 'topic'), 'doporučení jen u témat s aspoň třemi odpověďmi pod 70 %');
        $this->assertSame(['pocty' => 3, 'spech' => 1], $st['reasons']);
        $this->assertSame(2, $st['streak']);
        $this->assertSame(4, $st['days']);
        $this->assertSame(['n' => 5, 'ok' => 4, 'pct' => 80], $st['last7']);
        $this->assertCount(8, $st['weekly']);
        $this->assertSame(['n' => 4, 'ok' => 1], $st['weekly']['2026-11-23']['M']);
        $this->assertSame(['n' => 3, 'ok' => 3], $st['weekly']['2026-11-30']['CJ']);
        $this->assertSame('2026-11-30', array_key_last($st['weekly']));

        $svg = kompas_chart_weekly($st['weekly']);
        $this->assertStringContainsString('<svg class="kc"', $svg);
        $this->assertStringContainsString('kc-s1', $svg);
        $this->assertStringContainsString('kc-s2', $svg);
        $this->assertStringContainsString('ČJ 100 %', $svg, 'popisek přímo u čáry');
        $this->assertStringNotContainsString('style=', $svg, 'zásada CSP nepovoluje vložené styly');
        $this->assertSame('', kompas_chart_weekly(kompas_stats($cid, '2025-01-01')['weekly']), 'bez dat žádný graf');
    }

    public function testFullTestsValidationAndTrend(): void
    {
        [, $cid] = $this->child();
        $today = '2026-12-05';
        $this->assertNotNull(kompas_test_add($cid, '2026-12-06', '30', '30', '', $today), 'datum v budoucnosti');
        $this->assertNotNull(kompas_test_add($cid, '2026-11-01', '51', '30', '', $today));
        $this->assertNotNull(kompas_test_add($cid, '2026-11-01', '', '', '', $today));
        $this->assertNotNull(kompas_test_add($cid, 'neni-datum', '10', '10', '', $today));
        $this->assertNull(kompas_tests_trend(kompas_tests($cid), 70));
        $this->assertNull(kompas_test_add($cid, '2026-10-03', '20', '26', 'první pokus', $today));
        $this->assertNull(kompas_test_add($cid, '2026-11-07', '24', '', '', $today), 'jen jeden předmět se uloží, do trendu celku se nepočítá');
        $this->assertNull(kompas_test_add($cid, '2026-11-14', '25', '29', '', $today));
        $this->assertNull(kompas_test_add($cid, '2026-12-05', '31', '32', '', $today));
        $tests = kompas_tests($cid);
        $this->assertSame([46, null, 54, 63], array_column($tests, 'total'));
        $tr = kompas_tests_trend($tests, 70);
        $this->assertSame([3, 63, 9, 17, 63, 8.5, 7], [$tr['count'], $tr['last'], $tr['prev_diff'], $tr['first_diff'], $tr['best'], $tr['avg_step'], $tr['to_target']]);
        $this->assertSame(0, kompas_tests_trend($tests, 60)['to_target']);
        $svg = kompas_chart_tests($tests, 70);
        $this->assertStringContainsString('cíl 70', $svg);
        $this->assertSame(3, substr_count($svg, '<circle'));
        $this->assertStringNotContainsString('style=', $svg);
        kompas_test_delete($cid, (int) $tests[3]['id']);
        $this->assertSame(54, kompas_tests_trend(kompas_tests($cid), 70)['last']);
    }

    public function testSchoolsExportCountsAndDelete(): void
    {
        [$acc, $cid] = $this->child();
        $this->assertNotNull(kompas_school_add($cid, '', '60', '2026'));
        $this->assertNotNull(kompas_school_add($cid, 'Gymnázium Příkladov', '101', '2026'));
        $this->assertNull(kompas_school_add($cid, 'Gymnázium Příkladov', '72', '2026'));
        $this->assertNull(kompas_school_add($cid, 'SPŠ Příkladov', '48', '2026'));
        $this->assertSame([72, 48], array_map('intval', array_column(kompas_schools($cid), 'limit_pts')));
        kompas_test_add($cid, '2026-11-01', '20', '20');
        $ex = kompas_export($acc);
        $this->assertSame('rodic@example.test', $ex['ucet']['email']);
        $this->assertArrayNotHasKey('pass_hash', $ex['ucet']);
        $this->assertSame('Kuba', $ex['profily'][0]['jmeno']);
        $this->assertCount(2, $ex['profily'][0]['skoly']);
        $c = kompas_counts();
        $this->assertSame([1, 1, 0, 1], [$c['accounts'], $c['children'], $c['answers'], $c['tests']]);
        kompas_account_delete($acc);
        $c = kompas_counts();
        $this->assertSame([0, 0, 0], [$c['accounts'], $c['children'], $c['tests']], 'smazání účtu smaže i profily a výsledky');
        $this->assertSame(0, (int) kompas_pdo()->query('SELECT COUNT(*) FROM kompas_schools')->fetchColumn());
    }

    public function testFormErrorsBelongToFields(): void
    {
        $this->assertSame('email', kompas_error_field('Zadejte platný e-mail.'));
        $this->assertSame('email', kompas_error_field('Účet s tímto e-mailem už existuje – přihlaste se, nebo si nechte poslat odkaz na nové heslo.'));
        $this->assertSame('heslo2', kompas_error_field('Hesla se neshodují.'));
        $this->assertSame('heslo', kompas_error_field('Heslo musí mít alespoň 10 znaků.'));
        $this->assertSame('heslo', kompas_error_field('Toto heslo je příliš snadné uhodnout. Zvolte jiné – nejlépe několik nesouvisejících slov.'));
        $this->assertSame('', kompas_error_field('Odkaz už neplatí. Nechte si poslat nový.'));
        [, $errors] = kompas_register('neni-email', 'kratke', 'jine');
        $by = kompas_errors_by_field($errors);
        $this->assertSame(['email', 'heslo2'], array_keys($by));
        [$attr, $html] = kompas_field_error($by, 'email');
        $this->assertStringContainsString('aria-invalid="true"', $attr);
        $this->assertStringContainsString('aria-describedby="err-email"', $attr);
        $this->assertStringContainsString('id="err-email"', $html);
        $this->assertSame(['', ''], kompas_field_error($by, 'heslo'));
    }

    public function testInterfaceStatesArePresent(): void
    {
        $v = fn(string $f): string => (string) file_get_contents(__DIR__ . '/../../app/views/ext/kompas/' . $f . '.php');
        $js = (string) file_get_contents(__DIR__ . '/../../assets/kompas.js');
        $this->assertStringContainsString('id="k-offline"', $v('layout'), 'hlášení bez připojení na každé stránce');
        $this->assertStringContainsString("addEventListener('offline'", $js);
        $this->assertStringContainsString("send('odevzdat')", $js, 'test se odevzdává na pozadí – při výpadku sítě stránka s odpověďmi zůstane');
        $this->assertStringContainsString('setTimeout(submitNow, 5000)', $js, 'neúspěšné odevzdání se zkouší znovu');
        $this->assertStringContainsString('beforeunload', $js);
        $this->assertStringContainsString('id="kx-note"', $v('exam'));
        $this->assertStringContainsString('data-busy', $js, 'druhé odeslání téhož formuláře se ignoruje');
        $this->assertStringContainsString('err-uloha', $v('official'), 'chyba u konkrétní úlohy');
        $this->assertStringContainsString("\$_POST['b'][\$i + 1]", $v('official'), 'zapsané body po chybě zůstanou');
        $this->assertStringContainsString('Začínáme', $v('home'), 'prázdný stav úvodní stránky');
    }

    public function testNoRealNamesInRepository(): void
    {
        // Podklad pro Kompas obsahoval jméno dítěte a jeho výsledky – do repozitáře nepatří.
        foreach (['app/ext/kompas_lib.php', 'app/ext/kompas_ulohy.php', 'app/ext/site_kompas.php', 'app/views/ext/kompas/layout.php', 'app/views/ext/kompas/home.php'] as $f) {
            $this->assertDoesNotMatchRegularExpression('/Jend|Jenda/u', (string) file_get_contents(__DIR__ . '/../../' . $f), $f);
        }
    }
}
