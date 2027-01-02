<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use ReflectionFunction;
use Tests\TestCase;

/**
 * Export dat domu (backup_data – ZIP „všechna data domu“ a záloha v administraci) obsahuje každou tabulku domu.
 * Test staticky projde všechny CREATE TABLE / aif_create() v app/ a selže, když tabulka domu není v BACKUP_TABLES,
 * v $GLOBALS['EXT_BACKUP'] ani na výslovném seznamu výjimek EXPORT_SKIP (app/extra_lib.php).
 */
final class BackupCoverageTest extends TestCase
{
    /** Tabulky databází služby (platforma, fronta e-mailů, příchozí pošta) – do exportu jednoho domu nepatří. */
    private const PLATFORM_TABLES = ['agent_releases', 'agent_runs', 'attempts', 'credit_ledger', 'credit_state', 'feature_interest', 'feature_trials', 'feature_views', 'inbound_log',
        'inbound_pending', 'integration_requests', 'kompas_accounts', 'kompas_answers', 'kompas_attempts', 'kompas_child_links', 'kompas_children', 'kompas_official', 'kompas_parent_invite_log', 'kompas_parent_invites', 'kompas_passkeys', 'kompas_remember', 'kompas_runs', 'kompas_schools', 'kompas_tests', 'law_candidates', 'law_notices', 'leads', 'mailq', 'migrations', 'or_records', 'partner_svj_invoices',
        'partner_requests', 'partner_templates', 'partner_users', 'partners', 'payments', 'platform_log', 'platform_settings', 'platform_sso', 'promoters', 'proposals',
        'referrals', 'rej_usage', 'shared_supplier_ratings', 'signups', 'ai_free', 'site_visits', 'site_visitors', 'campaign_links', 'committee_opinions', 'accountant_answers', 'lawyer_answers', 'operator_batches', 'operator_letters', 'operator_todos', 'house_visits', 'signup_stats', 'signup_feedback', 'site_preps', 'sms_ledger', 'super_admins', 'tenant_addons', 'tenant_facts', 'tenant_notices', 'tenants', 'testimonials'];

    /** Názvy všech tabulek, které kód v app/ zakládá. */
    private static function createdTables(): array
    {
        $root = dirname(__DIR__, 2) . '/app';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $names = [];
        foreach ($files as $f) {
            if (!preg_match('/\.(php|sql)$/', $f->getFilename())) {
                continue;
            }
            $src = (string) file_get_contents($f->getPathname());
            preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?!IF\s+NOT\b)[`"]?([a-z][a-z0-9_]*)/i', $src, $m1);
            preg_match_all('/aif_create\(\s*\$\w+\s*,\s*\'([a-z][a-z0-9_]*)\'/', $src, $m2);
            preg_match_all('/sso_table\([^,]+,\s*\'([a-z][a-z0-9_]*)\'/', $src, $m3);
            foreach (array_merge($m1[1], $m2[1], $m3[1]) as $t) {
                $names[strtolower($t)] = true;
            }
        }
        ksort($names);
        return array_keys($names);
    }

    private static function extTables(): array
    {
        $out = [];
        foreach ($GLOBALS['EXT_BACKUP'] ?? [] as $m) {
            foreach ($m['tables'] ?? [] as $t) {
                $out[] = $t;
            }
        }
        return $out;
    }

    public function testEveryHouseTableIsExportedOrExplicitlySkipped(): void
    {
        $tables = self::createdTables();
        $this->assertGreaterThan(100, count($tables), 'statická kontrola našla tabulky');
        $covered = array_merge(BACKUP_TABLES, self::extTables(), array_keys(EXPORT_SKIP), self::PLATFORM_TABLES);
        $missing = array_values(array_diff($tables, $covered));
        $this->assertSame([], $missing, 'Tabulky domu, které nejsou v exportu dat domu: přidejte je do $GLOBALS[\'EXT_BACKUP\'] '
            . '(nebo s důvodem do EXPORT_SKIP v app/extra_lib.php, jde-li o log, dočasná nebo tajná data).');
    }

    public function testExceptionListsAreCurrentAndDisjoint(): void
    {
        $tables = self::createdTables();
        $exported = array_merge(BACKUP_TABLES, self::extTables());
        foreach (array_merge(array_keys(EXPORT_SKIP), self::PLATFORM_TABLES) as $t) {
            $this->assertContains($t, $tables, "výjimka $t odpovídá existující tabulce");
            $this->assertNotContains($t, $exported, "$t je zároveň výjimka i v exportu");
        }
        foreach (EXPORT_SKIP as $t => $why) {
            $this->assertNotSame('', trim($why), "$t má uvedený důvod");
        }
        foreach ($exported as $t) {
            $this->assertNotContains($t, self::PLATFORM_TABLES);
        }
    }

    public function testReadyFunctionsAcceptTargetDatabase(): void
    {
        foreach ($GLOBALS['EXT_BACKUP'] as $m) {
            if (!isset($m['ready'])) {
                continue;
            }
            $this->assertTrue(function_exists($m['ready']), "{$m['ready']} existuje");
            $p = (new ReflectionFunction($m['ready']))->getParameters();
            $this->assertNotEmpty($p, "{$m['ready']} přijímá PDO");
            $this->assertSame('?PDO', (string) $p[0]->getType(), "{$m['ready']}(?PDO \$pdo = null)");
            $this->assertTrue($p[0]->isDefaultValueAvailable(), "{$m['ready']}: \$pdo má výchozí hodnotu null");
        }
    }

    public function testNewTablesAreExportedAndRestored(): void
    {
        $data = backup_data();
        foreach (['modf_settlements', 'rollam_records', 'unit_cases', 'unit_case_messages', 'listings', 'hybrid_events', 'ledger_docs', 'reading_history',
            'rej_persons', 'digest_prefs', 'spot_alerts', 'cin_alerts', 'sms_log', 'mail_log', 'bank_tx', 'unit_requests', 'user_sso', 'api_refs'] as $t) {
            $this->assertArrayHasKey($t, $data['tables'], "$t je v exportu");
        }
        foreach (array_keys(EXPORT_SKIP) as $t) {
            $this->assertArrayNotHasKey($t, $data['tables'], "$t v exportu není");
        }
        // Obnova: řádek ze zálohy se vrátí, i když mezitím zmizel (rodič i podřízená tabulka).
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        q('INSERT INTO unit_cases (unit_id, kind, subject, status, side, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [$unit, 'note', 'Záloha – test', '', 'owner', 1, '2026-12-01 10:00:00', '2026-12-01 10:00:00']);
        $case = (int) db()->lastInsertId();
        q('INSERT INTO unit_case_messages (case_id, user_id, side, body, created_at) VALUES (?,?,?,?,?)', [$case, 1, 'owner', 'Zpráva', '2026-12-01 10:00:00']);
        $data = backup_data();
        q('DELETE FROM unit_case_messages WHERE case_id = ?', [$case]);
        q('DELETE FROM unit_cases WHERE id = ?', [$case]);
        $counts = restore_data(json_decode(json_encode($data, JSON_UNESCAPED_UNICODE), true));
        $this->assertSame('Záloha – test', (string) val('SELECT subject FROM unit_cases WHERE id = ?', [$case]));
        $this->assertSame('Zpráva', (string) val('SELECT body FROM unit_case_messages WHERE case_id = ?', [$case]));
        $this->assertGreaterThanOrEqual(1, $counts['unit_cases']);
        // Starší záloha bez nových tabulek je při obnově nechá být.
        unset($data['tables']['unit_cases'], $data['tables']['unit_case_messages']);
        restore_data($data);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM unit_cases WHERE id = ?', [$case]));
        $this->assertInstanceOf(PDO::class, db());
    }
}
