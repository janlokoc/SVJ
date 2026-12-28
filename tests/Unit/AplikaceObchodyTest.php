<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Podklady pro Google Play a App Store (mobile/obchody): limity délky, žádné ceny ani tajné údaje, soulad s webem. */
final class AplikaceObchodyTest extends TestCase
{
    private const DIR = __DIR__ . '/../../mobile/obchody/';

    private static function text(string $file): string
    {
        return rtrim((string) file_get_contents(self::DIR . $file), "\n");
    }

    public function testTextsFitStoreLimits(): void
    {
        $chars = ['google-play/cs-CZ/title.txt' => 30, 'google-play/cs-CZ/short_description.txt' => 80, 'google-play/cs-CZ/full_description.txt' => 4000,
            'google-play/cs-CZ/release_notes.txt' => 500, 'app-store/cs/name.txt' => 30, 'app-store/cs/subtitle.txt' => 30, 'app-store/cs/promotional_text.txt' => 170,
            'app-store/cs/description.txt' => 4000, 'app-store/cs/release_notes.txt' => 4000];
        foreach ($chars as $file => $max) {
            $len = mb_strlen(self::text($file));
            $this->assertGreaterThan(1, $len, $file);
            $this->assertLessThanOrEqual($max, $len, $file);
        }
        // Klíčová slova a poznámky pro schvalovatele počítá Apple v bajtech.
        foreach (['app-store/cs/keywords.txt' => 100, 'app-store/review_notes.txt' => 4000] as $file => $max) {
            $this->assertGreaterThan(1, strlen(self::text($file)), $file);
            $this->assertLessThanOrEqual($max, strlen(self::text($file)), $file);
        }
        $name = mb_strtolower(self::text('app-store/cs/name.txt'));
        $words = explode(',', self::text('app-store/cs/keywords.txt'));
        $this->assertSame($words, array_unique($words));
        foreach ($words as $w) {
            $this->assertGreaterThan(2, mb_strlen($w), $w);
            $this->assertStringNotContainsString(mb_strtolower($w), $name, 'název aplikace se v klíčových slovech neopakuje');
        }
    }

    /** Název je v obou obchodech i v návodu pro provozovatele stejný a jde najít podle slova SVJ. */
    public function testStoreNameIsTheSameEverywhere(): void
    {
        $name = self::text('google-play/cs-CZ/title.txt');
        $this->assertSame('Společný WEB: web pro SVJ', $name);
        $this->assertSame($name, self::text('app-store/cs/name.txt'));
        $this->assertSame(2, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/operator_todo_data.php'), 'název „' . $name . '“'));
    }

    /** Tlačítko „Můj dům web nemá“ je v obou aplikacích, popisují ho texty obchodů a vede na registraci bez ceníku. */
    public function testHouseWithoutSiteButton(): void
    {
        $mobile = dirname(self::DIR) . '/';
        foreach (['android/app/src/main/res/values/strings.xml', 'ios/Aplikace/VyberDomuViewController.swift', 'obchody/google-play/cs-CZ/full_description.txt',
            'obchody/app-store/cs/description.txt', 'obchody/app-store/review_notes.txt'] as $f) {
            $this->assertStringContainsString('Můj dům web nemá', (string) file_get_contents($mobile . $f), $f);
        }
        foreach (['android/app/src/main/java/cz/spolecnyweb/app/PickHouseActivity.kt', 'ios/Aplikace/Nastaveni.swift'] as $f) {
            $this->assertStringContainsString('/registrace?aplikace=1"', (string) file_get_contents($mobile . $f), $f);
        }
    }

    public function testTextsHaveNoPricesOrSecrets(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::DIR, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            $t = (string) file_get_contents($f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/BEGIN [A-Z ]*PRIVATE KEY|password\s*[:=]\s*\S|heslo\s*:\s*\S/iu', $t, $f->getFilename());
            if ($f->getExtension() === 'txt' && $f->getFilename() !== 'review_notes.txt') {
                $this->assertDoesNotMatchRegularExpression('/\d\s*(Kč|USD|€)|\bedic|kredit|ceník/iu', $t, $f->getFilename() . ': ceny a nákup do textů obchodů nepatří');
            }
        }
        $this->assertStringContainsString('demo.spolecnyweb.cz', self::text('app-store/review_notes.txt'));
    }

    /** Poznámky pro schvalovatele a stránka o smazání účtu popisují skutečné nadpisy a tlačítka webu. */
    public function testDeletionPathMatchesRealScreens(): void
    {
        $root = dirname(__DIR__, 2);
        $gdpr = (string) file_get_contents($root . '/app/views/gdpr.php');
        $account = (string) file_get_contents($root . '/app/views/account.php');
        $this->assertStringContainsString('Moje údaje a soukromí', $account);
        foreach (['Zrušit můj účet', 'Zrušit můj účet a smazat údaje', 'Stáhnout všechny moje údaje'] as $label) {
            $this->assertStringContainsString($label, $gdpr);
        }
        foreach (['Můj účet', 'Moje údaje a soukromí', 'Zrušit můj účet'] as $label) {
            $this->assertStringContainsString($label, PLATFORM_DELETION);
            $this->assertStringContainsString($label, self::text('app-store/review_notes.txt'));
        }
        $bar = (string) file_get_contents($root . '/app/views/layout.php');
        foreach (['vlastník', 'nájemník', 'správce (výbor)'] as $role) {
            $this->assertStringContainsString("'" . $role . "'", $bar, 'lišta ukázky');
            $this->assertStringContainsString('"' . $role . '"', self::text('app-store/review_notes.txt'));
        }
        $this->assertStringContainsString('Společný WEB', PLATFORM_DELETION, 'Google chce na stránce název aplikace');
        $this->assertStringContainsString('jediný správce', PLATFORM_DELETION);
        $this->assertStringContainsString('Zapomněli jste heslo?', (string) file_get_contents($root . '/app/views/login.php'));
    }

    /** Stránka tvrdí, co se smaže a co zůstane: ověření na skutečné databázi domu. */
    public function testDeletionKeepsWhatThePageSays(): void
    {
        q("INSERT INTO users (name, email, role, password_hash) VALUES ('Zkušební Osoba', ?, 'resident', 'x')", ['smazani-' . bin2hex(random_bytes(3)) . '@example.cz']);
        $id = (int) db()->lastInsertId();
        $post = $ticket = 0;
        try {
            $admin = (int) val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
            $now = date('Y-m-d H:i:s');
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, (int) val('SELECT MIN(id) FROM units')]);
            q('INSERT INTO messages (from_id, to_id, body, created_at) VALUES (?,?,?,?)', [$id, $admin, 'zkouška výmazu', $now]);
            q('INSERT INTO forum_posts (title, body, author_id) VALUES (?,?,?)', ['Zkouška výmazu', 'text', $id]);
            $post = (int) db()->lastInsertId();
            q('INSERT INTO tickets (user_id, subject, body) VALUES (?,?,?)', [$id, 'Zkouška výmazu', 'text']);
            $ticket = (int) db()->lastInsertId();
            passkey_ready();
            $this->assertNull(sso_site_link($id, ['provider' => 'google', 'subject' => 'zkouska-' . $id, 'email' => 'zkouska@example.cz']));
            q('INSERT INTO passkeys (cred_id, user_id, public_key, sign_count, name, created_at, last_used) VALUES (?,?,?,?,?,?,?)', ['zkouska-' . $id, $id, 'k', 0, 'telefon', $now, $now]);
            q('INSERT INTO push_subs (user_id, endpoint, created_at) VALUES (?,?,?)', [$id, 'https://example.cz/' . $id, $now]);

            q('DELETE FROM users WHERE id = ?', [$id]);   // totéž dělá /muj-ucet/smazat-ucet i smazání výborem
            account_links_delete($id);
            foreach (['user_units', 'user_sso', 'passkeys', 'push_subs'] as $table) {
                $this->assertSame(0, (int) val("SELECT COUNT(*) FROM $table WHERE user_id = ?", [$id]), $table);
            }
            $this->assertSame(0, (int) val("SELECT COUNT(*) FROM messages WHERE body = 'zkouška výmazu'"));
            foreach (['forum_posts' => ['author_id', $post], 'tickets' => ['user_id', $ticket]] as $table => [$col, $row]) {
                $r = one("SELECT * FROM $table WHERE id = ?", [$row]);
                $this->assertNotNull($r, $table . ' zůstává');
                $this->assertNull($r[$col], $table . ' bez vazby na účet');
            }
        } finally {
            q('DELETE FROM forum_posts WHERE id = ?', [$post]);
            q('DELETE FROM tickets WHERE id = ?', [$ticket]);
            q('DELETE FROM users WHERE id = ?', [$id]);
            account_links_delete($id);
        }
        foreach (['routes_gdpr.php', 'routes_admin.php'] as $f) {
            $this->assertMatchesRegularExpression("/DELETE FROM users WHERE id = \\?', \\[\\\$id\\]\\);[^\n]*\n\s*account_links_delete\\(\\\$id\\);/", (string) file_get_contents(dirname(__DIR__, 2) . '/app/' . $f), $f);
        }
    }

    /** Zdrojové kódy aplikací na hosting nepatří. */
    public function testMobileIsNotDeployed(): void
    {
        $wf = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/nasazeni.yml');
        $this->assertMatchesRegularExpression('~tar [^\n]*--exclude=\./mobile ~', $wf);
    }
}
