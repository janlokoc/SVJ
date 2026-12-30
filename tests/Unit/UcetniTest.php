<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Účet pro účetní domu (role 'ucetni', app/ext/ucetni_lib.php): výchozí stav je zákaz, povolené je jen účetnictví. */
final class UcetniTest extends TestCase
{
    private array $ids = [];
    private static ?array $routes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $_POST = [];
        unset($GLOBALS['ACCOUNTANT_OK'], $_SESSION['acct_imp']);
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            q('DELETE FROM user_units WHERE user_id = ?', [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        unset($_SESSION['uid'], $_SESSION['pv'], $_SESSION['acct_imp'], $GLOBALS['ACCOUNTANT_OK']);
        user(true);
        parent::tearDown();
    }

    private function person(string $role = 'ucetni', bool $unit = false, string $phone = ''): array
    {
        q("INSERT INTO users (name, email, role, kind, phone, password_hash) VALUES (?, ?, ?, 'owner', ?, ?)", ['Účetní Zkušební', 'uc-' . bin2hex(random_bytes(4)) . '@example.cz', $role, $phone, password_hash('x', PASSWORD_DEFAULT)]);
        $this->ids[] = $id = (int) db()->lastInsertId();
        if ($unit) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?, ?)', [$id, (int) val('SELECT id FROM units ORDER BY id LIMIT 1')]);
        }
        return one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function login(array $u): void
    {
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    /** Všechny trasy webu domu tak, jak je zaregistruje index.php: [[metoda, vzor], …]. */
    private static function routes(): array
    {
        if (self::$routes !== null) {
            return self::$routes;
        }
        // V samostatném procesu: soubory s trasami deklarují i funkce a jiné testy si je načítají samy.
        $code = <<<'PHP'
            require 'app/lib.php';
            $METHOD = 'GET';
            $PATH = '/';
            $list = [];
            $route = function (string $method, string $pattern, callable $handler) use (&$list): void {
                $list[] = [$method, $pattern];
            };
            preg_match_all("~require __DIR__ \\. '/(app/routes_\\w+\\.php)'~", (string) file_get_contents('index.php'), $m);
            foreach ([...$m[1], ...glob('app/ext/routes_*.php')] as $file) {
                require $file;
            }
            echo json_encode($list);
            PHP;
        $json = (string) shell_exec('cd ' . escapeshellarg(dirname(__DIR__, 2)) . ' && ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code));
        $list = json_decode($json, true);
        self::assertIsArray($list, 'seznam tras: ' . mb_substr($json, 0, 300));
        return self::$routes = $list;
    }

    public function testRouteListIsComplete(): void
    {
        $this->assertGreaterThan(400, count(self::routes()));
        $known = array_column(self::routes(), 1);
        foreach ([...array_keys(ACCOUNTANT_ROUTES), ...ACCOUNTANT_ACCOUNT_ROUTES] as $pattern) {
            if (str_starts_with($pattern, '/sso/callback/')) {
                continue;   // registruje se jen na webu bez platformy (app/ext/routes_sso.php)
            }
            $this->assertContains($pattern, $known, 'povolená adresa na webu neexistuje (překlep, nebo se změnila trasa): ' . $pattern);
        }
        foreach (ACCOUNTANT_ROUTES as $pattern => [$get, $post]) {
            if ($get) {
                $this->assertContains(['GET', $pattern], self::routes(), 'GET ' . $pattern);
            }
            if ($post !== false) {
                $this->assertContains(['POST', $pattern], self::routes(), 'POST ' . $pattern);
            }
        }
    }

    /** Co účetní bez bytu otevře, je přesně vyjmenované; přibude-li trasa, je zavřená. */
    public function testEverythingElseIsDenied(): void
    {
        $u = $this->person();
        $opened = [];
        foreach (self::routes() as [$method, $pattern]) {
            if (accountant_allows($u, $method, $pattern, [])) {
                $opened[$pattern] = true;
            }
        }
        $this->assertSame([], array_values(array_diff(array_keys($opened), array_keys(ACCOUNTANT_ROUTES), ACCOUNTANT_ACCOUNT_ROUTES)));
        $sensitive = ['~^/admin/(uzivatele|zpravy|hlasovani|shromazdeni|terminy|ankety|nastaveni|zaloha|data-domu|zaznamy|api|prevod|dokumenty|aktuality|kontakty|jednotky|predplatne|kredit|partner|spravce-domu|papiry|uredni-posta|zadosti|zavady|klice|odecty|preplatky|sms|dopisy)(/|$)~',
            '~^/(zpravy|diskuze|hlasovani|ankety|shromazdeni|terminy|zadosti|zavady|byt|muj-byt|dokumenty|soubor|kontakty|odecty|hledat|asistent|inzeraty|mcp|api|oauth|\\\\?\.well-known)(/|$)~'];
        $seen = 0;
        foreach (self::routes() as [$method, $pattern]) {
            if (preg_match($sensitive[0], $pattern) || preg_match($sensitive[1], $pattern)) {
                if ($pattern === '/admin/jednotky/(\d+)/potvrzeni-dluhy') {
                    continue;
                }
                $seen++;
                $this->assertFalse(accountant_allows($u, $method, $pattern, ['action' => 'save', 'do' => 'save']), "$method $pattern musí být zavřená");
            }
        }
        $this->assertGreaterThan(150, $seen);
        $this->assertFalse(accountant_allows($u, 'GET', '/admin/uplne-nova-stranka'));
        $this->assertFalse(accountant_allows($u, 'GET', '/uplne-nova-stranka'));
    }

    public function testActionsDecidedByCommitteeAreDenied(): void
    {
        $u = $this->person();
        $post = fn(string $p, array $d = []) => accountant_allows($u, 'POST', $p, $d);
        $this->assertFalse($post('/admin/vydaje/(\d+)/schvalit'), 'faktury schvaluje výbor');
        foreach (['save', 'disconnect', 'api_connect', 'api_disconnect', '', 'cokoli'] as $a) {
            $this->assertFalse($post('/admin/banka', ['action' => $a]), 'banka: ' . $a);
        }
        foreach (['sync', 'stmt_upload', 'stmt_add', 'history', 'api_sync'] as $a) {
            $this->assertTrue($post('/admin/banka', ['action' => $a]), 'banka: ' . $a);
        }
        foreach (['publish', 'unpublish', 'approve', 'assembly', 'bank_public', 'bank_private'] as $a) {
            $this->assertFalse($post('/admin/hospodareni', ['do' => $a]), 'hospodaření: ' . $a);
        }
        $this->assertTrue($post('/admin/hospodareni', ['do' => 'close']));
        $this->assertFalse($post('/admin/vydaje/denik', ['do' => 'souhlas']), 'smlouvu za dům mění jen výbor');
        $this->assertTrue($post('/admin/vydaje/denik', ['do' => 'confirm']));
        $this->assertFalse($post('/admin/vydaje/denik', ['do' => ['confirm']]), 'pole místo textu neprojde');
        $this->assertTrue($post('/admin/vydaje/do-banky', ['do' => 'send']), 'příkaz k podpisu připraví');
        $this->assertTrue($post('/admin/ucetnictvi', ['action' => 'upload', 'target' => 'accounts']));
        $this->assertFalse($post('/admin/ucetnictvi', ['action' => 'upload', 'target' => 'units']), 'vlastníky a podíly nepřepíše');
        $this->assertFalse($post('/admin/ucetnictvi', ['action' => 'upload']), 'bez cíle je to import jednotek');
        $_SESSION['acct_imp'] = ['target' => 'units'];
        $this->assertFalse($post('/admin/ucetnictvi/import'));
        $this->assertFalse($post('/admin/smlouvy/(\d+)'));
        $this->assertFalse($post('/admin/dodavatele/(\d+)/smazat'));
    }

    /** Akce v seznamu musí existovat v obsluze trasy, jinak je seznam zastaralý. */
    public function testListedActionsExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/';
        $src = ['/admin/platby' => 'routes_more.php', '/admin/banka' => 'ext/routes_banka.php', '/admin/ucetnictvi' => 'ext/routes_ucetnictvi.php', '/admin/vydaje/denik' => 'ext/routes_denik.php', '/admin/hospodareni' => 'ext/routes_hospodareni.php'];
        foreach (ACCOUNTANT_ROUTES as $pattern => [, $post]) {
            if (is_array($post)) {
                $code = (string) file_get_contents($root . $src[$pattern]);
                foreach ($post[1] as $a) {
                    $this->assertStringContainsString("'$a'", $code, "$pattern: $a");
                }
            }
        }
    }

    public function testRequireAdminNeedsTheGate(): void
    {
        $u = $this->person();
        $this->login($u);
        $this->assertTrue(is_accountant());
        $this->assertFalse(is_admin());
        $this->assertFalse(can_view_admin(), 'přehled celé administrace nemá');
        $this->assertFalse(is_audit());
        accountant_gate('GET', '/admin/platby');
        $this->assertTrue($GLOBALS['ACCOUNTANT_OK']);
        $this->assertSame((int) $u['id'], (int) require_admin()['id']);
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/lib.php');
        $this->assertStringContainsString("return !empty(\$GLOBALS['ACCOUNTANT_OK']) ? \$u : accountant_denied();", $lib);
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertLessThan(strpos($index, '$handler(...$args)'), strpos($index, 'accountant_gate($METHOD, $pattern)'), 'kontrola běží před obsluhou');
    }

    /** Účetní, která v domě bydlí: mimo administraci jako každý obyvatel, v administraci stejně omezená. */
    public function testAccountantWithFlat(): void
    {
        $u = $this->person('ucetni', true);
        $this->assertFalse(accountant_only($u));
        $this->assertTrue(accountant_allows($u, 'GET', '/hlasovani'));
        $this->assertTrue(accountant_allows($u, 'POST', '/hlasovani/(\d+)'));
        $this->assertFalse(accountant_allows($u, 'GET', '/admin/hlasovani'));
        $this->assertFalse(accountant_allows($u, 'GET', '/admin/uzivatele'));
        $this->assertTrue(accountant_allows($u, 'GET', '/admin/vydaje'));
    }

    public function testNotAmongResidents(): void
    {
        $out = $this->person('ucetni', false, '+420601000001');
        $in = $this->person('ucetni', true, '+420601000002');
        foreach (['all', 'owners'] as $aud) {
            $ids = array_map('intval', array_column(mail_recipients($aud), 'id'));
            $this->assertNotContains((int) $out['id'], $ids, 'zprávy pro obyvatele účetní nedostává');
            $this->assertContains((int) $in['id'], $ids, 'kdo má v domě byt, ano');
        }
        $this->assertNotContains((int) $out['id'], array_map('intval', array_column(digest_recipients(), 'id')));
        [$ok] = sms_owner_recipients();
        $this->assertNotContains((int) $out['id'], array_map('intval', array_column($ok, 'id')));
        $this->assertContains((int) $in['id'], array_map('intval', array_column($ok, 'id')));
        $this->assertFalse(oauth_user_ok((int) $out['id'], 'me:read'), 'ani osobní přístup přes API');
        $this->assertFalse(oauth_user_ok((int) $in['id'], 'units:read'));
    }

    public function testUserForm(): void
    {
        $this->assertSame(['role' => 'ucetni', 'kind' => 'owner', 'position' => ''], user_who_fields('acct', '', ''));
        $this->assertSame('ucetni', user_who_fields('acct', 'admin', 'predseda')['role'], 'přístup účetní nejde rozšířit podvrženým polem');
        $this->assertSame('resident', user_who_fields('owner', 'ucetni', '')['role'], 'role vznikne jen volbou Účetní domu');
        $u = $this->person();
        $this->assertSame('acct', user_who($u, false));
        $this->assertSame('acct', user_who($u, true));
        $this->assertSame('Účetní domu', user_who_label($u, false));
        $this->assertSame('účetní domu', user_badge($u));
        $this->assertSame('owner', user_who(['role' => 'resident', 'kind' => 'owner', 'position' => ''], true));
        $this->assertSame('premium', PLAN_FEATURES['ucet-ucetni'][0]);
        $this->assertTrue(accountant_offered());
        $this->assertStringContainsString("['board', 'chair', 'kk', 'acct']", (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'));
    }

    /** Odkazy a formuláře, které by skončily odmítnutím, na stránce nejsou. */
    public function testPageOffersOnlyWhatWorks(): void
    {
        $u = $this->person();
        $GLOBALS['PATH'] = '/admin/banka';
        $in = '<p><a href="' . url('/admin/nastaveni') . '">Nastavení</a> <a class="btn" href="' . url('/admin/zpravy/nova') . '">Napsat</a> <a href="' . url('/admin/vydaje?rok=2026#x') . '">Faktury</a> <a href="https://www.fio.cz/">Fio</a> <a href="#dole">Dolů</a></p>'
            . '<form method="post" class="a"><input type="hidden" name="action" value="save"><button type="submit">Uložit token</button></form>'
            . '<form method="post" class="b"><input type="hidden" name="action" value="sync"><button type="submit">Stáhnout</button></form>'
            . '<form method="post" class="c" action="' . url('/admin/hospodareni') . '"><button name="do" value="notes">Uložit</button><button name="do" value="publish">Zveřejnit</button></form>';
        $out = accountant_clean_html($in, $u);
        $this->assertStringNotContainsString('/admin/nastaveni', $out);
        $this->assertStringContainsString('Nastavení', $out);
        $this->assertStringNotContainsString('Napsat', $out);
        $this->assertStringContainsString('>Faktury</a>', $out);
        $this->assertStringContainsString('https://www.fio.cz/', $out);
        $this->assertStringContainsString('#dole', $out);
        $this->assertStringNotContainsString('Uložit token', $out);
        $this->assertStringContainsString('Stáhnout', $out);
        $this->assertStringContainsString('value="notes"', $out);
        $this->assertStringNotContainsString('Zveřejnit', $out);
        $GLOBALS['PATH'] = '/';
    }

    public function testMenuLeadsOnlyToAllowedPages(): void
    {
        $u = $this->person();
        foreach ([...ACCOUNTANT_NAV, ...array_column(ACCOUNTANT_CREATE, 0), ...array_map(fn($t) => strtok($t[3], '?#'), accountant_todo())] as $href) {
            $this->assertTrue(accountant_path_ok($u, 'GET', $href), $href);
        }
    }

    /** Schválenou fakturu nejde přesměrovat na jiný účet bez nového schválení. */
    public function testChangedPayAccountCancelsApproval(): void
    {
        [$d, $err] = vyd_validate(['supplier_name' => 'Úklid Vzorový s.r.o.', 'number' => 'UC-1', 'issued_on' => date('Y-m-d'), 'due_on' => date('Y-m-d'), 'amount' => '1000', 'category' => 'uklid', 'pay_account' => '19-2000145399/0800', 'status' => 'unpaid']);
        $this->assertSame([], $err);
        [$id] = vyd_save($d);
        try {
            q("UPDATE vyd_invoices SET approval = 'approved', approved_name = 'Výbor' WHERE id = ?", [$id]);
            vyd_save($d, $id);
            $this->assertSame('approved', vyd_get($id)['approval'], 'beze změny schválení platí');
            vyd_save(['pay_account' => '2000145399/0800'] + $d, $id);
            $v = vyd_get($id);
            $this->assertSame(['pending', ''], [$v['approval'], $v['approved_name']]);
        } finally {
            vyd_delete($id);
        }
    }

    /** Účetní schválení výborem neobejde: ani odeslaným formulářem bez zaškrtnutí, ani přes stav zaplaceno. */
    public function testAccountantInvoiceAlwaysNeedsApproval(): void
    {
        $by = ['id' => 0, 'name' => 'Účetní Zkušební', 'role' => 'ucetni'];
        [$d] = vyd_validate(['supplier_name' => 'Zahrada Vzorová', 'number' => 'UC-2', 'issued_on' => date('Y-m-d'), 'due_on' => date('Y-m-d'), 'amount' => '500', 'category' => 'uklid', 'pay_account' => '19-2000145399/0800', 'status' => 'unpaid']);
        $other = ['pay_account' => '2000145399/0800'];
        $paid = ['status' => 'paid', 'paid_on' => date('Y-m-d')];
        $state = fn(int $id) => vyd_get($id)['approval'];
        $ids = [];
        try {
            [$ids[]] = vyd_save(['needs_approval' => 0] + $d, 0, $by);
            $this->assertSame('pending', $state($ids[0]), 'nová faktura');
            [$ids[]] = vyd_save(['needs_approval' => 0] + $d, 0);
            $this->assertSame('', $state($ids[1]), 'výbor si schvalování volí sám');
            vyd_save(['description' => 'Poznámka'] + $d, $ids[1], $by);
            $this->assertSame('', $state($ids[1]), 'změna poznámky schválení nepotřebuje');
            vyd_save($other + $d, $ids[1], $by);
            $this->assertSame('pending', $state($ids[1]), 'jiný účet pro platbu');
            q("UPDATE vyd_invoices SET approval = 'approved', approved_name = 'Výbor', status = 'paid', pay_account = ? WHERE id = ?", [$d['pay_account'], $ids[1]]);
            vyd_save($other + $paid + $d, $ids[1], $by);
            vyd_save($other + $d, $ids[1], $by);
            $v = vyd_get($ids[1]);
            $this->assertSame(['pending', ''], [$v['approval'], $v['approved_name']], 'vrácená mezi nezaplacené');
            [$ids[], $err] = vyd_save($paid + $d, 0, $by);
            $this->assertNull($err, 'dříve zaplacenou fakturu účetní zapíše');
            $this->assertSame('', $state($ids[2]));
        } finally {
            array_map('vyd_delete', $ids);
        }
    }

    /** Účet, který u zaplacené faktury zapsala účetní, se nepřevezme do další faktury téhož dodavatele, dokud ho výbor neviděl. */
    public function testAccountantCannotPlantSupplierAccount(): void
    {
        q("INSERT INTO users (name, email, password_hash, role) VALUES ('Účetní Zkušební', 'ucetni-ucet@example.cz', '!', 'ucetni')");
        $by = one("SELECT * FROM users WHERE email = 'ucetni-ucet@example.cz'");
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Výtahy Vzorové', '', '', '', '')");
        $sid = (int) val("SELECT id FROM suppliers WHERE name = 'Výtahy Vzorové'");
        $good = '19-2000145399/0800';
        [$d] = vyd_validate(['supplier_id' => $sid, 'number' => 'UC-3', 'issued_on' => date('Y-m-d'), 'due_on' => date('Y-m-d'), 'amount' => '700', 'category' => 'jine', 'status' => 'unpaid']);
        $d['supplier_id'] = $sid;
        $paid = ['status' => 'paid', 'paid_on' => date('Y-m-d')];
        $ids = [];
        try {
            [$ids[]] = vyd_save(['pay_account' => '2000145399/0800'] + $paid + $d, 0, $by);
            [$ids[]] = vyd_save(['pay_account' => ''] + $d, 0);
            $this->assertSame('', vyd_get($ids[1])['pay_account'], 'neschválený účet od účetní se nepřevezme');
            [$ids[]] = vyd_save(['pay_account' => $good] + $paid + $d, 0);
            vyd_save(['pay_account' => '2000145399/0800'] + $paid + $d, $ids[2], $by);
            [$ids[]] = vyd_save(['pay_account' => ''] + $d, 0);
            $this->assertSame($good, vyd_get($ids[3])['pay_account'], 'účet od výboru se převezme a účetní ho u zaplacené nezmění');
        } finally {
            array_map('vyd_delete', $ids);
            q('DELETE FROM suppliers WHERE id = ?', [$sid]);
            q('DELETE FROM users WHERE id = ?', [$by['id']]);
        }
    }

    /** Migrace v22: databáze bez role ucetni ji po otevření zná a data zůstanou. */
    public function testOlderDatabaseAllowsRoleAfterUpgrade(): void
    {
        if (self::isMysql()) {
            $this->markTestSkipped('Jen SQLite: MySQL schéma omezení rolí nemá.');
        }
        $dir = sys_get_temp_dir() . '/svj-uc-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        try {
            $pdo = open_database($dir, '');
            $pdo->exec("INSERT INTO users (name, email, role, password_hash) VALUES ('K', 'k@example.cz', 'kontrola', 'x')");
            $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE name = 'users'")->fetchColumn();
            $this->assertStringContainsString("'kontrola','ucetni'", $sql);
            $ver = (int) $pdo->query('PRAGMA schema_version')->fetchColumn();
            $pdo->exec('PRAGMA writable_schema = ON');
            $pdo->prepare("UPDATE sqlite_master SET sql = ? WHERE name = 'users'")->execute([str_replace("'kontrola','ucetni'", "'kontrola'", $sql)]);
            $pdo->exec('PRAGMA schema_version = ' . ($ver + 1));
            $pdo->exec('PRAGMA writable_schema = OFF');
            $pdo->exec('PRAGMA user_version = 21');
            unset($pdo);
            $pdo = open_database($dir, '');
            $this->assertSame(22, (int) $pdo->query('PRAGMA user_version')->fetchColumn());
            $pdo->exec("INSERT INTO users (name, email, role, password_hash) VALUES ('U', 'u@example.cz', 'ucetni', 'x')");
            $this->assertSame('kontrola', (string) $pdo->query("SELECT role FROM users WHERE email = 'k@example.cz'")->fetchColumn());
            $this->assertSame('ok', (string) $pdo->query('PRAGMA integrity_check')->fetchColumn());
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }
}
