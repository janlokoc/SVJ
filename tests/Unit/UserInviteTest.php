<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Web hesla negeneruje: nový uživatel dostane e-mail a heslo si zvolí sám; „nové heslo“ pošle odkaz. */
final class UserInviteTest extends TestCase
{
    public function testNewUserGetsInviteWithoutPassword(): void
    {
        $this->loginAs('admin');
        $email = 'novy.spravce.' . bin2hex(random_bytes(3)) . '@example.cz';
        $this->assertNotFalse(filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL), 'testovací dům má odesílatele');
        [$id, $how] = user_create_new(['Martin Zkušební', $email, 'admin', '', 1, 'owner', 1, '']);
        $this->assertSame('invite', $how);
        $this->assertSame(NO_PASSWORD, val('SELECT password_hash FROM users WHERE id = ?', [$id]), 'bez hesla – zvolí si ho sám');
        $this->assertCount(1, array_filter($this->mails(), fn($m) => str_contains((string) ($m['to'] ?? ''), $email)), 'pozvánka odešla');
        q('DELETE FROM users WHERE id = ?', [$id]);
    }

    public function testNoGeneratedPasswordsInAdmin(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['app/routes_admin.php', 'app/views/admin/users.php', 'app/views/admin/user_form.php', 'app/lib.php'] as $f) {
            $code = (string) file_get_contents("$root/$f");
            $this->assertDoesNotMatchRegularExpression('/random_password\(\)(?!:)/', preg_replace('/function random_password\(\)/', '', $code), $f);
            $this->assertStringNotContainsString('Dočasné heslo', $code, $f);
        }
        $this->assertStringContainsString('send_password_reset($u)', (string) file_get_contents("$root/app/routes_admin.php"), 'Nové heslo = odkaz e-mailem');
    }
}
