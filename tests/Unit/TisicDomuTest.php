<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Služba s 1 000 domy (zátěžový test 29. 12. 2026): seznamy konzole, otevřená spojení, soubory přihlášení a místo na hostingu. */
final class TisicDomuTest extends TestCase
{
    /** @return list<array<string, mixed>> řádky tabulky tenants (bez zápisu do databáze) */
    private function houses(int $n): array
    {
        $base = array_fill_keys(['address', 'custom_domain', 'owner_name', 'owner_email', 'note', 'trial_ends', 'paid_until', 'plan', 'delete_at', 'trial_plan', 'terms_at'], '') + ['billing' => 1, 'active' => 1, 'demo' => 0, 'partner_id' => 0];
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = ['slug' => 'd' . $i, 'name' => 'SVJ Nádražní ' . $i, 'created_at' => date('Y-m-d H:i:s', time() - $i * 60), 'owner_email' => "vybor$i@example.cz"] + $base;
        }
        return $out;
    }

    public function testListIsPagedAndSearchable(): void
    {
        $rows = $this->houses(1000);
        $rows[4] = ['paid_until' => date('Y-m-d', strtotime('+90 day')), 'plan' => 'standard'] + $rows[4];
        $rows[6] = ['active' => 0] + $rows[6];
        $l = domy_seznam($rows, []);
        $this->assertCount(DOMY_NA_STRANU, $l['rows']);
        $this->assertSame([1000, 20, 1, 1], [$l['total'], $l['pages'], $l['page'], $l['from']]);
        $this->assertSame('d1000', domy_seznam($rows, ['strana' => '999'])['rows'][49]['slug'], 'strana za koncem = poslední');
        $this->assertSame(['d5'], array_column(domy_seznam($rows, ['vyber' => 'plati'])['rows'], 'slug'));
        $this->assertSame(['d7'], array_column(domy_seznam($rows, ['vyber' => 'stoji'])['rows'], 'slug'));
        $this->assertSame(998, $l['counts']['zdarma']);
        $this->assertSame(['d321'], array_column(domy_seznam($rows, ['hledat' => '321 nadrazni'])['rows'], 'slug'), 'bez háčků a v libovolném pořadí');
        $this->assertSame(['d45'], array_column(domy_seznam($rows, ['hledat' => 'vybor45@'])['rows'], 'slug'), 'podle e-mailu kontaktu');
        $this->assertSame('d5', domy_seznam($rows, ['razeni' => 'konec'])['rows'][0]['slug']);
        $this->assertSame(1000, domy_seznam($rows, ['hledat' => ['x'], 'vyber' => 'nesmysl', 'strana' => ['1']])['total'], 'podvržené parametry');
    }

    public function testPagerKeepsSearchAndEscapes(): void
    {
        $p = stranka(range(1, 120), 2);
        $html = strankovani($p, '/', ['hledat' => 'a"><b', 'vyber' => '']);
        $this->assertStringContainsString('51–100 z 120', $html);
        $this->assertStringContainsString('hledat=a%22%3E%3Cb&amp;strana=3', $html);
        $this->assertStringNotContainsString('vyber=', $html);
        $this->assertSame('', strankovani(stranka([1], 1), '/'));
    }

    /** Dřív držel jeden požadavek otevřené databáze všech domů: od asi tisíce domů by přihlášení na webu služby spadlo. */
    public function testWalkingHousesClosesConnections(): void
    {
        $slugs = [];
        for ($i = 0; $i < TENANT_PDO_KEEP + 3; $i++) {
            tenant_create(['slug' => $slugs[] = 'zatez-' . $i . '-' . bin2hex(random_bytes(2)), 'name' => 'Zátěž ' . $i, 'title' => 'Zátěž']);
        }
        try {
            $first = \WeakReference::create(tenant_pdo($slugs[0]));
            foreach (array_slice($slugs, 1) as $s) {
                tenant_pdo($s);
            }
            $this->assertNull($first->get(), 'nejstarší spojení se zavřelo');
            $this->assertSame(tenant_pdo(end($slugs)), tenant_pdo(end($slugs)), 'poslední zůstává otevřené');
            $facts = tenant_facts($slugs);
            $this->assertCount(count($slugs), $facts);
            $this->assertFalse($facts[$slugs[0]]['launched']);
        } finally {
            foreach ($slugs as $s) {
                tenant_delete_storage($s);
                pq('DELETE FROM tenants WHERE slug = ?', [$s]);
            }
        }
        $this->assertSame(0, (int) pq("SELECT COUNT(*) FROM tenant_facts WHERE slug LIKE 'zatez-%'")->fetchColumn(), 'smazaný dům nemá souhrn');
    }

    public function testFactsAreReusedForADay(): void
    {
        tenant_facts_refresh(TENANT);
        pq('UPDATE tenant_facts SET data = ? WHERE slug = ?', [json_encode(['use' => ['jednotky' => false], 'launched' => true]), TENANT]);
        $this->assertTrue(tenant_facts([TENANT])[TENANT]['launched'], 'čerstvý souhrn se nečte znovu z databáze domu');
        pq('UPDATE tenant_facts SET at = ? WHERE slug = ?', [time() - FACTS_MAX_AGE - 5, TENANT]);
        $this->assertTrue(tenant_facts([TENANT])[TENANT]['use']['jednotky'], 'starý se obnoví');
    }

    public function testExpiredSessionFilesAreRemoved(): void
    {
        $dir = sys_get_temp_dir() . '/relace-' . bin2hex(random_bytes(4));
        mkdir($dir);
        foreach (['sess_stara' => SESSION_LIMIT + 60, 'sess_nova' => 60, 'jiny' => SESSION_LIMIT + 60] as $name => $age) {
            touch("$dir/$name", time() - $age);
        }
        $this->assertSame(1, sessions_sweep($dir));
        $this->assertSame(['jiny', 'sess_nova'], array_values(array_diff(scandir($dir), ['.', '..'])));
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
        $this->assertSame(0, sessions_sweep($dir), 'chybějící složka nevadí');
        $this->assertContains('sessions_daily', $GLOBALS['EXT_DAILY']);
    }

    public function testSpaceIsCountedByKind(): void
    {
        $base = sys_get_temp_dir() . '/misto-' . bin2hex(random_bytes(4));
        $files = ['web/index.php' => 10, 'web/vendor/a/b.php' => 20, 'web/.git/objects/aa/1' => 30, 'web/storage/tenants/dum/svj-1.sqlite' => 1000, 'web/storage/tenants/dum/uploads/a.pdf' => 3000,
            'web/storage/tenants/dum/sessions/sess_1' => 5, 'web/storage/platform-sessions/sess_2' => 5, 'web/storage/tmp/x.zip' => 7, 'web/storage/platform-1.sqlite' => 9, 'jiny/a.txt' => 40];
        foreach ($files as $f => $size) {
            @mkdir(dirname("$base/$f"), 0700, true);
            file_put_contents("$base/$f", str_repeat('x', $size));
        }
        $m = misto_measure(10, "$base/web", "$base/web/storage");
        exec('rm -rf ' . escapeshellarg($base));
        $this->assertTrue($m['complete']);
        $this->assertSame(4000, $m['kinds']['domy'][0]);
        $this->assertSame([10, 7], [$m['kinds']['prihlaseni'][0], $m['kinds']['docasne'][0]]);
        $this->assertSame([20, 30, 10], [$m['kinds']['knihovny'][0], $m['kinds']['git'][0], $m['kinds']['kod'][0]]);
        $this->assertSame([40, 1], $m['other']['jiny']);
    }

    public function testOverviewWarnsWhenSpaceRunsOut(): void
    {
        $before = pset('hosting_misto');
        try {
            misto_save(['at' => time(), 'complete' => true, 'houses' => 10, 'other' => [], 'kinds' => ['domy' => [10 * 1048576, 100], 'prihlaseni' => [0, 169900]]]);
            $s = misto_state();
            $this->assertSame([85, 0, 85], [$s['files_pct'], $s['disk_pct'], $s['pct']]);
            $this->assertSame(3000, $s['fits'], 'zbývá 30 000 souborů po 10 na dům');
            $this->assertContains('/misto', array_column(konzole_kokpit_items(console_overview()), 'href'));
            misto_save(['at' => time(), 'complete' => true, 'houses' => 10, 'other' => [], 'kinds' => ['domy' => [10 * 1048576, 100]]]);
            $this->assertNotContains('/misto', array_column(konzole_kokpit_items(console_overview()), 'href'));
        } finally {
            pset_save('hosting_misto', $before);
        }
    }

    /** Dřív platby starší než posledních 500 ze seznamu zmizely a nešly najít. */
    public function testPaymentsAreSearchedInAllPages(): void
    {
        $row = ['id' => 1, 'vs' => '', 'invoice_no' => '', 'storno_no' => '', 'tenant' => 'dum', 'tenant_name' => 'SVJ Zahradní 12', 'partner_id' => 0, 'partner_name' => null, 'amount' => 1990, 'months' => 12, 'status' => 'cancelled',
            'created_at' => '2026-01-01 10:00:00', 'claimed_at' => null, 'paid_at' => null, 'period_from' => null, 'period_to' => null, 'confirmed_by' => '', 'note' => '', 'kind' => 'service', 'item' => '', 'invoice_data' => '', 'vat_rate' => 0];
        $rows = array_map(fn($i) => ['id' => $i, 'vs' => (string) (7000000 + $i)] + $row, range(1, 700));
        $_GET = ['hledat' => '7000690'];
        try {
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/payments.php';
            $html = (string) ob_get_clean();
        } finally {
            $_GET = [];
        }
        $this->assertSame(1, substr_count($html, 'data-label="Var. symbol"'));
        $this->assertStringContainsString('<code>7000690</code>', $html);

    }
}
