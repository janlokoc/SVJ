<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nový uživatel z formuláře: výchozí je pozvánka e-mailem (heslo si nastaví sám); bez ní dočasné heslo k předání. */
final class UserInviteTest extends TestCase
{
    private function args(string $email): array
    {
        return ['Martin Zkušební', $email, 'admin', '', 1, 'owner', 1, ''];
    }

    public function testInviteSendsSetPasswordMail(): void
    {
        $this->loginAs('admin');
        $email = 'novy.spravce.' . bin2hex(random_bytes(3)) . '@example.cz';
        $this->assertNotFalse(filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL), 'testovací dům má odesílatele');
        [$id, $how] = user_create_new($this->args($email), true);
        $this->assertSame('invite', $how);
        $this->assertSame(NO_PASSWORD, val('SELECT password_hash FROM users WHERE id = ?', [$id]), 'bez hesla – nastaví si ho sám');
        $mail = array_values(array_filter($this->mails(), fn($m) => str_contains((string) ($m['to'] ?? ''), $email)));
        $this->assertCount(1, $mail, 'pozvánka odešla');
        q('DELETE FROM users WHERE id = ?', [$id]);
    }

    public function testWithoutInviteGivesTemporaryPassword(): void
    {
        $this->loginAs('admin');
        $email = 'novy.spravce.' . bin2hex(random_bytes(3)) . '@example.cz';
        $before = count($this->mails());
        [$id, $how, $pass] = user_create_new($this->args($email), false);
        $this->assertSame('password', $how);
        $this->assertTrue(password_verify($pass, (string) val('SELECT password_hash FROM users WHERE id = ?', [$id])));
        $this->assertSame(1, (int) val('SELECT must_change_password FROM users WHERE id = ?', [$id]));
        $this->assertCount($before, $this->mails(), 'nic se neposlalo');
        q('DELETE FROM users WHERE id = ?', [$id]);
        $this->assertStringContainsString('Uživateli jsme nic neposlali.', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/users.php'));
    }
}
