<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Odpovědi výborů na papírový dopis: stránka /nazor a konzole → Odpovědi na dopisy (app/ext/nazor_lib.php). */
final class NazorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        opinions_schema();
        pq('DELETE FROM committee_opinions');
    }

    private static function view(string $name, array $data): string
    {
        extract($data);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/nazor/' . $name . '.php';
        return (string) ob_get_clean();
    }

    public function testOneAnswerIsEnoughAndContactIsOptional(): void
    {
        $this->assertSame('', opinion_save(['time' => ' Dotazy sousedů ']));
        $r = opinions_all()[0];
        $this->assertSame(['Dotazy sousedů', '', '', '', '', 0], [$r['time'], $r['inform'], $r['blocker'], $r['house'], $r['contact'], (int) $r['news']]);
        $this->assertNotSame('', opinion_save(['house' => 'Zahradní 12', 'contact' => 'jana@example.cz']), 'bez jediné odpovědi se nic neuloží');
        $this->assertCount(1, opinions_all());
    }

    public function testBadContactIsRefusedAndNewsNeedsMail(): void
    {
        $this->assertStringContainsString('vynechat', opinion_save(['time' => 'x', 'contact' => 'zavolejte']));
        $this->assertStringContainsString('e-mail', opinion_save(['time' => 'x', 'news' => '1']));
        $this->assertStringContainsString('e-mail', opinion_save(['time' => 'x', 'news' => '1', 'contact' => '777 123 456']));
        $this->assertCount(0, opinions_all());
        $this->assertSame('', opinion_save(['time' => 'x', 'news' => '1', 'contact' => 'jana@example.cz']));
        $this->assertSame(1, (int) opinions_all()[0]['news']);
    }

    public function testOperatorGetsMail(): void
    {
        $prev = pset('contact_email');
        pset_save('contact_email', 'provoz@example.cz');
        opinion_save(['inform' => 'Nástěnka ve vchodu', 'house' => "Zahradní 12\r\nBcc: x@example.cz", 'contact' => 'jana@example.cz']);
        pset_save('contact_email', $prev);
        $all = $this->mails();
        $mail = end($all) ?: [];
        $this->assertSame('provoz@example.cz', $mail['to'] ?? $mail[0] ?? '');
        $subject = mb_decode_mimeheader((string) ($mail['subject'] ?? $mail[1] ?? ''));
        $this->assertStringContainsString('Odpověď výboru na dopis', $subject);
        $this->assertSame('Zahradní 12 Bcc: x@example.cz', opinions_all()[0]['house'], 'konec řádku se do předmětu nedostane');
    }

    public function testLongTextIsCutAndDailyCapHolds(): void
    {
        opinion_save(['time' => str_repeat('á', OPINION_MAX + 50)]);
        $this->assertSame(OPINION_MAX, mb_strlen(opinions_all()[0]['time']));
        for ($i = 1; $i < OPINIONS_PER_DAY; $i++) {
            pq('INSERT INTO committee_opinions (created_at, time) VALUES (?, ?)', [date('Y-m-d H:i:s'), 'x']);
        }
        $this->assertStringContainsString('přetížený', opinion_save(['time' => 'další']));
    }

    public function testDeletedByOperatorAndAfterTwoYears(): void
    {
        opinion_save(['time' => 'staré']);
        pq("UPDATE committee_opinions SET created_at = '2020-01-01 10:00:00'");
        $this->assertCount(0, opinions_all());
        opinion_save(['time' => 'nové']);
        $id = (int) opinions_all()[0]['id'];
        $this->assertTrue(opinion_delete($id));
        $this->assertFalse(opinion_delete($id));
        $this->assertStringContainsString('Odpovědi na náš dopis 2 roky', PLATFORM_PRIVACY);
    }

    public function testViewsEscapeAndKeepWhatWasWritten(): void
    {
        opinion_save(['time' => '<script>alert(1)</script>', 'house' => '<b>Dům</b>']);
        $html = self::view('console', ['rows' => opinions_all()]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>Dům</b>', $html);
        $_POST = ['time' => 'Rozepsaná "odpověď"'];
        $form = self::view('stranka', ['done' => null, 'error' => 'Chyba']);
        $_POST = [];
        $this->assertStringContainsString('Rozepsaná &quot;odpověď&quot;', $form);
        $this->assertStringContainsString('name="_csrf"', $form);
        $this->assertStringContainsString('dum=Zahradn%C3%AD%2012', self::view('stranka', ['done' => ['house' => 'Zahradní 12', 'contact' => true], 'error' => '']));
    }

    public function testGiftIsPremiumWithValueFromPriceList(): void
    {
        $prev = pset('price_premium');
        pset_save('price_premium', '1990');
        $this->assertSame(497, opinion_gift_value());
        $html = str_replace("\u{a0}", ' ', self::view('stranka', ['done' => null, 'error' => '']));
        $this->assertStringContainsString('3 měsíce Premium zdarma', $html);
        $this->assertStringNotContainsString('kredit', $html, 'bez kreditu (rozhodnutí provozovatele 29. 12. 2026)');
        $this->assertStringContainsString('Hodnota 497 Kč', $html);
        pset_save('price_premium', '2400');
        $this->assertSame(600, opinion_gift_value(), 'hodnota jde podle ceníku');
        pset_save('price_premium', $prev);
        opinion_save(['time' => 'x']);
        $all = $html . self::view('console', ['rows' => opinions_all()]) . self::view('stranka', ['done' => ['house' => '', 'contact' => true], 'error' => '']);
        $this->assertStringContainsString('Předplatné → edice Premium', $all);
        $this->assertStringNotContainsString('Standard', $all);
        $this->assertStringNotContainsString('60 dní', $all);
    }

    public function testPageIsNotIndexedNorListed(): void
    {
        $root = dirname(__DIR__, 2);
        $src = (string) file_get_contents($root . '/app/ext/site_nazor.php');
        $this->assertStringContainsString("header('X-Robots-Tag: noindex')", $src);
        $this->assertStringContainsString("post('website') !== ''", $src, 'odpověď robota se neuloží');
        $this->assertSame('obchod', console_current('/odpovedi')[0]);
        $this->assertTrue(visit_countable('GET', '/nazor', 'Mozilla/5.0 (iPhone)'));
    }
}
