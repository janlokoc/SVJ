<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Veřejné stránky webu služby bez cookie relace a s krátkou mezipamětí (návrh #56): session_lazy_ok, public_cache_ok,
 * session_boot a csrf_field_deferred v app/lib.php. Stránky s formulářem, přihlášení, registrace, konzole a weby domů
 * se chovají jako dřív.
 */
final class VerejneBezRelaceTest extends TestCase
{
    /** Kdy relaci nezakládat: [web služby, metoda, cesta, cookie relace v požadavku, parametry, očekávání, popis]. */
    public static function lazyCases(): array
    {
        return [
            [true, 'GET', '/', false, '', true, 'úvod bez cookie'],
            [true, 'GET', '/cenik', false, '', true, 'ceník bez cookie'],
            [true, 'HEAD', '/stav', false, '', true, 'HEAD jako GET'],
            [true, 'GET', '/funkce/vybor', false, '', true, 'podstránka funkcí'],
            [true, 'GET', '/pruvodce/shromazdeni-per-rollam', false, '', true, 'článek průvodce'],
            [true, 'GET', '/novinky', false, '', true, 'novinky'],
            [true, 'GET', '/podminky', false, '', true, 'právní stránka'],
            [true, 'GET', '/cenik', true, '', false, 's cookie relace jako dřív'],
            [true, 'POST', '/cenik', false, '', false, 'POST jako dřív'],
            [true, 'PUT', '/', false, '', false, 'jiná metoda jako dřív'],
            [true, 'GET', '/cenik', false, 'utm_source=x', false, 'označený odkaz si relaci ukládá'],
            [true, 'GET', '/', false, 'ref=abc', false, 'doporučení si relaci ukládá'],
            [false, 'GET', '/', false, '', false, 'web domu jako dřív'],
            [false, 'GET', '/cenik', false, '', false, 'web domu jako dřív (stejná cesta)'],
            [true, 'GET', '/prihlaseni', false, '', false, 'přihlášení'],
            [true, 'GET', '/registrace', false, '', false, 'registrace'],
            [true, 'GET', '/registrace/spravce', false, '', false, 'registrace, krok 2'],
            [true, 'GET', '/registrace/nahled', false, '', false, 'náhled domu podle IČO'],
            [true, 'GET', '/hlaseni', false, '', false, 'hlášení chyby'],
            [true, 'GET', '/hlaseni/token', false, '', false, 'token pro okno hlášení'],
            [true, 'GET', '/funkce', false, '', false, 'přehled funkcí má formulář napojení'],
            [true, 'GET', '/pro-spravce', false, '', false, 'stránka pro správce má formulář napojení'],
            [true, 'GET', '/pro-spravce/ucet', false, '', false, 'žádost o partnerský účet'],
            [true, 'GET', '/sprava', false, '', false, 'konzole'],
            [true, 'GET', '/sprava/prihlaseni', false, '', false, 'konzole – přihlášení'],
            [true, 'GET', '/partner/prihlaseni', false, '', false, 'partnerský portál'],
            [true, 'GET', '/vzhled/tmavy', false, '', false, 'přepnutí vzhledu'],
            [true, 'GET', '/pripravujeme/sms', false, '', false, 'zvažovaná funkce má formulář'],
            [true, 'GET', '/kompas', false, '', false, 'vedlejší projekt'],
            [true, 'GET', '/api', false, '', false, 'API'],
            [true, 'GET', '/sitemap.xml', false, '', false, 'soubory'],
            [true, 'GET', '/cron/abcdefghijklmnop', false, '', false, 'cron'],
            [true, 'GET', '/neexistuje', false, '', false, 'neznámá adresa'],
            [true, 'GET', '/funkce/Vybor', false, '', false, 'jen malá písmena'],
            [true, 'GET', '/pruvodce/a/b', false, '', false, 'jen jedna úroveň'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lazyCases')]
    public function testWhenSessionIsNotStarted(bool $platform, string $method, string $path, bool $cookie, string $query, bool $expected, string $what): void
    {
        $this->assertSame($expected, session_lazy_ok($platform, $method, $path, $cookie, $query), $what);
    }

    /** Kdy smí odpověď do mezipaměti: [relace vznikla, stav, cookies požadavku, parametry, hlavičky odpovědi, očekávání, popis]. */
    public static function cacheCases(): array
    {
        $html = ['X-Frame-Options: DENY', 'Content-Type: text/html; charset=utf-8'];
        return [
            [false, 200, [], '', $html, true, 'bez relace, 200, bez cookie'],
            [false, 200, [], '', [], true, 'bez výslovného typu obsahu (výchozí HTML)'],
            [true, 200, [], '', $html, false, 'relace vznikla při vykreslení (formulář)'],
            [false, 404, [], '', $html, false, 'stránka nenalezena'],
            [false, 303, [], '', $html, false, 'přesměrování'],
            [false, 500, [], '', $html, false, 'chyba'],
            [false, 200, ['svj_theme' => 'dark'], '', $html, false, 'tmavý vzhled mění HTML'],
            [false, 200, ['svj_festive' => 'off'], '', $html, false, 'vypnuté ozdoby mění HTML'],
            [false, 200, ['svj_snow' => 'low'], '', $html, false, 'sníh mění HTML'],
            [false, 200, ['svj_lights' => 'off'], '', $html, false, 'světýlka mění HTML'],
            [false, 200, ['jina' => '1'], '', $html, false, 'neznámá cookie: raději ne'],
            [false, 200, [], 'z=newsletter', $html, false, 'parametry v adrese'],
            [false, 200, [], '', [...$html, 'Set-Cookie: svj_theme=dark; path=/'], false, 'odpověď nastavuje cookie'],
            [false, 200, [], '', ['content-type: application/json; charset=utf-8'], false, 'jen stránky HTML'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cacheCases')]
    public function testWhenResponseMayBeCached(bool $session, int $status, array $cookies, string $query, array $headers, bool $expected, string $what): void
    {
        $this->assertSame($expected, public_cache_ok($session, $status, $cookies, $query, $headers), $what);
    }

    /** Seznam je výslovný a jen z veřejného webu služby; každá stránka seznamu se opravdu obsluhuje. */
    public function testListIsExplicitAndServed(): void
    {
        $root = dirname(__DIR__, 2);
        $src = file_get_contents($root . '/app/platform_site.php');
        foreach (glob($root . '/app/ext/site_*.php') as $f) {
            $src .= file_get_contents($f);
        }
        foreach (SESSION_FREE_PAGES as $p) {
            $this->assertTrue(session_free_page($p));
            $this->assertMatchesRegularExpression('~^/[a-z/-]*$~', $p);
            if ($p !== '/') {
                $this->assertStringContainsString("'" . $p . "'", $src, "$p má obsluhu na webu služby");
            }
        }
        foreach (['/prihlaseni', '/registrace', '/hlaseni', '/zajem', '/napojeni', '/funkce', '/pro-spravce', '/sprava', '/partner', '/admin', '/vstup', '/muj-ucet', '/kompas'] as $p) {
            $this->assertFalse(session_free_page($p), $p);
        }
        // Pohledy stránek ze seznamu neobsahují formulář s tokenem ani údaje z relace (jinak by relace vznikla stejně a mezipaměť by nebyla).
        foreach (['platform/landing', 'platform/pricing', 'platform/text', 'platform/video', 'ext/stav/page', 'ext/novinky/list', 'ext/oblasti/area', 'ext/oblasti/about',
            'ext/oblasti/why', 'ext/oblasti/duties', 'ext/pruvodce/index', 'ext/pruvodce/article', 'ext/moda/security', 'ext/pristupnost/page', 'ext/pricing/ai',
            'ext/pricing/consumption', 'ext/kalkulacka/vytah', 'ext/pricing/compare', 'ext/pricing/referral', 'ext/pricing/program', 'platform/aplikace'] as $v) {
            $view = (string) file_get_contents($root . '/app/views/' . $v . '.php');
            $this->assertStringNotContainsString('csrf_', $view, $v);
            $this->assertStringNotContainsString('$_SESSION', $view, $v);
            $this->assertStringNotContainsString('method="post"', $view, $v);
        }
    }

    /** Okno hlášení v patičce: na stránce bez relace prázdný token s adresou, kde si ho skript vyžádá; jinde token hned. */
    public function testReportDialogTokenIsDeferredOnlyWithoutSession(): void
    {
        $this->assertStringContainsString('value="' . csrf_token() . '"', csrf_field_deferred(), 's relací se nic nemění');
        $before = $_SESSION;
        try {
            $GLOBALS['SESSION_LAZY'] = true;
            $html = csrf_field_deferred();
        } finally {
            unset($GLOBALS['SESSION_LAZY']);
        }
        $this->assertStringContainsString('name="_csrf" value=""', $html);
        $this->assertStringContainsString('data-csrf-url="' . e(url('/hlaseni/token')) . '"', $html);
        $this->assertSame($before, $_SESSION, 'odložený token do relace nic nezapisuje');
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('!empty($inDialog) ? csrf_field_deferred() : csrf_field()', (string) file_get_contents($root . '/app/views/reports/_form.php'),
            'odložený token jen v okně; stránka /hlaseni má token hned');
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString("\$PATH === '/hlaseni/token'", $site);
        $this->assertStringContainsString("echo json_encode(['token' => csrf_token()]);", $site);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString('[name=_csrf][data-csrf-url]', $js);
        $this->assertStringContainsString('await shrinkDone; await needToken();', $js, 'token se doplní před odesláním');
    }

    /** Ochrana formulářů se nemění: POST se kontroluje před obsluhou, veřejné formuláře token vykreslují. */
    public function testPublicFormsKeepCsrf(): void
    {
        $root = dirname(__DIR__, 2);
        $index = (string) file_get_contents($root . '/index.php');
        $this->assertMatchesRegularExpression('~if \(\$METHOD === \'POST\' && \$PATH !== \'/sso/callback/apple\'\) \{[^}]*check_csrf\(\);\s*\}\s*\$GLOBALS\[\'IS_PLATFORM\'\] = true;\s*require __DIR__ \. \'/app/platform\.php\';~', $index);
        $this->assertStringContainsString("if (\$METHOD === 'POST' && !\$machinePath && \$PATH !== '/sso/callback/apple' && \$PATH !== '/push/aplikace/odebrat') {   // odebrání telefonu ověřuje jeho token (routes_apns.php)\n    check_csrf();", $index);
        $this->assertLessThan(strpos($index, "require __DIR__ . '/app/platform.php'"), strpos($index, 'session_lazy_ok('), 'o relaci se rozhoduje před obsluhou');
        foreach (['platform/login_sites', 'platform/signup', 'platform/partner_request', 'platform/_integrations', 'platform/_feature', 'reports/_form'] as $v) {
            $this->assertStringContainsString('csrf_field', (string) file_get_contents($root . '/app/views/' . $v . '.php'), $v);
        }
        $lib = (string) file_get_contents($root . '/app/lib.php');
        $this->assertStringContainsString("if (!isset(\$_COOKIE[session_name()])) {\n        return false;", $lib, 'form_from_own_site dál vyžaduje cookie relace');
    }

    /**
     * Stránka, která začala bez relace, ji při vykreslení formuláře nebo zápisu hlášky založí (hlavičky ještě neodešly),
     * a odeslaný formulář pak projde kontrolou. Běží v samostatném procesu – v PHPUnit už výstup odešel.
     */
    public function testLazySessionStartsOnFirstUse(): void
    {
        $dir = sys_get_temp_dir() . '/svj-lazy-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $script = $dir . '/run.php';
        file_put_contents($script, '<?php
ob_start();
require ' . var_export(dirname(__DIR__, 2) . '/app/lib.php', true) . ';
ini_set("session.use_strict_mode", "1");
session_save_path(' . var_export($dir, true) . ');
session_name("svj_session");
$out = [];
$GLOBALS["SESSION_OWNER"] = "#platform";
$_SESSION = [];
$GLOBALS["SESSION_LAZY"] = true;
$out["before"] = session_status() === PHP_SESSION_ACTIVE;
$_SESSION["signup_offer"] = "spotreba";               // zápis bez relace se nesmí ztratit
$out["flash_read"] = flash();                           // čtení relaci nezakládá
$out["after_read"] = session_status() === PHP_SESSION_ACTIVE;
$field = csrf_field();                                  // formulář na stránce: relace vznikne
$out["after_field"] = session_status() === PHP_SESSION_ACTIVE;
$out["lazy_flag"] = !empty($GLOBALS["SESSION_LAZY"]);
$out["owner"] = $_SESSION["t"] ?? null;
$out["kept"] = $_SESSION["signup_offer"] ?? null;
$out["token_in_field"] = str_contains($field, (string) ($_SESSION["csrf"] ?? "x"));
// Odeslání téhož formuláře: token sedí a cookie relace přišla z vlastního webu.
$_SERVER["REQUEST_METHOD"] = "POST";
$_POST = ["_csrf" => $_SESSION["csrf"]];
$_COOKIE[session_name()] = session_id();
$_SERVER["HTTP_SEC_FETCH_SITE"] = "same-origin";
check_csrf();                                           // při neshodě by skončil stránkou „Formulář vypršel“
$out["csrf_ok"] = true;
$out["own_site"] = form_from_own_site();
unset($_COOKIE[session_name()]);
$out["own_site_without_cookie"] = form_from_own_site();
session_write_close();
// Druhý požadavek bez relace: zápis hlášky ji založí také.
$_SESSION = [];
$GLOBALS["SESSION_LAZY"] = true;
session_id("");
flash("Uloženo.");
$out["flash_started"] = session_status() === PHP_SESSION_ACTIVE;
$out["flash"] = $_SESSION["flash"]["msg"] ?? null;
// Pojistka na konci požadavku: zápis do $_SESSION bez relace ji založí dodatečně.
session_write_close();
$_SESSION = ["feature_notified" => ["sms"]];
$GLOBALS["SESSION_LAZY"] = true;
session_id("");
session_lazy_finish();
$out["finish_started"] = session_status() === PHP_SESSION_ACTIVE;
$out["finish_kept"] = $_SESSION["feature_notified"] ?? null;
ob_end_clean();
echo json_encode($out);
');
        $outLines = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $outLines, $rc);
        exec('rm -rf ' . escapeshellarg($dir));
        $o = json_decode(implode("\n", $outLines), true);
        $this->assertSame(0, $rc, implode("\n", $outLines));
        $this->assertIsArray($o, implode("\n", $outLines));
        $this->assertFalse($o['before']);
        $this->assertNull($o['flash_read']);
        $this->assertFalse($o['after_read'], 'čtení hlášky relaci nezakládá');
        $this->assertTrue($o['after_field'], 'formulář relaci založí');
        $this->assertFalse($o['lazy_flag']);
        $this->assertSame('#platform', $o['owner'], 'relace patří webu, na kterém vznikla');
        $this->assertSame('spotreba', $o['kept']);
        $this->assertTrue($o['token_in_field']);
        $this->assertTrue($o['csrf_ok']);
        $this->assertTrue($o['own_site']);
        $this->assertFalse($o['own_site_without_cookie']);
        $this->assertTrue($o['flash_started']);
        $this->assertSame('Uloženo.', $o['flash']);
        $this->assertTrue($o['finish_started']);
        $this->assertSame(['sms'], $o['finish_kept']);
    }

    /** Úkol pro provozovatele: záznam CAA v DNS, potvrzuje se tlačítkem Hotovo. */
    public function testCaaTaskForOperator(): void
    {
        $items = operator_todo();
        $this->assertArrayHasKey('dns-caa', $items);
        $this->assertTrue($items['dns-caa']['manual']);
        $this->assertFalse($items['dns-caa']['ready']);
        $this->assertGreaterThanOrEqual(5, count($items['dns-caa']['steps']));
        $this->assertStringContainsString('0 issue', implode(' ', $items['dns-caa']['steps']));
        $this->assertNotSame('', $items['dns-caa']['added']);
    }

    /** Hosting přidává k odpovědi bez hlavičky Expires vlastní mezipaměť na 2 hodiny: web proto Expires posílá vždy sám. */
    public function testOwnExpiresIsAlwaysSent(): void
    {
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/lib.php');
        $fn = substr($lib, (int) strpos($lib, 'function session_lazy_finish'), 2600);
        $this->assertSame(2, substr_count($fn, "header('Expires: "), 'Expires u mezipaměti i u no-store');
        $this->assertStringContainsString("'Cache-Control: private, max-age=' . PUBLIC_CACHE_SECONDS", $fn);
        $this->assertStringContainsString('time() + PUBLIC_CACHE_SECONDS', $fn);
    }
}
