<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Čtyři články z 23. 12. 2026: neplacení příspěvků, reklamace vyúčtování, krátkodobé pronájmy a rok výboru. Lhůty ze zákona a shoda s tím, co web opravdu dělá. */
final class PruvodceDluhyRokTest extends TestCase
{
    private const FACTS = [
        'vlastnik-neplati-prispevky' => ['nejméně 7 dnů před podáním návrhu', '§ 142a', 'do 15 dnů od doručení', '§ 172', '§ 174 odst. 1', '1 000 Kč při částce do 20 000 Kč', '400 Kč do 10 000 Kč',
            'do výše jedné desetiny výtěžku', 'o 8 procentních bodů', '<strong>tři roky</strong>', '§ 1184', 'nejméně 30 dnů', 'Nevyvěšujte seznam dlužníků'],
        'reklamace-vyuctovani-sluzeb' => ['§ 8 odst. 1', '§ 8 odst. 2', '30 dnů od jejich předložení', 'nejpozději do 4 měsíců ode dne doručení', '50 Kč za každý započatý den', '§ 7 odst. 4'],
        'kratkodobe-pronajmy-v-dome' => ['26 Cdo 854/2022', '§ 245', '§ 1176', '§ 1182 odst. 3', 'oznámení, ne žádost o povolení', '§ 1184', '26 Cdo 2128/2023', '§ 230', '§ 294', 'nejvýše 60 po sobě jdoucích dnů'],
        'rok-vyboru' => ['Do 30. dubna, zákon', 'nejméně jednou do roka (§ 1207 odst. 1)', 'do 20. dne následujícího měsíce', 'do 30. srpna', '§ 4 odst. 4'],
    ];

    public function testArticlesRenderWithVerifiedFacts(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (self::FACTS as $slug => $needles) {
            $this->assertArrayHasKey($slug, PRUVODCE);
            $a = PRUVODCE[$slug];
            $this->assertSame('2026-12-23', $a[2], $slug);
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView(['title' => $a[0], 'slug' => $slug, 'a' => $a]);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, $slug . ': ' . $needle);
            }
            $this->assertStringContainsString('Ověřeno k 23. 12. 2026', $html, $slug);
            // Odkazy na jiné články vedou na článek, který existuje.
            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            preg_match_all("~url\\('/pruvodce/([a-z-]+)'\\)~", $body, $m);
            $this->assertNotEmpty($m[1], $slug);
            foreach ($m[1] as $target) {
                $this->assertArrayHasKey($target, PRUVODCE, $slug . ' → ' . $target);
                $this->assertNotSame($slug, $target, $slug . ' odkazuje sám na sebe');
            }
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    public function testArticlesMatchWhatTheWebDoes(): void
    {
        $dir = dirname(__DIR__, 2) . '/app/views/ext/pruvodce/';
        // Výzva: zákonné minimum a výchozí lhůta ve webu; promlčení tři roky, připomínka půl roku předem.
        $this->assertSame([7, 15, 3, 180], [VYM_NOTICE_MIN_DAYS, VYM_NOTICE_DEFAULT_DAYS, VYM_PRESCRIPTION_YEARS, VYM_WARN_DAYS]);
        // Námitky: 30 dnů na podání i na odpověď, vyúčtování do 4 měsíců.
        $this->assertSame([30, 30, 4], [MODF_OBJECTION_DAYS, MODF_ANSWER_DAYS, MODF_DELIVERY_MONTHS]);
        $this->assertSame('2026-05-20', modf_objection_deadline('2026-04-20'), 'příklad v článku');
        $this->assertSame('2026-07-25', modf_answer_deadline('2026-06-25'), 'příklad v článku');
        // Rok výboru: termíny v článku a v ročním kalendáři webu se shodují.
        $rok = (string) file_get_contents($dir . 'rok-vyboru.php');
        $months = [1 => 'ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
        foreach (AP_CALENDAR as $k => [, $md]) {
            [$mo, $d] = array_map('intval', explode('-', $md));
            $text = match ($k) {
                'pojisteni' => 'Září, doporučení',
                'odecty' => 'K 31. prosinci',
                default => 'Do ' . $d . '. ' . $months[$mo],
            };
            $this->assertStringContainsString($text, $rok, $k);
        }
    }

    private function renderView(array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/article.php';
        return (string) ob_get_clean();
    }
}
