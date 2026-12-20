<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nastavení webu je rozdělené na pojmenované části s rozcestníkem nahoře; každá část má tlačítko Uložit nastavení
 * a po uložení (i po chybě) se stránka vrátí k ní. Formulář zůstal jeden – žádné pole nesmělo zmizet ani se zdvojit.
 */
final class SettingsSectionsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Pole formuláře před rozdělením na části (12/2026) – každé právě jednou. Pravidla havarijního servisu (emergency_note) jsou od 12/2026 v Kontaktech. */
    private const FIELDS = ['account', 'address', 'ai_assistant_data', 'ai_docread', 'ai_enabled', 'ai_house_context', 'ai_model', 'ai_resident_cap', 'ai_residents',
        'ai_translate', 'forum_note', 'ico', 'intro', 'invite_by_tenants', 'invite_days', 'invite_enabled', 'invite_kind', 'invite_max', 'logo',
        'logo_remove', 'mail_from', 'mail_from_name', 'mail_reply_to', 'mail_tracking', 'meeting_negative', 'meeting_negative_ref', 'powered_hide', 'privacy_text', 'quorum_percent',
        'sekce', 'site_accent', 'site_entrances', 'site_festive', 'site_full', 'site_glass', 'site_lang', 'site_look', 'site_name', 'site_style', 'site_tagline',
        'site_title', 'site_unit_prefix', 'site_url', 'webmaster_email'];

    /** Části jednoho formuláře v pořadí na stránce (kotvy). */
    private const SECTIONS = ['nazev', 'vzhled', 'menu', 'jednotky', 'udaje', 'emaily', 'pozvanky', 'shromazdeni', 'gdpr'];

    private static function source(): string
    {
        return (string) file_get_contents(self::ROOT . '/app/views/admin/settings.php');
    }

    private function page(): string
    {
        $this->loginAs('admin');
        ob_start();
        require self::ROOT . '/app/views/admin/settings.php';
        return (string) ob_get_clean();
    }

    private static function between(string $html, string $from, string $to): string
    {
        $a = (int) strpos($html, $from);
        return substr($html, $a, (int) strpos($html, $to, $a) - $a);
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
        $this->assertSame(1, substr_count($src, '<form '), 'formulář zůstal jeden – uložení nic nevynuluje');
        $routes = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        preg_match_all("/'([a-z_]+)'/", self::between($routes, 'const SETTING_KEYS = [', '];'), $keys);
        $this->assertGreaterThan(30, count($keys[1]));
        foreach ($keys[1] as $k) {
            $this->assertContains($k, $names, $k . ': pole, které POST /admin/nastaveni ukládá, je ve formuláři');
        }
    }

    public function testRenderedPageHasIndexAndSections(): void
    {
        $html = $this->page();
        $this->assertSame(1, substr_count($html, '<nav class="card settings-index"'));
        $this->assertStringContainsString('data-settings-find hidden', $html, 'hledání se ukáže až s JavaScriptem');
        $nav = self::between($html, '<nav class="card settings-index"', '</nav>');
        preg_match_all('~<li><a href="#([a-z]+)">([^<]+)</a> <span>([^<]+)</span></li>~u', $nav, $items, PREG_SET_ORDER);
        $anchors = array_column($items, 1);
        $this->assertSame(self::SECTIONS, array_values(array_intersect($anchors, self::SECTIONS)), 'rozcestník ve stejném pořadí jako části');
        foreach ($items as [, $id, $title, $desc]) {
            $this->assertSame(1, preg_match_all('~ id="' . $id . '"~', $html), 'kotva ' . $id . ' je na stránce právě jednou');
            $this->assertNotSame('', trim($desc), $id);
            if (in_array($id, self::SECTIONS, true)) {
                $this->assertStringContainsString('<fieldset id="' . $id . '">' . "\n" . '      <legend>' . $title . '</legend>', $html, 'název v rozcestníku = nadpis části');
                $this->assertStringContainsString('name="sekce" value="' . $id . '">Uložit nastavení</button>', $html, 'tlačítko Uložit v části ' . $id);
            }
        }
        $this->assertContains('penb', $anchors, 'část modulu Inzeráty je v rozcestníku');
        $this->assertNotContains('ai', $anchors, 'testy běží bez AI – část se nenabízí');
        $this->assertSame(1, substr_count($html, '<form method="post" enctype="multipart/form-data" class="card form">'));
        // Pole vykreslená bez AI: každé právě jednou (přepínače šablon a barev mají víc voleb téhož jména).
        $skip = ['sekce', 'site_style', 'site_look', 'logo_remove', 'ai_assistant_data', 'ai_docread', 'ai_enabled', 'ai_house_context', 'ai_model', 'ai_resident_cap', 'ai_residents', 'ai_translate'];
        foreach (array_diff(self::FIELDS, $skip) as $f) {
            if ($f === 'logo' && plan_managed() && !plan_has('sablony')) {
                continue;
            }
            $this->assertSame(1, substr_count($html, 'name="' . $f . '"'), $f);
        }
        $this->assertSame(count(STYLES), substr_count($html, 'name="site_style"'));
        $this->assertSame(count(LOOKS), substr_count($html, 'name="site_look"'));
        $this->assertSame(count(FEATURES), substr_count($html, 'type="checkbox" name="features[]"'));
    }

    public function testNamesAndLookAreSeparateSections(): void
    {
        $html = $this->page();
        $names = self::between($html, '<fieldset id="nazev">', '<fieldset id="vzhled">');
        foreach (['site_name', 'site_title', 'site_accent', 'site_full', 'site_tagline'] as $f) {
            $this->assertStringContainsString('name="' . $f . '"', $names, $f);
        }
        $look = self::between($html, '<fieldset id="vzhled">', '<fieldset id="menu">');
        foreach (['site_style', 'site_look', 'site_glass', 'site_festive', 'site_lang'] as $f) {
            $this->assertStringContainsString('name="' . $f . '"', $look, $f);
        }
        $this->assertStringContainsString("<?= \$saveBtn('ai') ?>", self::source(), 'i část Umělá inteligence má tlačítko Uložit');
    }

    public function testSaveReturnsToTheSection(): void
    {
        $this->assertSame('/admin/nastaveni#emaily', settings_return_path('emaily'));
        $this->assertSame('/admin/nastaveni#ai', settings_return_path('ai'));
        foreach (['', 'x', 'Emaily', 'emaily"onload', '../konzole', 'a b', str_repeat('a', 21)] as $bad) {
            $this->assertSame('/admin/nastaveni', settings_return_path($bad), $bad);
        }
        $r = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        $handler = self::between($r, "\$route('POST', '/admin/nastaveni', function () {", '// ---------- Zprávy e-mailem ----------');
        $this->assertStringContainsString("\$back = settings_return_path(post('sekce'));", $handler);
        $this->assertSame(6, substr_count($handler, 'redirect($back);'), 'po uložení i po každé chybě zpět k části');
        $this->assertStringNotContainsString("redirect('/admin/nastaveni')", $handler);
        // Hlášení přesune do části assets/app.js (FlashInSectionTest); poznámka u tlačítka už stránku neposouvá jinam.
        $this->assertStringNotContainsString('data-scroll-into-view', self::source());
    }

    public function testSavedNoteAppearsAtTheSectionButton(): void
    {
        $_SESSION['settings_saved'] = 'emaily';
        $html = $this->page();
        $this->assertSame(1, substr_count($html, '<span class="saved-note">Uloženo</span>'));
        $this->assertStringContainsString('value="emaily">Uložit nastavení</button> <span class="saved-note">Uloženo</span>', $html);
        $this->assertArrayNotHasKey('settings_saved', $_SESSION);
    }

    public function testFilterIsProgressiveEnhancementWithoutInlineCode(): void
    {
        $src = self::source();
        $this->assertStringNotContainsString('<style', $src);
        $this->assertStringNotContainsString('<script', $src);
        $this->assertStringNotContainsString(' style="', $src);
        $js = (string) file_get_contents(self::ROOT . '/assets/app.js');
        $this->assertStringContainsString("document.querySelector('[data-settings-find]')", $js);
        $this->assertStringContainsString('li.hidden = part.hidden = !hit;', $js);
        $this->assertStringContainsString("input.value = ''; apply();", $js, 'před uložením se schované části zase ukážou');
        $css = (string) file_get_contents(self::ROOT . '/assets/style.css');
        $this->assertStringContainsString('.settings-index li {', $css);
        $this->assertStringContainsString('@media (max-width: 640px) { .settings-index li { grid-template-columns: minmax(0, 1fr); } }', $css);
    }
}
