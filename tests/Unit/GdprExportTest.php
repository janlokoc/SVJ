<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Export údajů člověka: co web slibuje, že výbor nevidí (soukromé zprávy, anonymní ankety), má v souboru jen on sám. */
final class GdprExportTest extends TestCase
{
    private const SECRET = 'tajny-vzkaz-sousedovi';
    private int $uid;
    /** @var int[] */
    private array $surveys = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('gdpr_export')) {
            $route = fn(...$a) => null;   // stránky se jen zaregistrují, test volá funkce
            require_once dirname(__DIR__, 2) . '/app/routes_gdpr.php';
        }
        $admin = $this->loginAs('admin');
        q("INSERT INTO users (name, email, role, kind, password_hash) VALUES ('Soused Zkušební', ?, 'resident', 'owner', 'x')", ['gdpr-' . bin2hex(random_bytes(3)) . '@example.cz']);
        $this->uid = (int) db()->lastInsertId();
        q('INSERT INTO messages (from_id, to_id, body, created_at) VALUES (?,?,?,?)', [$this->uid, $admin['id'], self::SECRET, date('Y-m-d H:i:s')]);
        foreach (['Anonymní anketa' => 1, 'Jmenovitá anketa' => 0] as $title => $anonymous) {
            q('INSERT INTO surveys (title, body, closes_at, anonymous, published, created_at) VALUES (?,?,?,?,1,?)', [$title, '', '', $anonymous, date('Y-m-d H:i:s')]);
            $this->surveys[] = $sid = (int) db()->lastInsertId();
            q('INSERT INTO survey_options (survey_id, label, sort) VALUES (?,?,0)', [$sid, 'Ano']);
            q('INSERT INTO survey_answers (survey_id, option_id, user_id, answered_at) VALUES (?,?,?,?)', [$sid, (int) db()->lastInsertId(), $this->uid, date('Y-m-d H:i:s')]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->surveys as $sid) {
            q('DELETE FROM survey_answers WHERE survey_id = ?', [$sid]);
            q('DELETE FROM survey_options WHERE survey_id = ?', [$sid]);
            q('DELETE FROM surveys WHERE id = ?', [$sid]);
        }
        q('DELETE FROM messages WHERE from_id = ?', [$this->uid]);
        q('DELETE FROM users WHERE id = ?', [$this->uid]);
        parent::tearDown();
    }

    public function testPersonGetsEverything(): void
    {
        $d = gdpr_export($this->uid);
        $this->assertSame([self::SECRET], array_column($d['zprávy'], 'text'));
        $this->assertCount(2, $d['odpovědi v anketách']);
        $this->assertArrayHasKey('zablokovaní lidé', $d);
    }

    public function testCommitteeDoesNotGetPrivateParts(): void
    {
        $d = gdpr_export($this->uid, false);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($d, JSON_UNESCAPED_UNICODE));
        foreach (GDPR_OWN_ONLY as $k) {
            $this->assertArrayNotHasKey($k, $d);
        }
        $this->assertSame(['Jmenovitá anketa'], array_column($d['odpovědi v anketách'], 'anketa'));
        $this->assertSame('Soused Zkušební', $d['účet']['jméno'], 'ostatní údaje výbor k vyřízení žádosti dostane');
        $this->assertArrayHasKey('poznámka', $d);
    }

    /** Správce, podpora ani kontrolní komise se k úplnému exportu nedostanou. */
    public function testRoutesUseReducedExport(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_gdpr.php');
        $route = substr($src, (int) strpos($src, "'/admin/uzivatele/(\\d+)/udaje.json'"));
        $this->assertStringContainsString('gdpr_export($id, false)', $route);
        $this->assertStringContainsString('is_audit()', $route);
        $this->assertSame(2, substr_count($src, "gdpr_export((int) \$u['id'], !support_mode())"));
        $form = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/user_form.php');
        $this->assertStringContainsString("!empty(\$u['id']) && !is_audit()", $form);
    }
}
