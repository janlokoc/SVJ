<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nový vzhled (12/2026) – vnitřní stránky webu služby: záhlaví je šikmý pruh v barvě --primary a všechny stránky
 * ho berou z jednoho společného stylu (.ds-pruh v assets/ds-sluzba-stranky.css). Úvodní stránka pruh nemá.
 */
final class DsSluzbaStrankyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Šablony vnitřních stránek, které mají vlastní záhlaví (nadpis + úvod). */
    private const HEADS = [
        'platform/features', 'platform/pricing', 'platform/for_managers', 'platform/partner_request', 'platform/message',
        'platform/login_pick', 'platform/signup_done', 'platform/signup_prep', 'platform/_feature',
        'ext/oblasti/area', 'ext/oblasti/about', 'ext/oblasti/why', 'ext/oblasti/duties',
        'ext/pruvodce/index', 'ext/pruvodce/article', 'ext/moda/security', 'ext/api/docs',
        'ext/pricing/ai', 'ext/pricing/consumption', 'ext/pricing/compare', 'ext/pricing/referral', 'ext/pricing/program',
    ];

    private function css(): string
    {
        return (string) file_get_contents(self::ROOT . '/assets/ds-sluzba-stranky.css');
    }

    private function src(string $view): string
    {
        return (string) file_get_contents(self::ROOT . '/app/views/' . $view . '.php');
    }

    public function testInnerPageHeadsUseTheSharedStripe(): void
    {
        foreach (self::HEADS as $view) {
            $s = $this->src($view);
            $this->assertSame(1, preg_match_all('/class="[^"]*\bds-pruh\b/', $s), "$view: právě jedno záhlaví se společným stylem .ds-pruh");
            $this->assertMatchesRegularExpression('/class="[^"]*\bds-pruh\b[^>]*>(?:(?!<\/(?:section|header)>).)*<h1/s', $s, "$view: nadpis stránky je uvnitř záhlaví");
        }
        // Žádné záhlaví starého zápisu nezůstalo bez společné třídy (nová stránka ji musí dostat také).
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/app/views')) as $f) {
            if (!$f->isFile() || $f->getExtension() !== 'php' || $f->getFilename() === 'landing.php') {
                continue;
            }
            $s = (string) file_get_contents($f->getPathname());
            foreach (['lp-page-head', 'area-hero"', 'area-hero ', 'class="lpx-hero'] as $old) {
                foreach (explode("\n", $s) as $line) {
                    if (str_contains($line, '<section') && str_contains($line, $old)) {
                        $this->assertStringContainsString('ds-pruh', $line, $f->getFilename() . ": záhlaví $old bez .ds-pruh");
                    }
                }
            }
        }
    }

    public function testLandingHasNoStripe(): void
    {
        $this->assertStringNotContainsString('ds-pruh', $this->src('platform/landing'), 'úvod webu služby šikmý pruh nemá');
    }

    public function testStripeIsOneRuleInPrimaryColourAndWorksInDarkMode(): void
    {
        $css = $this->css();
        // Jedno pravidlo pro třídu i pro stránky se starším zápisem (nadpis rovnou v obalu .page).
        $this->assertSame(1, preg_match('/\[data-site="sluzba"\] \.ds-pruh::before,\s*\[data-site="sluzba"\] main > \.page > \.page-head:first-child::before,\s*\[data-site="sluzba"\] main > \.page > h1:first-child::before \{([^}]*)\}/', $css, $m));
        $this->assertStringContainsString('background: var(--pruh-bg)', $m[1]);
        $this->assertStringContainsString('clip-path: polygon(', $m[1], 'zkosená spodní hrana');
        $this->assertStringContainsString('z-index: -1', $m[1], 'pruh leží pod obsahem a nepřekrývá přichycenou hlavičku');
        $this->assertStringContainsString('isolation: isolate', $css);
        $this->assertStringContainsString('--pruh-bg: var(--primary); --pruh-ink: var(--on-primary)', $css);
        // Tmavý režim: podle systému i ručně přepnutý.
        $this->assertMatchesRegularExpression('/@media \(prefers-color-scheme: dark\) \{\s*\[data-site="sluzba"\]:not\(\[data-theme="light"\]\) \{ --pruh-bg: color-mix\(/', $css);
        $this->assertMatchesRegularExpression('/\[data-site="sluzba"\]\[data-theme="dark"\] \{ --pruh-bg: color-mix\(/', $css);
        // Tlačítko na pruhu nesmí splynout s pozadím.
        $this->assertStringContainsString('.ds-pruh .btn { background: var(--pruh-ink); border-color: var(--pruh-ink); color: var(--pruh-bg); }', $css);
    }

    public function testColoursComeOnlyFromVariables(): void
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $this->css());
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $css), 'žádná barva natvrdo – jen proměnné z :root');
        $this->assertSame(0, preg_match('/\b(?:rgb|hsl)a?\((?!0, 0, 0, )/', $css), 'kromě černého stínu žádná barva natvrdo');
        $this->assertStringNotContainsString('data-look', $css, 'barvu varianty nese jen --primary a spol.');
        // Časté otázky mají „+ / –“ na všech stránkách webu služby (12/2026): pravidlo s nulovou předností obalu, úvod ho přebíjí přes .uv-faq.
        $this->assertStringContainsString(':where(.lp main) .lp-faq summary::after { content: "+";', $css);
        $this->assertStringContainsString(':where(.lp main) .lp-faq[open] summary::after { content: "–"; }', $css);
        $this->assertStringNotContainsString('main:has(.ds-pruh, .page) .lp-faq', $css, 'jedno pravidlo pro všechny stránky, ne dvě podoby');
        // Obsahová pravidla platí jen na vnitřních stránkách (úvod má vlastní soubor).
        foreach (['.editions', '.cat-card', '.lpx-cta'] as $sel) {
            preg_match_all('/^([^{}@\n]*' . preg_quote($sel, '/') . '[^{}\n]*)\{/m', $css, $m);
            $this->assertNotEmpty($m[1], $sel);
            foreach ($m[1] as $rule) {
                foreach (preg_split('/,\s*(?=\.lp |\[data-site)/', $rule) as $one) {
                    $this->assertStringContainsString('main:has(.ds-pruh, .page)', $one, "pravidlo „" . trim($one) . "“ nesmí zasáhnout úvodní stránku");
                }
            }
        }
    }

    public function testPricingHeadHoldsOnlyTitleAndLead(): void
    {
        $s = $this->src('platform/pricing');
        $head = substr($s, (int) strpos($s, 'lp-page-head ds-pruh'));
        $head = substr($head, 0, (int) strpos($head, '</section>'));
        $this->assertStringContainsString('<h1>Ceník</h1>', $head);
        $this->assertStringNotContainsString('_editions.php', $head, 'karty edic jsou pod pruhem, ne v něm');
        $this->assertStringContainsString('class="wrap lp-section price-body"', $s);
        // Karta Zdarma je tmavá jako na úvodu, tabulka ceníku se na telefonu skládá pod sebe.
        $css = $this->css();
        $this->assertStringContainsString('.editions > .edition:first-child { background: var(--dura-bg); color: var(--dura-ink); }', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\) \{[^@]*\.price-table td[^@]*display: block/s', $css);
    }

    public function testGuideArticleHasReadableColumn(): void
    {
        $s = $this->src('ext/pruvodce/article');
        $this->assertStringContainsString('<header class="wrap narrow guide-head ds-pruh">', $s);
        $this->assertStringContainsString('<div class="wrap lp-section narrow guide-body">', $s);
        $css = $this->css();
        $this->assertStringContainsString('.guide-body > * { max-width: 65ch; }', $css);
        $this->assertMatchesRegularExpression('/\.guide-foto img \{[^}]*border-radius: var\(--radius-lg\)/', $css);
    }

    /** Šablony zanikly (12/2026): stránky Funkce a Ceník je už nenabízejí. */
    public function testPublicPagesNoLongerOfferTemplates(): void
    {
        $this->assertStringNotContainsString('šablon', $this->src('platform/_editions'));
        $f = $this->src('platform/features');
        $this->assertStringNotContainsString('šablon', $f);
        $this->assertStringNotContainsString('PREMIUM_LOOKS', $f);
        $this->assertStringContainsString('Jeden vzhled, deset barev', $f);
        $this->assertStringNotContainsString('_mini.php', $f, 'náhledy šablon zanikly, zůstal jen vzorník barev');
        $this->assertStringContainsString('class="look-picker"', $f);
    }
}
