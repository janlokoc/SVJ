<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * „Kdo to je“ (12/2026): formulář uživatele má jednu volbu místo role, vztahu k domu a funkce; hodnoty se dopočítají
 * do stávajících sloupců. Stávající účty se zobrazí podle uložených hodnot a uložením beze změny se nic nezmění.
 * Oprávnění správce webu nesmí vzniknout omylem ani jinou cestou. Vlastník s jednotkou jde přidat jedním formulářem.
 */
final class KdoToJeTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $email) {
            q('DELETE FROM user_units WHERE user_id IN (SELECT id FROM users WHERE email = ?)', [$email]);
            q('DELETE FROM users WHERE email = ?', [$email]);
        }
        $this->cleanup = [];
        parent::tearDown();
    }

    public function testDemoUsersAreDerivedCorrectly(): void
    {
        $who = [];
        foreach (all('SELECT * FROM users') as $u) {
            $who[$u['email']] = user_who($u, (bool) user_unit_ids((int) $u['id']));
        }
        $this->assertSame('chair', $who['jana.vyborova@example.cz'], 'předsedkyně, správce webu');
        $this->assertSame('board', $who['tomas.dvorak@example.cz']);
        $this->assertSame('board', $who['eva.svobodova@example.cz'], 'místopředsedkyně');
        $this->assertSame('kk', $who['martin.kucera@example.cz']);
        $this->assertSame('kk', $who['hana.prochazkova@example.cz'], 'předsedkyně kontrolní komise');
        $this->assertSame('tenant', $who['lukas.cerny@example.cz']);
        $this->assertSame('owner', $who['petr.novak@example.cz']);
        $this->assertSame('Předseda výboru', user_who_label(one("SELECT * FROM users WHERE email = 'jana.vyborova@example.cz'"), true));
        $this->assertSame('Člen výboru · bez administrace', user_who_label(one("SELECT * FROM users WHERE email = 'tomas.dvorak@example.cz'"), true));
        $this->assertSame('Vlastník', user_who_label(one("SELECT * FROM users WHERE email = 'petr.novak@example.cz'"), true));
    }

    /** Každá kombinace uložených hodnot projde formulářem beze změny (volba odvozená, přístup předvyplněný jako dnes). */
    public function testEveryStoredCombinationSurvivesSavingUnchanged(): void
    {
        foreach (['resident', 'admin', 'kontrola'] as $role) {
            foreach (array_keys(KINDS) as $kind) {
                foreach (array_keys(POSITIONS) as $position) {
                    foreach ([true, false] as $hasUnits) {
                        $u = ['role' => $role, 'kind' => $kind, 'position' => $position];
                        $who = user_who($u, $hasUnits);
                        $this->assertArrayHasKey($who, WHO);
                        $this->assertContains($position, WHO_POSITIONS[$who], "funkce $position patří k volbě $who");
                        $out = user_who_fields($who, $role, $position, $u);
                        $this->assertSame($u, $out, json_encode([$u, $hasUnits]));
                        // Bez JavaScriptu přijde i funkce, která k volbě nepatří: zůstane uložená.
                        $this->assertSame($u, user_who_fields($who, $role, 'nesmysl', $u));
                    }
                }
            }
        }
    }

    public function testNewUserDerivesRoleKindAndPosition(): void
    {
        $this->assertSame(['role' => 'resident', 'kind' => 'owner', 'position' => ''], user_who_fields('owner', '', ''));
        $this->assertSame(['role' => 'resident', 'kind' => 'tenant', 'position' => ''], user_who_fields('tenant', '', ''));
        $this->assertSame(['role' => 'admin', 'kind' => 'owner', 'position' => 'clen_vyboru'], user_who_fields('board', '', ''));
        $this->assertSame(['role' => 'admin', 'kind' => 'owner', 'position' => 'mistopredseda'], user_who_fields('board', '', 'mistopredseda'));
        $this->assertSame(['role' => 'admin', 'kind' => 'owner', 'position' => 'predseda'], user_who_fields('chair', '', 'clen_kk'), 'cizí funkce se ignoruje');
        $this->assertSame(['role' => 'kontrola', 'kind' => 'owner', 'position' => 'clen_kk'], user_who_fields('kk', '', ''));
        $this->assertSame(['role' => 'admin', 'kind' => 'owner', 'position' => ''], user_who_fields('admin', 'resident', ''), 'správce webu bez bytu spravuje web vždy');
        $this->assertSame(['role' => 'resident', 'kind' => 'owner', 'position' => 'clen_vyboru'], user_who_fields('board', 'resident', ''), 'člen výboru bez správy webu');
        $this->assertSame('owner', user_who_fields('neznamo', '', '')['kind']);
        $this->assertSame('resident', user_who_fields('neznamo', 'superadmin', '')['role'], 'neplatná volba = vlastník bez administrace');
    }

    public function testChangingWhoOfExistingUserNeverRaisesAccessByItself(): void
    {
        $owner = ['role' => 'resident', 'kind' => 'owner', 'position' => ''];
        // Stávající účet má přístup předvyplněný (resident) – změna na člena výboru přidá funkci, ne správu webu.
        $this->assertSame(['role' => 'resident', 'kind' => 'owner', 'position' => 'clen_vyboru'], user_who_fields('board', 'resident', '', $owner));
        $this->assertSame(['role' => 'resident', 'kind' => 'owner', 'position' => 'predseda_kk'], user_who_fields('kk', 'resident', 'predseda_kk', $owner));
        $tenantMember = ['role' => 'resident', 'kind' => 'tenant', 'position' => 'clen_vyboru'];
        $this->assertSame('tenant', user_who_fields('chair', 'resident', '', $tenantMember)['kind'], 'vztah k domu se u výboru nemění');
        // Výčet všech vstupů: admin vznikne jen volbou Správce webu, výslovným přístupem, nebo u nového účtu ve výboru.
        foreach (array_keys(WHO) as $who) {
            foreach (['', 'resident', 'kontrola', 'admin', 'x'] as $access) {
                foreach (['', 'predseda', 'spravce_domu'] as $pos) {
                    foreach ([[], $owner] as $current) {
                        $role = user_who_fields($who, $access, $pos, $current)['role'];
                        if ($role === 'admin') {
                            $this->assertTrue($who === 'admin' || $access === 'admin' || ($access === '' || $access === 'x') && in_array($who, ['board', 'chair'], true), "$who/$access");
                        }
                    }
                }
            }
        }
    }

    /** Účet s rolí správce webu vzniká a mění se jen na vyjmenovaných místech; jinde se zakládá výhradně obyvatel. */
    public function testNoOtherPathGrantsAdmin(): void
    {
        // Místa, kde role nemusí být „resident“, a proč (soubor => počet výskytů).
        $allowed = [
            'app/lib.php' => 1,               // user_create_new: role z formuláře Nový uživatel (require_admin) nebo 'resident' z jednotky
            'app/routes_admin.php' => 1,      // formulář Upravit uživatele (require_admin)
            'app/platform_console.php' => 2,  // konzole provozovatele: první správce domu, výbor z rejstříku
            'app/partner_lib.php' => 4,       // pracovníci správcovské firmy ve spravovaném domě, ukázkový dům partnera
            'app/partner_portal.php' => 1,    // partner zakládá dům se správcem
            'app/platform_site.php' => 1,     // zakladatel nového webu (registrace domu) je jeho první správce
            'app/ext/dopisweb_lib.php' => 1,  // web založený z dopisu: jeho první správce (jen kód z dopisu, dům ještě nemá web)
            'app/ext/oborweb_lib.php' => 1,   // jen vypíná účet odebraného člena (role je v podmínce)
            'app/ext/routes_oborweb.php' => 2,   // web spolku: správce dá nebo odebere správu členovi (require_admin)
            'app/ext/priprava_lib.php' => 1,  // příprava webu provozovatelem: předseda jako správce
            'app/routes_public.php' => 1,     // instalace: první správce webu
        ];
        $found = [];
        $root = (string) realpath(self::ROOT);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            $rel = substr($f->getPathname(), strlen($root) + 1);
            $src = (string) file_get_contents($f->getPathname());
            preg_match_all('/INSERT INTO users\s*\(([^)]*)\)\s*VALUES\s*\(([^)]*)\)/i', $src, $ins, PREG_SET_ORDER);
            foreach ($ins as [, $cols, $vals]) {
                $cols = array_map('trim', explode(',', $cols));
                $vals = array_map('trim', str_getcsv($vals, ',', "'", '\\'));
                $at = array_search('role', $cols, true);
                if ($at === false) {
                    continue;   // bez sloupce role = výchozí 'resident'
                }
                if (!preg_match("/^'?resident'?$/", (string) ($vals[$at] ?? ''))) {
                    $found[$rel] = ($found[$rel] ?? 0) + 1;
                }
            }
            $found[$rel] = ($found[$rel] ?? 0) + preg_match_all('/UPDATE users SET[^;\'"]*\brole\s*=/i', $src);
            if (($found[$rel] ?? 0) === 0) {
                unset($found[$rel]);
            }
        }
        ksort($found);
        ksort($allowed);
        $this->assertSame($allowed, $found, 'nové místo, které zakládá nebo mění správce webu, musí mít důvod a kontrolu oprávnění');

        // Kdo volá user_create_new: formulář uživatele a vlastník z jednotky (vždy obyvatel).
        $routes = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        $lib = (string) file_get_contents(self::ROOT . '/app/lib.php');
        $this->assertSame(1, substr_count($routes, 'user_create_new('));
        $this->assertStringContainsString("user_create_new([\$name, \$email, 'resident', '', 1, 'owner', 1, ''])", $lib);
        $this->assertSame(2, substr_count($lib, 'user_create_new('), 'definice a vlastník z jednotky');
        // Formuláře uživatele a jednotky smí odeslat jen správce webu (kontrolní komise má administraci jen pro čtení).
        foreach (['$userForm = function (int $id = 0) {' . "\n" . '    $me = require_admin();', '$unitForm = function (int $id = 0) {' . "\n" . '    require_admin();'] as $guard) {
            $this->assertStringContainsString($guard, $routes);
        }
        $this->assertStringContainsString("if (\$u['role'] === 'kontrola') {\n        http_response_code(403);", $lib, 'kontrolní komise nic neuloží');
    }

    public function testUnitOwnerInviteCreatesResidentOwnerAndInvites(): void
    {
        $this->loginAs('admin');
        $unit = (int) val('SELECT id FROM units ORDER BY id DESC LIMIT 1');
        $email = 'novy.vlastnik@kdo.example.cz';
        $this->cleanup[] = $email;
        $this->assertSame('E-mail vlastníka nemá správný tvar.', unit_owner_invite_error('Nový', 'bez-zavinace'));
        $this->assertSame('Vyplňte jméno vlastníka – web mu s ním založí účet.', unit_owner_invite_error('', $email));
        $this->assertNull(unit_owner_invite_error('Nový Vlastník', ''), 'bez e-mailu se nic nezakládá');
        $this->assertNull(unit_owner_invite_error('Nový Vlastník', $email));
        $before = count($this->mails());
        [$id, $how] = unit_owner_invite($unit, 'Nový Vlastník', $email);
        $u = one('SELECT * FROM users WHERE id = ?', [$id]);
        $this->assertSame(['resident', 'owner', '', NO_PASSWORD], [$u['role'], $u['kind'], $u['position'], $u['password_hash']]);
        $this->assertContains($unit, user_unit_ids($id));
        $this->assertSame('invite', $how);
        $this->assertGreaterThan($before, count($this->mails()), 'pozvánka odešla');
        // Druhé zadání stejného e-mailu účet jen přiřadí; e-mail nájemníka se odmítne.
        $this->assertNull(unit_owner_invite_error('', $email), 'existující vlastník – jméno není potřeba');
        [$id2, $how2] = unit_owner_invite($unit, '', $email);
        $this->assertSame([$id, 'existing'], [$id2, $how2]);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]));
        $tenant = (string) val("SELECT email FROM users WHERE kind = 'tenant' LIMIT 1");
        $this->assertStringContainsString('nájemník', (string) unit_owner_invite_error('X', $tenant));
    }

    public function testUserFormShowsOneChoice(): void
    {
        $this->loginAs('admin');
        $render = function (array $u, array $unitIds, string $access): string {
            $title = 'x';
            $errors = [];
            $units = all_units();
            $who = user_who($u, (bool) $unitIds);
            ob_start();
            require self::ROOT . '/app/views/admin/user_form.php';
            return (string) ob_get_clean();
        };
        $dvorak = one("SELECT * FROM users WHERE email = 'tomas.dvorak@example.cz'");
        $html = $render($dvorak, user_unit_ids((int) $dvorak['id']), (string) $dvorak['role']);
        $this->assertStringContainsString('<legend>Kdo to je</legend>', $html);
        $this->assertMatchesRegularExpression('~name="who" value="board" checked~', $html);
        $this->assertStringNotContainsString('name="role"', $html, 'role, vztah a funkce už nejsou samostatná pole');
        $this->assertStringNotContainsString('name="kind"', $html);
        $this->assertMatchesRegularExpression('~<option value="resident" selected>~', $html, 'přístup předvyplněný jako dnes');
        $this->assertStringNotContainsString('Podle volby Kdo to je', $html, 'u stávajícího účtu přístup podle volby není');
        $this->assertMatchesRegularExpression('~name="owns" value="1" data-owns checked~', $html, 'člen výboru s bytem');
        $this->assertMatchesRegularExpression('~<details class="form-more" open>~', $html, 'přístup jiný než výchozí – Další možnosti rozbalené');
        $new = ['id' => 0, 'name' => '', 'email' => '', 'role' => 'resident', 'kind' => 'owner', 'email_notify' => 1, 'phone' => '', 'active' => 1, 'position' => ''];
        $html = $render($new, [], '');
        $this->assertMatchesRegularExpression('~name="who" value="owner" checked~', $html);
        $this->assertStringContainsString('<option value="" selected>Podle volby Kdo to je</option>', $html);
        $this->assertMatchesRegularExpression('~<details class="form-more">~', $html);
        foreach (array_keys(WHO) as $k) {
            $this->assertStringContainsString('name="who" value="' . $k . '"', $html);
        }
    }
}
