<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Články k úřední poště, hlídači přeplatků, papírům domu a účetnímu deníku: tvrzení z předpisů, příklad lhůty, odkazy a co web opravdu umí. */
final class PruvodceNoveFunkceTest extends TestCase
{
    private const FACTS = [
        'zprava-v-datove-schrance' => ['§ 17 odst. 3 a 4', '<strong>desátý den</strong>', '§ 5 odst. 1', '§ 8 odst. 3', '§ 8 odst. 8', '§ 9 odst. 2', '90 dnů', 'do 15 dnů', 'do 30 dnů', '§ 172 odst. 1', '§ 173 odst. 1', '§ 41 správního řádu', 'web sám nestahuje'],
        'dodavatel-zdrazil' => ['§ 1759', '§ 1752 odst. 1', '§ 1765 odst. 1', '§ 2997 odst. 1', '§ 2991', '<strong>tři roky</strong>', '§ 1999 odst. 1', '§ 1208 písm. g)', 'malý vzorek'],
        'papiry-po-minulem-vyboru' => ['§ 158a', '§ 167 písm. d)', '§ 167 písm. c)', '§ 31 odst. 2 písm. a)', '§ 31 odst. 2 písm. b)', '<strong>45 let</strong>', '§ 35a odst. 4 písm. c)', '§ 32 odst. 3', 'Zákon lhůtu neurčuje', 'i v edici Zdarma'],
        'ucetnictvi-svj' => ['§ 1f odst. 1 písm. d)', '§ 9 odst. 3 a 4', '11 milionů Kč', '22 milionů Kč', '§ 13a odst. 1', '§ 9 odst. 5', '§ 5 odst. 2', 'závěrka v deníku nejsou'],
    ];

    private function article(string $slug): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/' . $slug . '.php';
        return (string)ob_get_clean();
    }

    public function testArticlesKeepVerifiedFacts(): void
    {
        foreach (self::FACTS as $slug => $facts) {
            $html = $this->article($slug);
            foreach ($facts as $f) $this->assertStringContainsString($f, $html, "$slug: $f");
            $this->assertNotNull(pruvodce_foto($slug), $slug);
            $this->assertGreaterThan(0, pruvodce_foto($slug)['width'], $slug);
            preg_match_all('~href="[^"]*/pruvodce/([a-z-]+)"~', $html, $m);
            $this->assertNotEmpty($m[1], $slug);
            foreach ($m[1] as $cil) $this->assertArrayHasKey($cil, PRUVODCE, "$slug odkazuje na $cil");
        }
    }

    public function testDeadlineExampleIsCalculatedCorrectly(): void
    {
        $dodano = new DateTimeImmutable('2027-01-04');
        $doruceno = $dodano->modify('+10 days');
        $konec = $doruceno->modify('+15 days');
        $this->assertSame(['1 2027-01-04', '4 2027-01-14', '5 2027-01-29', '2 2027-01-19'], array_map(fn($d) => $d->format('N Y-m-d'), [$dodano, $doruceno, $konec, $dodano->modify('+15 days')]));
        $html = $this->article('zprava-v-datove-schrance');
        foreach (['pondělí 4. ledna 2027', 'čtvrtek 14. ledna 2027', 'pátek 29. ledna 2027', 'už 19. ledna'] as $t) $this->assertStringContainsString($t, $html);
    }

    public function testElevatorPricesComeFromTheSameSampleAsTheCheck(): void
    {
        $html = $this->article('dodavatel-zdrazil');
        foreach (['q1', 'median', 'q3'] as $k) $this->assertStringContainsString('>' . number_format(HLP_VYTAH[$k], 0, ',', '&nbsp;') . '<', $html);
        $this->assertStringContainsString(HLP_VYTAH['n'] . ' cen z ' . HLP_VYTAH['contracts'] . ' smluv', $html);
        $this->assertStringContainsString('Prvních ' . HLP_FREE_DOCS . ' dokladů', $html);
    }
}
