<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Partnerský portál: zapomenuté heslo (app/partner_lib.php partner_reset_*, app/partner_portal.php, app/views/partner/login.php). */
final class PartnerResetTest extends TestCase
{
    private function worker(string $hash = 'x', int $partnerActive = 1): array
    {
        $u = bin2hex(random_bytes(4));
        pq('INSERT INTO partners (name, email, active, created_at) VALUES (?,?,?,?)', ['Správa ' . $u, 'f' . $u . '@example.org', $partnerActive, date('Y-m-d H:i:s')]);
        $pid = (int) platform_db()->lastInsertId();
        pq('INSERT INTO partner_users (partner_id, name, email, password_hash, created_at) VALUES (?,?,?,?,?)',
            [$pid, 'Petra Nová', 'reset.' . $u . '@example.org', $hash === 'x' ? password_hash('stare-heslo-123', PASSWORD_DEFAULT) : $hash, date('Y-m-d H:i:s')]);
        return pq('SELECT * FROM partner_users WHERE id = ?', [(int) platform_db()->lastInsertId()])->fetch();
    }

    private function mailsTo(string $to): array
    {
        return array_values(array_filter($this->mails(), fn($m) => strtolower($m['to']) === strtolower($to)));
    }

    private function render(array $vars): string
    {
        extract($vars + ['error' => null, 'invitee' => null, 'sent' => false]);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/partner/login.php';
        return (string) ob_get_clean();
    }

    public function testRequestMailsOneTimeLinkWithLimitedValidity(): void
    {
        $u = $this->worker();
        $link = partner_reset_request(strtoupper($u['email']));
        $this->assertMatchesRegularExpression('~/partner/obnova-hesla/[a-f0-9]{64}$~', $link);
        $this->assertCount(1, $this->mailsTo($u['email']));
        $token = substr($link, -64);
        $row = pq('SELECT invite_hash, invite_expires FROM partner_users WHERE id = ?', [$u['id']])->fetch();
        $this->assertSame(hash('sha256', 'reset:' . $token), $row['invite_hash'], 'v databázi jen otisk');
        $this->assertLessThanOrEqual(time() + PARTNER_RESET_TTL + 5, strtotime($row['invite_expires']));
        $this->assertSame((int) $u['id'], (int) partner_reset_user($token)['id']);
        // Odkaz nejde použít jako pozvánku (ta přihlásí bez dvoufázového ověření).
        $this->assertFalse(pq('SELECT * FROM partner_users WHERE invite_hash = ?', [hash('sha256', $token)])->fetch());
        // Po vypršení neplatí.
        pq('UPDATE partner_users SET invite_expires = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 1), $u['id']]);
        $this->assertNull(partner_reset_user($token));
        $this->assertNull(partner_reset_user('nesmysl'));
    }

    public function testNoMailForUnknownPendingOrInactiveAccount(): void
    {
        $this->assertSame('', partner_reset_request('nikdo.' . bin2hex(random_bytes(3)) . '@example.org'));
        $pending = $this->worker('!');
        $this->assertSame('', partner_reset_request($pending['email']), 'čekající pozvánka se nepřepíše');
        $off = $this->worker('x', 0);
        $this->assertSame('', partner_reset_request($off['email']));
        $this->assertSame([], $this->mailsTo($pending['email']));
        $this->assertSame([], $this->mailsTo($off['email']));
    }

    public function testPerAccountLimit(): void
    {
        $u = $this->worker();
        for ($i = 0; $i < PARTNER_RESET_PER_ACCOUNT; $i++) {
            $this->assertNotSame('', partner_reset_request($u['email']));
        }
        $this->assertSame('', partner_reset_request($u['email']), 'další e-mail na stejný účet až za 15 minut');
        $this->assertCount(PARTNER_RESET_PER_ACCOUNT, $this->mailsTo($u['email']));
    }

    public function testLoginPageLinksAndForgotViewDoesNotRevealAccount(): void
    {
        $html = $this->render(['mode' => 'login']);
        $this->assertStringContainsString('Zapomněli jste heslo?', $html);
        $this->assertStringContainsString('/zapomenute-heslo', $html);
        $this->assertStringContainsString('Požádat o partnerský účet', $html);
        $this->assertStringContainsString('/pro-spravce/ucet', $html);
        $this->assertStringNotContainsString('mailto:', $html);
        $form = $this->render(['mode' => 'forgot']);
        $this->assertStringContainsString('name="_csrf"', $form);
        $this->assertStringContainsString('name="email"', $form);
        $sent = $this->render(['mode' => 'forgot', 'sent' => true]);
        $this->assertStringContainsString('Pokud účet s tímto e-mailem existuje', $sent);
        $reset = $this->render(['mode' => 'reset', 'invitee' => ['email' => 'a@example.org', 'totp_enabled' => 1]]);
        $this->assertStringContainsString('name="password2"', $reset);
        $this->assertStringContainsString('name="_csrf"', $reset);
        $this->assertStringContainsString('kód z ověřovací aplikace', $reset);
        $this->assertStringContainsString('Požádejte o nový', $this->render(['mode' => 'reset-bad']));
    }

    public function testPortalRoutesUseRateLimitAndKeepTwoFactor(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/partner_portal.php');
        $this->assertStringContainsString("if (\$PATH === '/zapomenute-heslo')", $src);
        $this->assertMatchesRegularExpression('~zapomenute-heslo.*?\$blocked\(\).*?\$failed\(\);.*?partner_reset_request~s', $src);
        $this->assertMatchesRegularExpression("~obnova-hesla.*?totp_enabled.*?ppending.*?redirect\('/overeni'\)~s", $src);
    }
}
