<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Ukázkový web má data pro grafy Přehledu (seed_demo_dash): platby z banky, historie odečtů, vyřešené závady, faktury a fond oprav. */
final class DemoDashSeedTest extends TestCase
{
    private static ?PDO $pdo = null;

    public function testSeedFillsDashboardData(): void
    {
        require_once dirname(__DIR__, 2) . '/app/seed_demo.php';
        $copy = '';
        if (self::isMysql()) {
            // MySQL: databázi nejde zkopírovat jako soubor – ukázka se zkouší na novém domě založeném stejně jako testovací „dum“.
            $slug = 'dd-' . bin2hex(random_bytes(3));
            tenant_create(['slug' => $slug, 'name' => 'SVJ Ukázková 7', 'title' => 'Ukázková 7', 'unit_prefix' => '7', 'entrances' => 'A,B', 'seed' => 'demo']);
            $pdo = tenant_pdo($slug);
        } else {
            $src = glob(STORAGE_DIR . '/svj-*.sqlite')[0] ?? '';
            $this->assertFileExists($src);
            $copy = sys_get_temp_dir() . '/svj-demo-dash-' . bin2hex(random_bytes(4)) . '.sqlite';
            copy($src, $copy);
            $pdo = new PDO('sqlite:' . $copy, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        }
        $pdo->exec('DELETE FROM unit_accounts');
        foreach (['bank_tx', 'vyd_invoices', 'modf_settlements', 'rzu_calc', 'modf_repairs', 'modf_repair_funding'] as $t) {
            if ($pdo->query(self::isMysql() ? "SHOW TABLES LIKE '$t'" : "SELECT 1 FROM sqlite_master WHERE name = '$t'")->fetchColumn()) {
                $pdo->exec("DELETE FROM $t");   // kopie testovací databáze: jen data této ukázky
            }
        }
        foreach ($pdo->query('SELECT id FROM units ORDER BY id LIMIT 6')->fetchAll() as $i => $u) {
            $pdo->prepare('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?, 2000, ?, ?, ?)')->execute([$u['id'], $i === 0 ? -7000 : 0, '1' . $i, '2026-11-01']);
        }
        try {
            seed_demo_dash($pdo, '2026-11-29');
            $tx = $pdo->query("SELECT COUNT(*) FROM bank_tx WHERE source = 'demo'")->fetchColumn();
            $this->assertGreaterThan(40, (int) $tx, 'platby za leden–říjen');
            $this->assertSame('0', (string) $pdo->query("SELECT COUNT(*) FROM bank_tx WHERE tx_date >= '2026-11-01'")->fetchColumn(), 'běžný měsíc bez plateb (nedoplatky zůstanou)');
            $this->assertSame('0', (string) $pdo->query("SELECT COUNT(*) FROM bank_tx b JOIN unit_accounts a ON a.unit_id = b.unit_id WHERE a.balance < -5000 AND b.tx_date >= '2026-09-01'")->fetchColumn(), 'dlužník poslední dva měsíce neplatil');
            $this->assertGreaterThanOrEqual(13, (int) $pdo->query("SELECT COUNT(DISTINCT substr(read_date, 1, 7)) FROM readings")->fetchColumn());
            $this->assertGreaterThan(10, (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'done'")->fetchColumn());
            $this->assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM vyd_invoices WHERE status = 'unpaid' AND due_on < '2026-11-29'")->fetchColumn(), 'jedna po splatnosti');
            $this->assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM vyd_invoices WHERE approval = 'pending'")->fetchColumn());
            $this->assertSame('1840000', $pdo->query("SELECT value FROM settings WHERE `key` = 'modf_fund_balance'")->fetchColumn());
            $this->assertSame(5, (int) $pdo->query("SELECT COUNT(*) FROM modf_repairs WHERE status = 'planned'")->fetchColumn());
            $this->assertSame('nzu', $pdo->query('SELECT kind FROM modf_repair_funding')->fetchColumn(), 'ukázka financování z NZÚ');
            $s = $pdo->query('SELECT s.period_from, s.period_to, s.published_at, r.data FROM modf_settlements s JOIN rzu_calc r ON r.settlement_id = s.id')->fetch();
            $this->assertSame(['2025-10-01', '2026-09-30', ''], [$s['period_from'], $s['period_to'], $s['published_at']], 'rozpracované vyúčtování, lhůta 4 měsíců ještě běží');
            $res = rzu_compute(json_decode($s['data'], true), array_column($pdo->query('SELECT * FROM units')->fetchAll(), null, 'id'));
            $this->assertSame([], $res['errors'], 'ukázka výpočtu je úplná');
            // Nové části ukázky musí mít data hned po založení: ukázka je jen pro čtení, návštěvník si je sám nepřidá.
            $this->assertSame(5, (int) $pdo->query("SELECT COUNT(*) FROM pap_docs WHERE state = 'navrh'")->fetchColumn(), 'papíry domu k potvrzení');
            $this->assertSame(3, (int) $pdo->query('SELECT COUNT(*) FROM hlp_docs')->fetchColumn(), 'doklady hlídače přeplatků');
            $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM upo_msgs')->fetchColumn(), 'úřední pošta');
        } finally {
            self::$pdo = $pdo;   // spojení zůstává otevřené: jeho číslo objektu by dostalo další a *_ready() by v něm nezaložily tabulky
            if ($copy !== '') {
                @unlink($copy);
            }
        }
        $this->assertGreaterThanOrEqual(15, DEMO_CONTENT_VERSION, 'ukázka se po nasazení založí znovu');
    }
}
