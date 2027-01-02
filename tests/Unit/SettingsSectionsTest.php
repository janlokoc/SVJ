<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nastavení webu po záložkách (12/2026): každá část je vlastní formulář a ukládá jen svoje pole
 * (app/house_settings_lib.php, stejný vzor jako konzole). Žádné pole nesmělo zmizet ani se zdvojit a uložení jedné
 * části nesmí změnit jinou – hlavně zaškrtávátka, která v odeslaném formuláři jiné části chybějí.
 */
final class SettingsSectionsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Pole formuláře před rozdělením (12/2026) – každé právě jednou; site_style a site_glass zanikly s novým vzhledem. „sekce“ je skryté pole, které vypisuje house_set_form_open(). */
    private const FIELDS = ['account', 'address', 'ai_assistant_data', 'ai_docread', 'ai_enabled', 'ai_house_context', 'ai_model', 'ai_resident_cap', 'ai_residents',
        'ai_translate', 'forum_note', 'ico', 'intro', 'invite_by_tenants', 'invite_days', 'invite_enabled', 'invite_kind', 'invite_max', 'logo',
        'logo_remove', 'mail_from', 'mail_from_name', 'mail_reply_to', 'mail_tracking', 'meeting_negative', 'meeting_negative_ref', 'powered_hide', 'privacy_text', 'quorum_percent',
        'site_accent', 'site_entrances', 'site_festive', 'site_full', 'site_lang', 'site_look', 'site_name', 'site_tagline',
        'site_title', 'site_unit_prefix', 'site_url', 'webmaster_email'];

    /** Části bez AI (testy běží bez AI) v pořadí na stránce. */
    private const PARTS = ['nazev', 'udaje', 'jednotky', 'vzhled', 'menu', 'pozvanky', 'emaily', 'shromazdeni', 'gdpr'];

    private array $snapshot = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshot = all('SELECT `key`, value FROM settings');
    }

    protected function tearDown(): void
    {
        q('DELETE FROM settings');
        foreach ($this->snapshot as $r) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$r['key'], $r['value']]);
        }
        setting('__reset');
        parent::tearDown();
    }

    private static function source(): string
    {
        return (string) file_get_contents(self::ROOT . '/app/views/admin/settings.php');
    }

    private function page(string $open = ''): string
    {
        $this->loginAs('admin');
        ob_start();
        require self::ROOT . '/app/views/admin/settings.php';
        return (string) ob_get_clean();
    }

    /** HTML formuláře jedné části (od <form … id="část"> po </form>). */
    private static function form(string $html, string $part): string
    {
        $a = (int) strrpos(substr($html, 0, (int) strpos($html, ' id="' . $part . '" data-find=')), '<form ');
        return substr($html, $a, (int) strpos($html, '</form>', $a) - $a);
    }

    private static function set(array $values): void
    {
        foreach ($values as $k => $v) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $v]);
        }
        setting('__reset');
    }

    /** Všechny zaškrtávátka zapnutá a texty vyplněné – aby šlo poznat, že je uložení jiné části nevynulovalo. */
    private static function filled(): array
    {
        $v = ['site_festive' => '1', 'mail_tracking' => '1', 'invite_enabled' => '1', 'invite_by_tenants' => '1',
            'meeting_negative' => '1', 'meeting_negative_ref' => 'čl. VII odst. 5', 'powered_hide' => '1', 'quorum_percent' => '60',
            'site_name' => 'SVJ Zkouška', 'site_title' => 'Zkouška', 'mail_from' => 'vybor@zkouska.cz', 'mail_reply_to' => 'odpovedi@zkouska.cz',
            'address' => 'Zkušební 1, Brno', 'ico' => '12345678', 'privacy_text' => '## Zkušební text', 'invite_max' => '7', 'invite_days' => '21',
            'site_unit_prefix' => '9', 'site_entrances' => 'A,B', 'hidden_features' => 'diskuze', 'site_lang' => 'en', 'site_url' => 'https://www.zkouska.cz'];
        self::set($v);
        return $v;
    }

    private static function current(array $keys): array
    {
        setting('__reset');
        return array_combine($keys, array_map(fn($k) => setting($k), $keys));
    }

    public function testEveryFormerFieldIsStillThereExactlyOnce(): void
    {
        $src = self::source();
        preg_match_all('/name="([a-z_]+)"/', $src, $m);
        $names = $m[1];
        sort($names);
        $this->assertSame(self::FIELDS, $names, 'žádné pole nepřibylo, nezmizelo ani se nezdvojilo');
        $this->assertSame(2, substr_count($src, 'name="features[]"'), 'zaškrtávátko a skryté pole pro asistenta bez AI');
        $this->assertSame(1, substr_count($src, 'name="ext_menu[]"'));
        $this->assertStringNotContainsString('<form ', $src, 'formuláře částí vypisuje house_set_form_open()');
        foreach (array_keys(HOUSE_SETTINGS_PARTS) as $part) {
            $this->assertSame(1, substr_count($src, "house_set_form_open('" . $part . "'"), $part);
            $this->assertSame(1, substr_count($src, "house_set_form_close('" . $part . "', \$saved)"), $part);
        }
        // Každý ukládaný klíč patří právě jedné části.
        $keys = [];
        foreach (HOUSE_SETTINGS_PARTS as [$tab, , $desc, $pk]) {
            $this->assertArrayHasKey($tab, HOUSE_SETTINGS_TABS);
            $this->assertNotSame('', $desc);
            $keys = array_merge($keys, $pk);
        }
        $this->assertSame(count($keys), count(array_unique($keys)), 'klíč ve dvou částech by se ukládal dvakrát');
        $this->assertEqualsCanonicalizing(SETTING_KEYS, $keys);
        $this->assertSame([], array_diff(BOOL_SETTINGS, SETTING_KEYS));
    }

    public function testRenderedPageHasTabsAndEachFieldInItsPartForm(): void
    {
        $html = $this->page();
        $this->assertSame(1, substr_count($html, 'data-set-tabs'));
        preg_match_all('~<a href="#([a-z]+)" data-set-tab="\1">([^<]+)</a>~u', $html, $t);
        $this->assertSame(array_keys(house_settings_tabs()), $t[1]);
        $this->assertNotContains('ai', $t[1], 'testy běží bez AI – záložka se nenabízí');
        $this->assertStringContainsString('data-settings-find hidden', $html, 'hledání se ukáže až s JavaScriptem');
        preg_match_all('~<form method="post"[^>]* class="card form set-part" data-group="([a-z]+)" id="([a-z]+)"~', $html, $f);
        $this->assertSame(self::PARTS, $f[2], 'části v pořadí, každá jako vlastní formulář');
        foreach ($f[2] as $i => $part) {
            $this->assertSame(HOUSE_SETTINGS_PARTS[$part][0], $f[1][$i]);
            $form = self::form($html, $part);
            $this->assertStringContainsString('<input type="hidden" name="sekce" value="' . $part . '">', $form);
            $this->assertStringContainsString(csrf_field(), $form, 'ochrana CSRF v části ' . $part);
            $this->assertSame(1, substr_count($form, '<button class="btn" type="submit"'), 'jedno tlačítko Uložit v části ' . $part);
            foreach (HOUSE_SETTINGS_PARTS[$part][3] as $k) {
                if ($k === 'powered_hide' && !(plan_managed() && plan_edition() !== 'free')) {
                    continue;
                }
                if ($k === 'site_festive' && !festive_period()) {
                    $this->assertStringNotContainsString('name="site_festive"', $form, 'vánoční výzdoba se mimo období nenabízí');
                    continue;
                }
                $this->assertStringContainsString('name="' . $k . '"', $form, $k . ' je ve formuláři části ' . $part);
            }
        }
        $this->assertStringContainsString('name="features[]"', self::form($html, 'menu'));
        $this->assertStringContainsString('enctype="multipart/form-data"', self::form($html, 'vzhled'), 'logo se nahrává v části Vzhled');
        if (!(plan_managed() && !plan_has('sablony'))) {
            $this->assertStringContainsString('name="logo"', self::form($html, 'vzhled'));
        }
        $this->assertStringNotContainsString('name="site_style"', $html, 'šablony zanikly (12/2026)');
        $this->assertStringNotContainsString('name="site_glass"', $html, 'styl Glassy zanikl (12/2026)');
        $this->assertSame(count(LOOKS), substr_count($html, 'name="site_look"'));
        $this->assertSame(count(FEATURES), substr_count($html, 'type="checkbox" name="features[]"'));
        // Modul Inzeráty (vlastní formulář) je v záložce Dům.
        $this->assertStringContainsString('<div class="set-part" data-group="dum"><form method="post" action="' . url('/admin/nastaveni/inzeraty') . '"', $html);
        $this->assertStringContainsString('href="' . url('/admin/data-domu') . '"', $html, 'odkaz na Data domu nahoře zůstal (ověřovací běh nápovědy)');
    }

    public function testSavingOneTabKeepsOtherTabsIncludingCheckboxes(): void
    {
        $this->loginAs('admin');
        $before = self::filled();
        $all = array_keys($before);
        foreach (self::PARTS as $part) {
            // Odeslaný formulář části: jen její pole; zaškrtávátka nezaškrtnutá (v POST chybějí).
            $own = array_values(array_intersect($all, HOUSE_SETTINGS_PARTS[$part][3]));
            $post = ['sekce' => $part];
            foreach ($own as $k) {
                if (!in_array($k, BOOL_SETTINGS, true)) {
                    $post[$k] = $before[$k];
                }
            }
            if ($part === 'menu') {
                $post['features'] = array_values(array_diff(array_keys(FEATURES), ['diskuze']));
            }
            $r = house_settings_save($post, [], house_settings_post_part($post));
            $this->assertSame([], $r['errors'], $part);
            $others = array_values(array_diff($all, $own, $part === 'menu' ? ['hidden_features'] : []));
            $this->assertSame(array_intersect_key($before, array_flip($others)), self::current($others), 'uložení části ' . $part . ' nezměnilo ostatní');
            foreach ($own as $k) {
                if (in_array($k, BOOL_SETTINGS, true)) {
                    $keeps = $k === 'site_festive' && !festive_period();   // mimo Vánoce volba ve formuláři není a zůstává uložená
                    $this->assertSame($keeps ? $before[$k] : '0', setting($k), $k . ': nezaškrtnuté v ukládané části se vypne');
                }
            }
            self::filled();   // další část zase od plného stavu
        }
    }

    public function testCheckboxesAreSavedInTheirOwnPart(): void
    {
        $this->loginAs('admin');
        $festive = festive_period() ? '1' : '0';   // mimo Vánoce se volba neukládá
        self::set(['site_festive' => '0', 'mail_tracking' => '0', 'invite_enabled' => '0']);
        house_settings_save(['sekce' => 'vzhled', 'site_look' => 'les', 'site_festive' => '1', 'site_lang' => 'cs'], [], 'vzhled');
        $this->assertSame(['site_festive' => $festive, 'mail_tracking' => '0', 'invite_enabled' => '0'], self::current(['site_festive', 'mail_tracking', 'invite_enabled']));
        house_settings_save(['sekce' => 'emaily', 'mail_from' => 'a@b.cz', 'mail_tracking' => 'on'], [], 'emaily');
        $this->assertSame(['site_festive' => $festive, 'mail_tracking' => '1', 'invite_enabled' => '0'], self::current(['site_festive', 'mail_tracking', 'invite_enabled']));
        $this->assertSame('a@b.cz', setting('mail_from'));
    }

    public function testInvalidInputIsStillRejectedAndNothingSaved(): void
    {
        $this->loginAs('admin');
        $before = self::filled();
        $cases = [
            ['udaje', ['site_url' => 'www.bez-https.cz', 'address' => 'Jiná 2'], 'Adresa webu musí začínat https://'],
            ['emaily', ['mail_from' => 'neni-email', 'mail_from_name' => 'Jiné'], 'Adresa odesílatele e-mailů nemá správný tvar.'],
            ['emaily', ['mail_from' => 'ok@ok.cz', 'mail_reply_to' => 'spatne@'], 'Adresa pro odpovědi na e-maily nemá správný tvar.'],
            ['nazev', ['site_name' => '', 'site_title' => 'Jiný'], 'Název společenství a krátký název na web nesmí být prázdné.'],
            ['vzhled', ['site_look' => 'les'], 'Logo musí být obrázek PNG nebo JPG do 1 MB.'],
        ];
        foreach ($cases as [$part, $post, $msg]) {
            $files = $part === 'vzhled' ? ['logo' => ['name' => 'logo.exe', 'size' => 10, 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/nonexistent']] : [];
            if ($part === 'vzhled' && plan_managed() && !plan_has('sablony')) {
                continue;   // edice bez vlastního loga soubor vůbec nebere
            }
            $r = house_settings_save(['sekce' => $part] + $post, $files, $part);
            $this->assertCount(1, $r['errors'], $part);
            $this->assertStringContainsString($msg, $r['errors'][0]);
            $this->assertStringContainsString('Nastavení nebylo uloženo.', $r['errors'][0]);
            $this->assertSame($before, self::current(array_keys($before)), 'po chybě v části ' . $part . ' se nic nezměnilo');
        }
        // Chybné pole jiné části (podvržené do POST) se v ukládané části nekontroluje ani neuloží.
        $r = house_settings_save(['sekce' => 'nazev', 'site_name' => 'SVJ Nové', 'site_title' => 'Nové', 'mail_from' => 'neni-email'], [], 'nazev');
        $this->assertSame([], $r['errors']);
        $this->assertSame('SVJ Nové', setting('site_name'));
        $this->assertSame('vybor@zkouska.cz', setting('mail_from'));
        // Neznámá část: nic se neuloží.
        foreach (['', 'xyz', 'ai'] as $bad) {
            $r = house_settings_save(['sekce' => $bad, 'site_festive' => '0'], [], house_settings_post_part(['sekce' => $bad]));
            $this->assertSame(['Neznámá část nastavení – nic se neuložilo.'], $r['errors'], $bad);
        }
        $this->assertSame('1', setting('site_festive'));
    }

    public function testRulesKeptQuorumAndNegativeVoting(): void
    {
        $this->loginAs('admin');
        self::filled();
        $r = house_settings_save(['sekce' => 'shromazdeni', 'quorum_percent' => '30', 'meeting_negative' => '1', 'meeting_negative_ref' => ' '], [], 'shromazdeni');
        $this->assertSame([], $r['errors']);
        $this->assertSame('50', setting('quorum_percent'), 'stanovy hranici snížit nesmí');
        $this->assertSame('0', setting('meeting_negative'), 'negativní hlasování jen s článkem stanov');
        $this->assertStringContainsString('jsme nezapnuli', $r['notes'][0]);
        $this->assertSame('1', setting('site_festive'));
    }

    public function testFormerSingleFormStillSavesEverything(): void
    {
        $this->loginAs('admin');
        self::filled();
        $post = ['sekce' => 'nazev', 'site_name' => 'SVJ Celé', 'site_title' => 'Celé', 'privacy_text' => '## Nový', 'mail_from' => 'novy@celé.cz', 'quorum_percent' => '55', 'site_festive' => '1'];
        $post['mail_from'] = 'novy@cele.cz';
        $this->assertNull(house_settings_post_part($post), 'stará otevřená stránka poslala celý formulář');
        $this->assertSame('nazev', house_settings_post_part(['sekce' => 'nazev', 'site_name' => 'x']));
        $r = house_settings_save($post, [], null);
        $this->assertSame([], $r['errors']);
        $this->assertSame(['SVJ Celé', '## Nový', 'novy@cele.cz', '55', '1', '0'], array_values(self::current(['site_name', 'privacy_text', 'mail_from', 'quorum_percent', 'site_festive', 'mail_tracking'])));
    }

    public function testOpenTabFromAddressAndSaveReturnsToThePart(): void
    {
        $this->assertSame('vzhled', house_settings_open('vzhled'));
        $this->assertSame('obyvatele', house_settings_open('obyvatele'));
        $this->assertSame('pozvanky', house_settings_open('pozvanky'));
        $this->assertSame('', house_settings_open('neco"onload'));
        $this->assertSame('', house_settings_open('ai'), 'bez AI záložka není');
        $this->loginAs('admin');
        $open = 'emaily';
        ob_start();
        require self::ROOT . '/app/views/admin/settings.php';
        $this->assertStringContainsString('data-set-tabs aria-label="Části nastavení" data-set-open="emaily"', (string) ob_get_clean());
        $this->assertSame('/admin/nastaveni#emaily', settings_return_path('emaily'));
        foreach (['', 'x', 'Emaily', 'emaily"onload', '../konzole', 'a b', str_repeat('a', 21)] as $bad) {
            $this->assertSame('/admin/nastaveni', settings_return_path($bad), $bad);
        }
        $r = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        $this->assertStringContainsString("house_settings_open(is_string(\$_GET['cast'] ?? null) ? \$_GET['cast'] : '')", $r);
        $this->assertStringContainsString('$r = house_settings_save($_POST, $_FILES, $part);', $r);
        $this->assertSame(2, substr_count(substr($r, (int) strpos($r, "\$route('POST', '/admin/nastaveni', function () {"), 1200), 'redirect($back);'), 'po uložení i po chybě zpět k části');
    }

    public function testSavedNoteAppearsAtThePartButton(): void
    {
        $_SESSION['settings_saved'] = 'emaily';
        $html = $this->page();
        $this->assertSame(1, substr_count($html, '<span class="saved-note">Uloženo</span>'));
        $this->assertStringContainsString('aria-label="Uložit nastavení – Rozesílání e-mailů">Uložit nastavení</button><span class="saved-note">Uloženo</span>', $html);
        $this->assertArrayNotHasKey('settings_saved', $_SESSION);
    }

    public function testTabsAndFilterAreProgressiveEnhancementWithoutInlineCode(): void
    {
        $src = self::source();
        $this->assertStringNotContainsString('<style', $src);
        $this->assertStringNotContainsString('<script', $src);
        $this->assertStringNotContainsString(' style="', $src);
        $js = (string) file_get_contents(self::ROOT . '/assets/app.js');
        $this->assertStringContainsString("document.querySelector('[data-settings-find]')", $js);
        $this->assertStringContainsString("const parts = [...document.querySelectorAll('.set-part')];", $js, 'hledá ve všech záložkách');
        $this->assertStringContainsString("const tabs = document.querySelector('[data-set-tabs]');", $js, 'záložky stejným skriptem jako konzole');
        $css = (string) file_get_contents(self::ROOT . '/assets/style.css');
        $this->assertStringContainsString('.set-part[hidden] { display: none !important; }', $css);
        $this->assertStringContainsString('.set-tabs.is-searching a[aria-current]', $css);
    }
}
