<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Plakát a pozvánky „Zkoušíme nový web“: přehled zapnutých funkcí a QR kód na registraci – ve všech edicích. */
final class TrialPosterTest extends TestCase
{
    public function testFeaturesFollowEnabledParts(): void
    {
        $orig = setting('hidden_features');
        try {
            $this->setHidden('');
            $all = moda_trial_features(20);
            $this->assertContains(MODA_TRIAL_FEATURES['zavady'], $all);
            foreach ($all as [$ic]) {
                $this->assertStringContainsString('<path', icon($ic), "ikona $ic je v sadě ikon webu");
            }
            $this->setHidden('zavady,platby');
            $some = moda_trial_features(20);
            $this->assertNotContains(MODA_TRIAL_FEATURES['zavady'], $some, 'vypnutá část se nenabízí');
            $this->assertNotContains(MODA_TRIAL_FEATURES['platby'], $some);
            $this->assertLessThanOrEqual(3, count(moda_trial_features(3)));
        } finally {
            $this->setHidden($orig);
        }
    }

    private function setHidden(string $v): void
    {
        q("DELETE FROM settings WHERE `key` = 'hidden_features'");
        q("INSERT INTO settings (`key`, value) VALUES ('hidden_features', ?)", [$v]);
        setting('__reset');
    }

    public function testPosterAndLettersTrialVariant(): void
    {
        $this->loginAs('admin');
        $render = function (string $view, array $vars): string {
            extract($vars);
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/moda/' . $view . '.php';
            return (string) ob_get_clean();
        };
        $p = moda_poster(false);
        $html = $render('poster', ['p' => $p, 'hasJoin' => false, 'withJoin' => false, 'trial' => true, 'features' => moda_trial_features()]);
        $this->assertStringContainsString('Zkoušíme nový web<br>našeho domu', $html);
        $this->assertStringContainsString('class="tp-grid"', $html);
        $this->assertStringContainsString('Jak začít', $html);
        $this->assertStringContainsString('<svg', $html, 'QR kód');
        $plain = $render('poster', ['p' => $p, 'hasJoin' => false, 'withJoin' => false]);
        $this->assertStringContainsString('class="tposter"', $plain, 'běžný plakát má stejný vzhled');
        $this->assertStringContainsString('Náš dům má<br>nový web', $plain);
        $this->assertStringNotContainsString('Zkoušíme', substr($plain, (int) strpos($plain, '<article')), 'bez „zkoušíme“ (mimo přepínač variant)');
        $this->assertStringNotContainsString('Warning', $plain);
        $plainLetters = $render('letters', ['letters' => array_slice(moda_letters(true), 0, 1), 'all' => true, 'p' => $p, 'hasJoin' => false, 'contact' => 'výbor']);
        $this->assertStringContainsString('class="tposter is-letter"', $plainLetters);
        $this->assertStringContainsString('Nemáte internet?', $plainLetters);
        $this->assertStringNotContainsString('Zkoušíme', substr($plainLetters, (int) strpos($plainLetters, '<article')));
        $letters = moda_letters(true);
        $html = $render('letters', ['letters' => array_slice($letters, 0, 2), 'all' => true, 'p' => $p, 'hasJoin' => false, 'contact' => 'výbor', 'trial' => true, 'features' => moda_trial_features(6)]);
        $this->assertStringContainsString('Pro jednotku', $html);
        $this->assertSame(2, substr_count($html, 'class="tposter is-letter"'), 'pozvánka pro každou jednotku');
        $this->assertStringContainsString('zkouska=1', $html, 'přepínání zachová variantu');
        $hub = array_merge(...array_values(moda_print_catalog()));
        // 12/2026: plakát je jen jednou – záložka Plakát do vchodu na stránce Tisk a nástěnka; varianta „Zkoušíme“ se přepíná na něm.
        $this->assertNotContains('/admin/plakat?zkouska=1', array_column($hub, 1), 'plakát není v tiskových sestavách podruhé');
        $this->assertContains('/admin/plakat', ADMIN_HUBS[array_search('Tisk a nástěnka', array_column(ADMIN_HUBS, 0), true)][1]);
        $this->assertStringContainsString("'/admin/plakat' . (\$trial ? '' : '?zkouska=1')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/moda/poster.php'));
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_moda.php');
        $this->assertStringNotContainsString("plan_has('plakat", $routes, 've všech edicích');
    }

    /** iPad/Safari 12/2026: plakát přetekl na 2. stránku (Safari tiskne s vlastními okraji). Tiskové rozměry s rezervou. */
    public function testPrintSizesLeaveRoomForSafari(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('ověřeno s okraji 35 × 22 mm', $css);
        $this->assertStringContainsString('.tposter:not(.is-letter) .tp-qr { width: 40mm; }', $css);
        $this->assertStringContainsString('.tposter:not(.is-letter) .tp-title { font-size: 24pt; }', $css);
        $this->assertStringNotContainsString('counter(tp)', $css, 'čísla kroků v textu, ne v ::before (PDF z telefonu)');
    }
}
