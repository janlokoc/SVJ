<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Blok A – texty automatických e-mailů (app/ext/textyemailu_lib.php): výchozí texty beze změny, vlastní úvod a závěr s proměnnými,
 * povinná část (odkaz, zákonné upozornění) zůstává vždy, kontrola neznámých proměnných a odkazů, návrat k výchozímu textu.
 */
final class CommMailTextsTest extends TestCase
{
    /** Text zachyceného e-mailu (dekódovaný, s \n místo \r\n). */
    private static function plain(array $mail): string
    {
        return str_replace("\r\n", "\n", quoted_printable_decode((string) ($mail['body'] ?? '')));
    }
    protected function tearDown(): void
    {
        foreach (array_keys(MAIL_TEMPLATES) as $k) {
            mail_tpl_reset($k);
        }
    }

    public function testDefaultsKeepPreviousWording(): void
    {
        $text = mail_tpl_text('spotreba', ['jmeno' => 'Jana Nováková', 'mesic' => 'říjen 2026'], "na webu X je informace.\n\nZákonné upozornění.");
        $this->assertStringStartsWith("Dobrý den,\n\nna webu X", $text);
        $this->assertStringEndsWith("Zákonné upozornění.\n", $text);
        $upominka = mail_tpl_text('upominka', [], 'u jednotky 12/A/3 evidujeme nedoplatek.');
        $this->assertSame("Dobrý den,\n\nu jednotky 12/A/3 evidujeme nedoplatek.\n\nPokud jste platbu mezitím odeslali, považujte tuto zprávu za bezpředmětnou.\n\n" . site('name'), $upominka);
        $this->assertStringStartsWith('Výbor SVJ Vás zve: Shromáždění', mail_tpl_text('pozvanka-shromazdeni', [], 'Shromáždění se koná.'));
    }

    public function testCustomIntroAndOutroWithVariables(): void
    {
        $this->assertSame([], mail_tpl_save('upominka', "Dobrý den, {jmeno},\r\n\r\nposíláme připomenutí k jednotce {jednotka}.", 'S pozdravem výbor {dum}'));
        $cur = mail_tpl_get('upominka');
        $this->assertTrue($cur['custom']);
        $text = mail_tpl_text('upominka', ['jmeno' => 'Jana Nováková', 'jednotka' => '12/A/3', 'castka' => '1 250 Kč'], "POVINNÉ\nhttps://example.cz/platby");
        $this->assertSame("Dobrý den, Jana Nováková,\n\nposíláme připomenutí k jednotce 12/A/3.\n\nPOVINNÉ\nhttps://example.cz/platby\n\nS pozdravem výbor " . site('name'), $text);
    }

    public function testRequiredPartCannotBeBroken(): void
    {
        $this->assertNotSame([], mail_tpl_save('pozvanka-ucet', 'Ahoj {odkaz}', ''), 'neznámá proměnná');
        $errors = mail_tpl_errors('pozvanka-ucet', 'Klikněte sem: https://podvod.example.org', '');
        $this->assertContains('Do úvodu a závěru nepište odkazy – odkaz na web je v povinné části zprávy.', $errors);
        $this->assertContains('Úvodní text nesmí být prázdný (stačí třeba „Dobrý den,“).', mail_tpl_errors('pozvanka-ucet', '  ', ''));
        $this->assertNotSame([], mail_tpl_errors('spotreba', str_repeat('a', MAIL_TPL_MAX + 1), ''));
        $this->assertNotSame([], mail_tpl_errors('pozvanka-shromazdeni', 'Zveme Vás, {jmeno}:', ''), '{jmeno} u hromadné pozvánky nejde');
        $this->assertFalse(mail_tpl_get('pozvanka-ucet')['custom'], 'chybný text se neuložil');

        // I s prázdným závěrem zůstává povinná část (odkaz) celá.
        mail_tpl_save('pozvanka-ucet', 'Vítejte!', '');
        $user = one("SELECT * FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1");
        $hash = $user['invite_hash'];
        $exp = $user['invite_expires'];
        [$ok, $link] = send_account_invite($user);
        q('UPDATE users SET invite_hash = ?, invite_expires = ? WHERE id = ?', [$hash, $exp, $user['id']]);
        $this->assertTrue($ok);
        $mails = $this->mails();
        $body = self::plain(end($mails) ?: []);
        $this->assertStringContainsString("\n\nVítejte!\n\nÚčet si aktivujete", $body);
        $this->assertStringContainsString($link, $body);
    }

    public function testSavingDefaultTextOrResetRemovesCustomization(): void
    {
        mail_tpl_save('spotreba', 'Dobrý den, {jmeno},', 'Výbor');
        $this->assertTrue(mail_tpl_get('spotreba')['custom']);
        mail_tpl_reset('spotreba');
        $this->assertFalse(mail_tpl_get('spotreba')['custom']);
        mail_tpl_save('spotreba', MAIL_TEMPLATES['spotreba'][2], MAIL_TEMPLATES['spotreba'][3]);
        $this->assertSame('', setting('mailtpl_spotreba'), 'uložení výchozího textu nic neukládá');
    }

    public function testMeterNoticeUsesCustomText(): void
    {
        mail_tpl_save('spotreba', 'Dobrý den, {jmeno},', 'Za výbor {dum}');
        $ym = '2018-05';
        $unit = (int) val('SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1 ORDER BY uu.unit_id LIMIT 1');
        q('INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (?,?,?,?,?)', [$unit, 'tv', 'T-' . bin2hex(random_bytes(3)), 5, $ym . '-15']);
        try {
            $this->assertGreaterThan(0, meter_notice_send($ym));
            $body = self::plain($this->mails()[0] ?? []);
            $this->assertMatchesRegularExpression('/\nDobrý den, \S[^\n]*,\n\nna webu /u', $body);
            $this->assertStringContainsString('(zákon č. 67/2013 Sb., § 8a)', $body, 'zákonné upozornění zůstává');
            $this->assertStringContainsString('Za výbor ' . site('name'), $body);
        } finally {
            q('DELETE FROM readings WHERE unit_id = ? AND read_date = ?', [$unit, $ym . '-15']);
            q("DELETE FROM settings WHERE `key` = ?", ['meter_notice_units_' . $ym]);
        }
    }

    public function testPreviewMarksRequiredPart(): void
    {
        $this->loginAs('admin');
        $key = 'spotreba';
        $intro = 'Dobrý den, {jmeno},';
        $outro = '';
        $custom = false;
        $errors = [];
        $notice = null;
        $title = MAIL_TEMPLATES[$key][0];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/komunikace/text_edit.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Dobrý den, Jana Nováková,', $html, 'náhled s ukázkovými údaji');
        $this->assertStringContainsString('<mark title="Povinná část – doplní web">', $html);
        $this->assertStringContainsString('§ 8a', $html);
        $this->assertStringNotContainsString('value="reset"', $html, 'výchozí text nejde „vracet“');
        $this->assertSame('sablony-emailu', plan_feature_for('/admin/texty-emailu/upominka'));
        $this->assertSame('standard', PLAN_FEATURES['sablony-emailu'][0]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionUsesDefaults(): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('mailtpl_upominka', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [json_encode(['intro' => 'Vlastní', 'outro' => ''])]);
        setting('__reset');
        pq("UPDATE tenants SET billing = 1, plan = 'free', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $this->assertFalse(mail_tpl_get('upominka')['custom'], 'po skončení edice platí výchozí text');
        $this->assertStringStartsWith('Dobrý den,', mail_tpl_text('upominka', [], 'X'));
    }
}
