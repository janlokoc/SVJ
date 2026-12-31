<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Úvodní stránka a rám webu služby v novém vzhledu „Velká typografie“ (maketa schválená provozovatelem 12/2026):
 * pořadí oddílů podle makety, zachované chování (hledání domu, lišta na telefonu, strukturovaná data) a styly
 * v samostatném souboru, který nepíše barvu varianty natvrdo.
 */
final class UvodVelkaTypografieTest extends TestCase
{
    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    /** Vykreslí úvodní stránku tak, jak ji skládá směrovač (bez rámu). */
    private static function landing(bool $open = true): string
    {
        $demo = null;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/app/views/platform/landing.php';
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function testSectionsFollowTheApprovedOrder(): void
    {
        $src = self::file('app/views/platform/landing.php');
        $order = ['class="uv-hero"', 'uv-hero-shot', '_kolaz.php', 'id="ukazka"', '_about.php', 'id="zacatek"', 'id="cenik"', 'id="otazky"', 'uv-end', 'data-sticky-cta'];
        $last = -1;
        foreach ($order as $mark) {
            $at = strpos($src, $mark);
            $this->assertNotFalse($at, $mark);
            $this->assertGreaterThan($last, $at, $mark . ' je v pořadí podle makety');
            $last = $at;
        }
        $this->assertStringNotContainsString('lpx-', $src, 'staré třídy úvodu jsou pryč');
        // Černá plocha je jen závěr (povinnosti jsou od 31. 12. 2026 v koláži); šikmý pruh úvod služby nemá.
        $this->assertSame(1, substr_count($src, 'uv-sec uv-dark'));
        $css = self::file('assets/ds-sluzba.css');
        $this->assertStringNotContainsString('skew', $css);
        $this->assertStringNotContainsString('clip-path', $css);
    }

    public function testRenderedLandingKeepsSearchPricesAndFaq(): void
    {
        $html = self::landing();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('<h1>Výbor děláte po práci. <span>Web Vám pomůže zdarma.</span></h1>', $html);
        // Hledání domu: atributy, se kterými pracuje assets/app.js.
        foreach (['data-try="', 'data-try-search="', 'data-hero-form', 'data-try-q', 'data-try-go', 'data-try-status', 'data-try-results', 'data-try-preview',
            'data-try-web', 'data-try-name', 'data-try-address', 'data-try-officers-box', 'data-try-officers', 'data-try-signup', 'data-try-hide', 'data-final-cta', 'data-sticky-cta'] as $attr) {
            $this->assertStringContainsString($attr, $html, $attr);
        }
        $this->assertStringContainsString('<label for="try-q">', $html, 'pole pro hledání má viditelný popisek');
        // Sedm zákonných povinností: tři dlaždice koláže a čtyři zvýrazněné štítky, které jsou ve výčtu první (telefon jich ukáže jen dvacet).
        $this->assertSame(7, substr_count($html, 'Zákonná povinnost: '));
        $this->assertSame(4, substr_count($html, 'class="is-law"'));
        $this->assertMatchesRegularExpression('~<ul class="uk-rest">\s*(<li><a class="is-law"[^\n]*</li>\s*){4}<li><a href~u', $html);
        // Ceny se berou z funkcí; „bez DPH“ jen u plátce (CenyDphTest).
        foreach (['standard', 'premium'] as $ek) {
            $this->assertStringContainsString(money_czk(edition_price($ek)) . ' <small>ročně' . bez_dph() . '</small>', $html);
        }
        $this->assertStringContainsString('0 Kč <small>bez časového omezení</small>', $html);
        $this->assertSame(2, substr_count($html, 'class="uv-price"'), 'vedle ní Standard a Premium');
        $this->assertSame(1, substr_count($html, 'class="uv-price is-free"'), 'jedna tmavá karta Zdarma');
        // Časté otázky zůstávají čitelné pro strukturovaná data (FAQPage).
        $ld = platform_faq_ld($html);
        $this->assertNotNull($ld);
        $this->assertCount(4, $ld['mainEntity']);
        // Tlačítek pro založení je málo: úvod, karta Zdarma, závěr a lišta na telefonu (náhled nalezeného domu má vlastní text).
        $this->assertSame(4, substr_count($html, '>Založit web zdarma<'));
        $this->assertSame(1, substr_count($html, '>Založit web pro tento dům zdarma<'));
    }

    public function testClosedSignupShowsNoSignupButtons(): void
    {
        $html = self::landing(false);
        $this->assertStringNotContainsString('Založit web zdarma', $html);
        $this->assertStringNotContainsString('data-sticky-cta', $html);
        $this->assertStringNotContainsString('data-final-cta', $html);
        $this->assertStringContainsString('Nová společenství teď zakládáme po domluvě', $html);
        $this->assertStringContainsString('id="duvera"', $html, 'řádek o datech zůstává');
    }

    /** Oddíl Kdo za tím stojí: velký text s podpisem na úvodu i na stránce O nás (jedna podoba); bez vyplněných údajů nic. */
    public function testAboutSectionOnlyWithContentAndInLandingForm(): void
    {
        $about = function (): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/app/views/platform/_about.php';
            } finally {
                $html = (string) ob_get_clean();
            }
            return $html;
        };
        $old = pset('about_story');
        try {
            pset_save('about_story', '');
            pset('__reset');
            if (!about_has_content()) {
                $this->assertSame('', trim($about()));
                $this->assertStringNotContainsString('id="kdo-za-tim-stoji"', self::landing());
            }
            pset_save('about_story', "První odstavec.\n\nDruhý odstavec.");
            pset_save('about_name', 'Jméno Ukázkové');
            pset('__reset');
            $new = $about();
            $this->assertStringContainsString('<section class="uv-sec uv-who" id="kdo-za-tim-stoji">', $new);
            $this->assertSame(2, substr_count($new, '<p>'), 'každý odstavec zvlášť');
            $this->assertStringContainsString('<strong>Jméno Ukázkové</strong>', $new);
            $this->assertStringNotContainsString('about-founder', $new, 'stará podoba oddílu zanikla');
            $page = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/oblasti/about.php');
            $this->assertStringContainsString('<div class="uv uv-about">', $page, 'stránka O nás bere stejnou podobu jako úvod (styly uv-who)');
            $this->assertStringNotContainsString('aboutLanding', $page . file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php'));
        } finally {
            pset_save('about_story', $old);
            pset_save('about_name', '');
            pset('__reset');
        }
    }

    public function testServiceFrameLoadsOwnStylesAfterBase(): void
    {
        $layout = self::file('app/views/platform/site_layout.php');
        $base = strpos($layout, "asset('style.css')");
        $own = strpos($layout, "asset('ds-sluzba.css')");
        $this->assertNotFalse($base);
        $this->assertNotFalse($own);
        $this->assertGreaterThan($base, $own, 'vlastní styly webu služby se načítají až po společných');
        // Menu na telefonu dál ovládá assets/app.js přes tyto třídy.
        foreach (['class="site-header"', 'class="nav-toggle"', 'aria-controls="hlavni-menu"', 'class="site-nav" id="hlavni-menu"', 'class="site-footer"'] as $hook) {
            $this->assertStringContainsString($hook, $layout, $hook);
        }
        $js = self::file('assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('[data-try-hide]')", $js, 'náhled schová vedlejší odkazy úvodu bez vazby na třídu vzhledu');
        $this->assertStringNotContainsString('.lpx-hero [data-try-hide]', $js);
    }

    public function testStylesUseTokensOnly(): void
    {
        $css = self::file('assets/ds-sluzba.css');
        // Hlavička: přichycená, poloprůhledná, s rozostřením.
        $this->assertMatchesRegularExpression('~\[data-site="sluzba"\] \.site-header \{[^}]*position: sticky;[^}]*backdrop-filter: saturate\(180%\) blur\(20px\)~', $css);
        // Tlačítka jsou pilulky v barvě --primary.
        $this->assertMatchesRegularExpression('~^\.uv-btn \{[^}]*border-radius: 999px;[^}]*background: var\(--primary\); color: var\(--on-primary\)~m', $css);
        // Barvu varianty nikdo nepíše natvrdo: pevné barvy smí mít jen černé plochy (odstíny šedé) a stíny.
        preg_match_all('~#[0-9a-fA-F]{3,8}\b~', $css, $m);
        foreach (array_unique($m[0]) as $hex) {
            $h = strtolower(ltrim($hex, '#'));
            $h = strlen($h) === 3 ? $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] : $h;
            [$r, $g, $b] = [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
            $this->assertLessThanOrEqual(8, max($r, $g, $b) - min($r, $g, $b), $hex . ' není neutrální odstín – barvy jen přes proměnné');
        }
        $this->assertStringNotContainsString('!important', $css);
        // Tmavý režim má vlastní hodnoty pro tmavou kartu a rámeček telefonu.
        $this->assertStringContainsString(':root[data-theme="dark"] .uv {', $css);
        $this->assertStringContainsString('@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) .uv {', $css);
    }
}
