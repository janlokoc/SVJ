<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Animace loga při čekání na server (assets/app.js, cekani): kde se ukáže, kdy zhasne a co přitom píše. */
final class CekaniTest extends TestCase
{
    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    /** Stažený soubor stránku neopustí; web to pozná podle cookie, kterou server pošle jen se souborem ke stažení. */
    public function testStazenySouborCekaniUkonci(): void
    {
        $this->assertTrue(sends_attachment(['Content-Type: text/csv', 'Content-Disposition: attachment; filename="a.csv"']));
        $this->assertTrue(sends_attachment(["content-disposition:attachment; filename*=UTF-8''a.pdf"]));
        $this->assertFalse(sends_attachment(['Content-Type: text/html']));
        $this->assertFalse(sends_attachment(['Content-Disposition: inline; filename="attachment.pdf"']), 'náhled v prohlížeči stránku opustí');
        $this->assertStringContainsString('if (sends_attachment(headers_list())) {', $this->src('index.php'));
        $this->assertStringContainsString('Set-Cookie: svj_stazeno=1;', $this->src('index.php'));
        $this->assertStringContainsString("STAZENO = 'svj_stazeno'", $this->src('assets/app.js'));
        $this->assertStringContainsString("new Event('stazeno')", $this->src('mobile/ios/Aplikace/WebViewController.swift'), 'aplikace pro iPhone stahuje sama');
    }

    /** Formulář i pomalý odkaz čekají až do odpovědi, nejdéle o chvíli déle než hosting (64 s); rychlá odpověď neblikne. */
    public function testSvitiDokudServerNeodpovi(): void
    {
        $js = $this->src('assets/app.js');
        $this->assertStringContainsString('setTimeout(() => reset(f), 70000)', $js);
        $this->assertStringContainsString('setTimeout(skryj, 70000)', $js);
        $this->assertStringContainsString("[[700, d.sending || 'Odesílám…']", $js);
        $this->assertStringContainsString('cekani.odeslani(f.dataset.autoread);', $js);
        $this->assertStringContainsString('if (vedeJinam(e)) cekani.odkaz();', $js);
    }

    /** Weby domů, konzole, partnerský portál i veřejný web služby mají stejný skript i styl, tedy i stejnou animaci. */
    public function testJeVsude(): void
    {
        foreach (['app/views/layout.php', 'app/views/platform/layout.php', 'app/views/partner/layout.php', 'app/views/platform/site_layout.php'] as $f) {
            $this->assertStringContainsString("asset('app.js')", $this->src($f), $f);
            $this->assertStringContainsString("asset('style.css')", $this->src($f), $f);
        }
    }

    /** Kdo má v zařízení omezený pohyb, vidí dům bez blikání: všechny animace oken jsou jen v no-preference. */
    public function testOmezenyPohyb(): void
    {
        $css = $this->src('assets/style.css');
        $css = substr($css, (int) strpos($css, '/* Čekání na server'), 5000);
        [$pred] = explode('@media (prefers-reduced-motion: no-preference)', $css);
        $this->assertStringContainsString('.dum-svetlo', $pred);
        $this->assertStringNotContainsString('dum-sviti', $pred);
        $this->assertStringNotContainsString('infinite', $pred);
    }

    public function testTextyJsouPrelozene(): void
    {
        foreach (['Odesílám…', 'Zpracovávám…', 'Načítám…', 'Ještě chvilku, stále na tom pracujeme…'] as $t) {
            foreach (['en', 'sk', 'uk', 'vi'] as $l) {
                $this->assertNotSame($t, t($t, $l), "$l: $t");
            }
        }
    }

    /** „Všude, kde se něco ukládá nebo na něco čeká“ (přání provozovatele 30. 12. 2026): žádné čekání není jen holý text. */
    public function testKazdeCekaniMaLogo(): void
    {
        $js = $this->src('assets/app.js');
        preg_match_all("~^.*(?:textContent = |say\()'(?:Odesíl|Nahráv|Načít|Hledám|Ukládá|ukládá|Ověřuj|Zapín|Vypín|Asistent přem|Pomocník píše)[^']*…[^']*'.*$~mu", $js, $m);
        foreach ($m[0] as $line) {
            $this->assertStringContainsString('cekani.znak()', $line, 'čekání bez loga: použijte cekani.pis()');
        }
        $this->assertStringContainsString("/^(post|dialog)$/i.test(f.getAttribute('method') || '')) cekani.odkaz();", $js, 'hledání a filtry');
        $this->assertStringContainsString('cekani.vedle(form, fetch(form.action', $js, 'hlasování na shromáždění');
        $this->assertStringContainsString("cekani.pis(state, 'ukládám…');", $js, 'prezence');
        $pk = $this->src('assets/passkey.js');
        $this->assertSame(substr_count($pk, 'orm.submit();'), substr_count($pk, 'cekani.odeslani();'), 'form.submit() událost nevyvolá');
        $this->assertStringContainsString('animation: k-ceka', $this->src('assets/kompas.css'));
    }
}
