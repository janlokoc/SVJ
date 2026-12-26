<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Konzole: Nastavení služby (Provoz) a Ceník a edice (Obchod a peníze), rozdělené 12/2026 z jedné dlouhé stránky.
 * Každá část je vlastní formulář s tlačítkem Uložit a ukládá jen svoje klíče (app/console_settings_lib.php).
 * Hlídá: žádné nastavení nezmizelo ani nezměnilo klíč, každé jde uložit a projeví se, uložení jedné části nemění jiné
 * (zaškrtávátka!), záložky a kotvy sedí, staré odkazy na ceny vedou na novou stránku.
 */
final class ConsoleSettingsTabsTest extends TestCase
{
    /** Každý klíč PLATFORM_DEFAULTS je právě v jedné části, nebo výslovně jinde (CONSOLE_SETTINGS_ELSEWHERE). */
    public function testEverySettingHasExactlyOnePlace(): void
    {
        $seen = [];
        foreach (CONSOLE_SETTINGS_PARTS as $part => [$page, $tab, $name, $keys, $checks, $where]) {
            $this->assertArrayHasKey($tab, CONSOLE_SETTINGS_TABS[$page], $part . ': záložka existuje');
            $this->assertNotSame('', $name);
            $this->assertSame([], array_diff($checks, $keys), $part . ': zaškrtávátka jsou klíče části');
            if ($page === 'cenik') {
                $this->assertNotSame('', $where, $part . ': u cen je uvedeno, kde se zobrazují');
            }
            foreach ($keys as $k) {
                $this->assertArrayHasKey($k, PLATFORM_DEFAULTS, $part . ': ' . $k . ' je stávající klíč');
                $this->assertArrayNotHasKey($k, $seen, $k . ' je ve dvou částech (' . ($seen[$k] ?? '') . ', ' . $part . ')');
                $seen[$k] = $part;
            }
        }
        foreach (array_keys(PLATFORM_DEFAULTS) as $k) {
            $this->assertTrue(isset($seen[$k]) xor isset(CONSOLE_SETTINGS_ELSEWHERE[$k]), $k . ': právě v jedné části, nebo v seznamu „jinde“');
        }
        foreach (array_keys(CONSOLE_SETTINGS_ELSEWHERE) as $k) {
            $this->assertArrayHasKey($k, PLATFORM_DEFAULTS, $k);
        }
        foreach (CONSOLE_SETTINGS_TABS as $page => $tabs) {
            foreach (array_keys($tabs) as $tab) {
                if (isset(CONSOLE_SETTINGS_PARTS[$tab])) {
                    $this->assertSame($page, CONSOLE_SETTINGS_PARTS[$tab][0], 'záložka ' . $tab . ' a stejnojmenná část jsou na stejné stránce');
                }
            }
        }
        foreach (CONSOLE_SETTINGS_MOVED as $old => $part) {
            $this->assertSame('cenik', CONSOLE_SETTINGS_PARTS[$part][0], '#' . $old . ' vede na Ceník a edice');
        }
    }

    /** Vykreslené stránky: každé pole je ve formuláři své části, každá záložka má obsah, kotvy existují. */
    public function testRenderedPagesHaveFormPerPart(): void
    {
        $root = dirname(__DIR__, 2);
        $v = [];
        foreach (array_keys(PLATFORM_DEFAULTS) as $k) {
            $v[$k] = pset($k);
        }
        $errors = [];
        $openPart = '';
        $post = [];
        foreach (['nastaveni' => 'settings', 'cenik' => 'pricing_settings'] as $page => $view) {
            ob_start();
            require $root . '/app/views/platform/' . $view . '.php';
            $html = (string) ob_get_clean();
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8">' . $html);
            $xp = new \DOMXPath($dom);
            $tabs = [];
            foreach ($xp->query('//*[@data-set-tabs]//a[@data-set-tab]') as $a) {
                $tabs[] = $a->getAttribute('data-set-tab');
            }
            $this->assertSame(array_keys(CONSOLE_SETTINGS_TABS[$page]), $tabs, $page . ': záložky na stránce');
            $groups = [];
            foreach ($xp->query('//*[contains(concat(" ", @class, " "), " set-part ")]') as $el) {
                $groups[] = $el->getAttribute('data-group');
            }
            $this->assertSame([], array_diff($tabs, $groups), $page . ': prázdná záložka');
            $this->assertSame([], array_diff($groups, $tabs), $page . ': část bez záložky');
            foreach (console_settings_parts($page) as $part => [, $tab, , $keys]) {
                $form = $xp->query('//form[@id="' . $part . '"]');
                $this->assertSame(1, $form->length, $page . ': formulář části ' . $part);
                $form = $form->item(0);
                $this->assertSame($tab, $form->getAttribute('data-group'));
                $this->assertSame('post', $form->getAttribute('method'));
                $this->assertSame('', $form->getAttribute('action'), $part . ': ukládá na stejnou adresu');
                $this->assertSame(1, $xp->query('.//input[@name="part"][@value="' . $part . '"]', $form)->length);
                $this->assertSame(1, $xp->query('.//input[@name="_csrf"]', $form)->length, $part . ': CSRF');
                $this->assertSame(1, $xp->query('.//button[@type="submit"]', $form)->length, $part . ': vlastní tlačítko Uložit');
                $names = [];
                foreach ($xp->query('.//*[self::input or self::textarea or self::select][@name]', $form) as $f) {
                    $names[] = $f->getAttribute('name');
                }
                foreach ($keys as $k) {
                    $this->assertContains($k, $names, $part . ': pole ' . $k);
                }
                if ($part === 'kredit') {
                    foreach (array_keys(credit_console_fields()) as $ck) {
                        $this->assertContains($ck, $names, 'kredit: ' . $ck);
                    }
                }
            }
            // Pole mimo část by po přepnutí záložky nebylo vidět.
            $loose = $xp->query('//form[not(contains(concat(" ", @class, " "), " set-part "))][not(ancestor::*[contains(concat(" ", @class, " "), " set-part ")])][not(@hidden)]//*[self::input or self::textarea or self::select][not(@type="hidden")]');
            $this->assertSame(0, $loose->length, $page . ': pole mimo záložky');
        }
        $s = (string) file_get_contents($root . '/app/views/platform/settings.php');
        foreach (['provozovatel', 'platby', 'faktury', 'kontakt', 'isir', 'beta', 'prenos', 'ai-test', 'podminky', 'ai'] as $id) {
            $this->assertTrue(str_contains($s, 'id="' . $id . '"') || isset(CONSOLE_SETTINGS_PARTS[$id]), $id);
        }
        foreach (launch_checklist() as [, , $anchor]) {
            $this->assertSame('nastaveni', CONSOLE_SETTINGS_PARTS[$anchor][0] ?? '', 'kontrolní seznam: #' . $anchor);
        }
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("document.querySelector('[data-set-tabs]')", $js);
        $this->assertStringContainsString('location.replace(moved[', $js, 'staré kotvy cen přesměruje');
        $this->assertStringContainsString('tabs.dataset.setOpen', $js, 'po chybě se otevře ukládaná část');
        $lay = (string) file_get_contents($root . '/app/views/platform/layout.php');
        $this->assertStringContainsString('data-set-crumb', $lay, 'drobečky ukazují i záložku');
        $this->assertStringNotContainsString('data-set-tabs', $lay, 'záložky nejsou v levém menu');
    }

    /** Každé dnešní nastavení jde uložit ve své části a hodnota se projeví; jiné části se nemění. */
    public function testEveryPartSavesAndValuesTakeEffect(): void
    {
        $snap = [];
        foreach (array_keys(PLATFORM_DEFAULTS) as $k) {
            $snap[$k] = pset($k);
        }
        foreach (array_keys(credit_console_fields()) as $k) {
            $snap[$k] = pset($k);
        }
        $new = ['service_name' => 'Zkušební služba', 'signup_open' => 'toggle', 'demo_auto' => 'toggle', 'op_name' => 'Provozovatel s.r.o.', 'op_address' => 'Ulice 1, Brno',
            'op_ico' => '12345678', 'op_dic' => 'CZ12345678', 'op_phone' => '+420 777 000 111', 'op_register' => 'KS Brno C 1', 'hosting_note' => 'Servery v ČR',
            'account' => '19-2000145399/0800', 'recipient' => 'Provozovatel', 'vat_payer' => 'toggle', 'invoice_note' => 'Poznámka', 'contact_email' => 'kontakt@example.cz',
            'mail_from' => 'web@example.cz', 'reports_mail' => 'all', 'ai_model' => 'claude-haiku-5-5', 'ai_off' => 'toggle', 'google_verification' => 'g123', 'seznam_verification' => 's123',
            'bing_verification' => 'b123', 'status_monitor_url' => 'https://stats.uptimerobot.com/abc', 'compare_on' => 'toggle', 'twa_package' => 'cz.zkouska.app',
            'twa_sha256' => str_repeat('ab', 32), 'ios_app_id' => 'ABCDE12345.cz.zkouska.app', 'app_play_url' => 'https://play.google.com/store/apps/details?id=cz.zkouska.app',
            'app_store_url' => 'https://apps.apple.com/cz/app/zkouska/id123', 'legal_checked' => 'toggle', 'terms' => "## Podmínky\nText", 'dpa' => "## Smlouva\nText",
            'pricelist' => "Úprava | 1 000 Kč", 'partner_discounts' => "3:7\n10:12", 'ai_markup' => '4,5', 'ai_min_charge' => '0,35'];
        $expect = [];
        try {
            foreach (CONSOLE_SETTINGS_PARTS as $part => [$page, , , $keys, $checks]) {
                $post = ['part' => $part];
                foreach ($keys as $k) {
                    $cur = pset($k);
                    $val = $new[$k] ?? (str_starts_with($k, 'ai_price_') ? '1,25' : (string) ((int) $cur + 1));
                    if ($val === 'toggle') {
                        $want = $cur === '1' ? '0' : '1';
                        if ($want === '1') {
                            $post[$k] = 'on';
                        }
                        $expect[$k] = $want;
                        continue;
                    }
                    $post[$k] = $val;
                    $expect[$k] = in_array($k, ['ai_markup', 'ai_min_charge'], true) || str_starts_with($k, 'ai_price_') ? str_replace(',', '.', $val) : $val;
                }
                if ($part === 'kredit') {
                    $post += ['sms_price_h' => '2,35', 'credit_valid_months' => '18', 'rej_price_exekuce' => '111', 'bankid_price' => '33', 'rej_price_katastr_check' => '77',
                        'credit_low_h' => '55', 'sms_free_premium' => '120'];
                }
                $r = console_settings_save($post, $part);
                $this->assertSame([], $r['errors'], $part);
                foreach ($keys as $k) {
                    $this->assertSame($expect[$k], pset($k), $part . ': ' . $k . ' se uložil');
                    $this->assertContains($k, $r['changed'], $part . ': ' . $k . ' je v záznamu změn');
                }
            }
            // Hodnoty se projeví tam, kde je web používá.
            $this->assertSame((int) $expect['price_standard'], edition_price('standard'));
            $this->assertSame((int) $expect['price_premium'], edition_price('premium'));
            $this->assertSame((int) $expect['price_vote'], vote_price());
            $this->assertSame((int) $expect['lim_free_users'], plan_limit_of('free', 'users'));
            $this->assertSame(7, partner_discount(3));
            $this->assertSame(235, sms_price_h());
            $this->assertSame(18, credit_setting('credit_valid_months'));
            $this->assertSame(111, rej_price('rej_price_exekuce'));
            $this->assertSame(77, rej_price('rej_price_katastr_check'));
            $this->assertSame(4.5, (float) pset('ai_markup'));
            $this->assertSame($expect['vat_payer'] === '1', vat_payer());
            $this->assertSame('Zkušební služba', pset('service_name'));
            $this->assertSame('CZ12345678', operator()['dic']);
            $this->assertSame('CZ6508000000192000145399', operator()['iban']);
        } finally {
            foreach ($snap as $k => $val) {
                pset_save($k, $val);
            }
        }
    }

    /** Uložení jedné části nevypne zaškrtávátko jiné části; zaškrtávátko vlastní části jde vypnout (dřív compare_on nešlo). */
    public function testPartSaveLeavesOtherPartsAlone(): void
    {
        $snap = ['signup_open' => pset('signup_open'), 'legal_checked' => pset('legal_checked'), 'compare_on' => pset('compare_on'), 'op_name' => pset('op_name'),
            'price_standard' => pset('price_standard'), 'contact_email' => pset('contact_email'), 'service_name' => pset('service_name')];
        try {
            pset_save('signup_open', '1');
            pset_save('legal_checked', '1');
            pset_save('compare_on', '1');
            $r = console_settings_save(['part' => 'provozovatel', 'op_name' => 'Jiný provozovatel'] + array_combine(['op_address', 'op_ico', 'op_dic', 'op_phone', 'op_register', 'hosting_note'],
                array_map('pset', ['op_address', 'op_ico', 'op_dic', 'op_phone', 'op_register', 'hosting_note'])), 'provozovatel');
            $this->assertSame([], $r['errors']);
            $this->assertSame(['op_name'], $r['changed']);
            $this->assertSame('1', pset('signup_open'), 'zaškrtávátko jiné části zůstalo');
            $this->assertSame('1', pset('legal_checked'));
            $this->assertSame('1', pset('compare_on'));
            $r = console_settings_save(['part' => 'srovnani'], 'srovnani');
            $this->assertSame(['compare_on'], $r['changed']);
            $this->assertSame('0', pset('compare_on'), 'vypnuté zaškrtávátko se uloží');
            // Chyba v jiné části (neplatná uložená hodnota) neblokuje uložení; chyba v ukládané části ano a nic neuloží.
            pset_save('price_standard', 'abc');
            $r = console_settings_save(['part' => 'kontakt', 'contact_email' => 'novy@example.cz', 'mail_from' => pset('mail_from'), 'reports_mail' => pset('reports_mail')], 'kontakt');
            $this->assertSame([], $r['errors']);
            $this->assertSame('novy@example.cz', pset('contact_email'));
            $r = console_settings_save(['part' => 'cena-edice', 'price_standard' => 'dvacet', 'price_premium' => '1990'], 'cena-edice');
            $this->assertCount(1, $r['errors']);
            $this->assertStringContainsString('Cena edice Standard', $r['errors'][0]);
            $this->assertSame('abc', pset('price_standard'), 'při chybě se nic neuloží');
            $r = console_settings_save(['part' => 'sluzba', 'service_name' => '', 'demo_refresh_days' => '7', 'grace_days' => '14', 'delete_days' => '365'], 'sluzba');
            $this->assertSame(['Vyplňte název služby.'], $r['errors']);
            $this->assertSame([], console_settings_save(['part' => 'neznama'], 'neznama')['changed'], 'neznámá část nic neuloží');
            // Plátce DPH bez DIČ: chyba u Faktur i u Provozovatele.
            $dic = pset('op_dic');
            pset_save('op_dic', '');
            $this->assertNotSame([], console_settings_save(['part' => 'faktury', 'vat_payer' => 'on', 'vat_rate' => '21', 'invoice_due_days' => '14', 'invoice_note' => ''], 'faktury')['errors']);
            pset_save('op_dic', $dic);
            // Ceny z kreditu: neplatná hodnota se ohlásí.
            $this->assertNotSame([], console_settings_save(['part' => 'kredit', 'sms_price_h' => 'hodně'], 'kredit')['errors']);
        } finally {
            foreach ($snap as $k => $val) {
                pset_save($k, $val);
            }
        }
    }

    /** Chyba 12/2026: limity AI (lim_*_ai) ve formuláři už nejsou, braly se jako prázdné a nastavení nešlo uložit. */
    public function testSettingsMissingInFormKeepStoredValue(): void
    {
        $in = platform_settings_input(['service_name' => '  Společný WEB ', 'lim_free_users' => '60']);
        $this->assertSame('Společný WEB', $in['service_name']);
        $this->assertSame('60', $in['lim_free_users']);
        foreach (['lim_free_ai', 'lim_standard_ai', 'lim_premium_ai'] as $k) {
            $this->assertArrayHasKey($k, PLATFORM_DEFAULTS);
            $this->assertSame(pset($k), $in[$k], $k . ': pole ve formuláři není, zůstává uložená hodnota');
            $this->assertTrue(ctype_digit($in[$k]), $k . ' projde kontrolou celého čísla');
        }
        $this->assertSame('', platform_settings_input(['op_dic' => ''])['op_dic'], 'vymazané pole se uloží prázdné');
        $this->assertStringContainsString('platform_settings_input($own)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/console_settings_lib.php'));
        $console = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_console.php');
        $this->assertStringContainsString("if (\$PATH === '/nastaveni' || \$PATH === '/cenik-edice')", $console);
        $this->assertStringContainsString("(CONSOLE_SETTINGS_PARTS[\$part][0] ?? '') !== \$page", $console, 'část jiné stránky se neuloží');
    }
}
