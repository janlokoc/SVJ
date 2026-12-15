<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/** Modul G: jednorázové hlasování (objednávka, potvrzení platby, faktura, storno, limit hlasování) a edice Zdarma podle velikosti domu. */
final class ModGVoteTest extends TestCase
{
    /** @var array<string, ?string> */
    private array $saved = [];

    /** Nabídka je od 12/2026 ve výchozím stavu vypnutá (cena 0); mechanismus se testuje se zapnutou cenou. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setPset('price_vote', '500');
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $old) {
            if ($old === null) {
                pq('DELETE FROM platform_settings WHERE key = ?', [$key]);
                pset('__reset');
            } else {
                pset_save($key, $old);
            }
        }
        $this->saved = [];
        parent::tearDown();
    }

    private function setPset(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->saved)) {
            $v = pq('SELECT value FROM platform_settings WHERE key = ?', [$key])->fetchColumn();
            $this->saved[$key] = $v === false ? null : (string) $v;
        }
        pset_save($key, $value);
    }

    private function tenant(int $units = 0, array $extra = []): array
    {
        $slug = 'mv-' . bin2hex(random_bytes(3));
        tenant_create($extra + ['slug' => $slug, 'name' => 'SVJ ' . $slug, 'title' => 'Test', 'billing' => 1, 'owner_email' => $slug . '@example.cz']);
        $pdo = tenant_pdo($slug);
        $pdo->exec('DELETE FROM units');
        $st = $pdo->prepare('INSERT INTO units (entrance, number) VALUES (?, ?)');
        for ($i = 1; $i <= $units; $i++) {
            $st->execute(['A', (string) $i]);
        }
        $t = tenant_row($slug);
        tenant_unit_count($t, true);
        return $t;
    }

    private function subjects(): array
    {
        return array_map(fn($m) => mb_decode_mimeheader((string) $m['subject']), $this->mails());
    }

    // ---------- Jednorázové hlasování ----------

    public function testOfferOnlyForFreeEditionWithPrice(): void
    {
        $free = $this->tenant();
        $this->assertTrue(vote_offerable($free));
        $paid = $this->tenant(0, ['paid_until' => date('Y-m-d', strtotime('+100 day'))]);
        pq("UPDATE tenants SET plan = 'standard' WHERE slug = ?", [$paid['slug']]);
        $this->assertFalse(vote_offerable(tenant_row($paid['slug'])), 'předplatitel hlasování nepotřebuje');
        $this->assertFalse(vote_offerable($this->tenant(0, ['billing' => 0])), 'web bez placení má vše');
        $this->assertFalse(vote_offerable(null));
        $this->setPset('price_vote', '0');
        $this->assertFalse(vote_offerable($free), 'cena 0 = nenabízet');
        $this->assertSame('Jednorázové hlasování se nabízí jen webům v edici Zdarma.', vote_order($free));
    }

    public function testOrderConfirmInvoiceAndExtraPoll(): void
    {
        $t = $this->tenant();
        $p = vote_order($t);
        $this->assertIsArray($p);
        $this->assertSame('vote', $p['kind']);
        $this->assertSame(vote_price(), (int) $p['amount']);
        $this->assertSame(500, (int) $p['amount']);
        $this->assertNotSame('', $p['vs']);
        $this->assertSame($p['id'], vote_order($t)['id'], 'druhá objednávka vrátí tu otevřenou');
        $this->assertSame($p['id'], vote_payment($t)['id']);
        $this->assertSame(0, vote_extra_polls($t));

        $inv = invoice_view($p);
        $this->assertStringContainsString('Jednorázové hlasování', (string) $inv['item']);

        $r = billing_confirm($p, 'test');
        $this->assertSame(date('Y-m-d'), $r['from']);
        $this->assertSame(date('Y-m-d', strtotime('+' . (VOTE_PASS_DAYS - 1) . ' day')), $r['to']);
        $row = pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
        $this->assertSame('paid', $row['status']);
        $this->assertNotSame('', $row['invoice_no']);
        $this->assertSame(1, vote_extra_polls($t));
        $this->assertNull(vote_payment($t));
        $this->assertSame('', (string) tenant_row($t['slug'])['paid_until'], 'hlasování nemění předplatné edice');
        $this->assertContains('Jednorázové hlasování je zaplacené – ' . $t['name'], $this->subjects());
        $this->assertNull(billing_confirm($row, 'test'), 'zaplacenou platbu nejde potvrdit znovu');

        // Po 60 dnech už neplatí.
        pq('UPDATE payments SET period_to = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $p['id']]);
        $this->assertSame(0, vote_extra_polls($t));
    }

    public function testPaymentPageView(): void
    {
        $t = $this->tenant();
        $p = vote_order($t);
        $title = 'Jednorázové hlasování';
        $iban = '';
        $qr = '';
        $active = 0;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pricing/vote_payment.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString($p['vs'], $html);
        $this->assertStringContainsString('Platbu jsem odeslal(a)', $html);
        $this->assertStringContainsString('/admin/predplatne/doklad/' . $p['id'], $html);
    }

    public function testStornoEndsVotePass(): void
    {
        $t = $this->tenant();
        $p = vote_order($t);
        billing_confirm($p, 'test');
        $paid = pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
        [$no, $notes] = billing_storno($paid, 'test', 'chybná platba');
        $this->assertStringStartsWith('D', $no);
        $this->assertStringContainsString('Jednorázové hlasování už neplatí', implode(' ', $notes));
        $this->assertSame(0, vote_extra_polls($t));
        $this->assertSame('', (string) tenant_row($t['slug'])['paid_until']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPaidVoteRaisesPollLimit(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        q('DELETE FROM polls WHERE opens_at >= ?', [date('Y-01-01')]);
        $free = plan_limit_of('free', 'polls');
        while (plan_used('polls') < $free) {
            q("INSERT INTO polls (title, body, opens_at, closes_at, threshold) VALUES ('Limit', '', ?, ?, 50)", [date('Y-m-d'), date('Y-m-d', strtotime('+10 day'))]);
        }
        $this->assertSame($free, plan_limit('polls'));
        $this->assertNotNull(plan_limit_error('polls'), 'limit edice Zdarma je vyčerpaný');
        $p = vote_order(plan_tenant());
        $this->assertIsArray($p);
        billing_confirm($p, 'test');
        $this->assertSame($free + 1, plan_limit('polls'));
        $this->assertNull(plan_limit_error('polls'), 'zaplacené hlasování dovolí jedno navíc');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPollFormShowsOfferWhenLimitReached(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        while (plan_used('polls') < plan_limit_of('free', 'polls')) {
            q("INSERT INTO polls (title, body, opens_at, closes_at, threshold) VALUES ('Limit', '', ?, ?, 50)", [date('Y-m-d'), date('Y-m-d', strtotime('+10 day'))]);
        }
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pricing/vote_offer.php';
        $html = ob_get_clean();
        $this->assertStringContainsString('Kredit služeb nestačí', $html, 'bez kreditu: nabídne dobití');
        $this->assertStringContainsString('/admin/kredit#dobit', $html);
        credit_add('dum', 100000, 'fix', 'test');
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pricing/vote_offer.php';
        $html = str_replace("\u{a0}", ' ', (string) ob_get_clean());
        $this->assertStringContainsString('Koupit z kreditu služeb (500 Kč)', $html);
        $this->assertStringContainsString('value="buy"', $html);
    }

    /** Od 2027 se jednorázové hlasování platí z kreditu služeb: 500 Kč, jedno hlasování navíc na VOTE_PASS_DAYS dní. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testVoteBoughtFromCredit(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $t = tenant_row('dum');
        $this->assertStringContainsString('nestačí kredit služeb', (string) vote_buy($t, 'Jana'));
        credit_add('dum', 60000, 'fix', 'test');
        $before = vote_extra_polls($t);
        $this->assertNull(vote_buy($t, 'Jana Výborová'));
        $this->assertSame(10000, credit_balance_h('dum'), '600 − 500 Kč');
        $this->assertSame($before + 1, vote_extra_polls($t));
        $row = pq("SELECT * FROM credit_ledger WHERE tenant = 'dum' AND kind = 'vote'")->fetch();
        $this->assertSame(['Jana Výborová', 1], [$row['by_whom'], (int) $row['qty']]);
        pq("UPDATE credit_ledger SET at = ? WHERE tenant = 'dum' AND kind = 'vote'", [date('Y-m-d H:i:s', strtotime('-' . (VOTE_PASS_DAYS + 1) . ' day'))]);
        $this->assertSame($before, vote_extra_polls($t), 'po ' . VOTE_PASS_DAYS . ' dnech nevyužité hlasování propadne');
    }

    // ---------- Edice Zdarma podle velikosti ----------

    public function testFreeSizeOffByDefault(): void
    {
        $t = $this->tenant(200);
        $this->assertSame(0, free_max_units());
        $this->assertTrue(free_size_allowed($t));
        $this->assertFalse(free_size_check($t));
        $this->assertSame('', (string) tenant_row($t['slug'])['trial_ends']);
        $this->assertFalse(free_size_limited($t));
    }

    public function testBigHouseGetsStandardTrialOnce(): void
    {
        $this->setPset('free_max_units', '12');
        $small = $this->tenant(12);
        $this->assertFalse(free_size_check($small), 'do hranice včetně zůstává edice Zdarma');
        $big = $this->tenant(13);
        $this->assertFalse(free_size_allowed($big));
        $this->assertTrue(free_size_check($big));
        $row = tenant_row($big['slug']);
        $this->assertSame(date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day')), $row['trial_ends']);
        $this->assertSame('standard', tenant_edition($row));
        $this->assertFalse(free_size_check($row), 'zkouška jen jednou');
        $this->assertFalse(free_size_limited($row), 'během zkoušky není omezený');
        // Po zkoušce: omezený režim s edicí Zdarma.
        pq('UPDATE tenants SET trial_ends = ? WHERE slug = ?', [date('Y-m-d', strtotime('-1 day')), $big['slug']]);
        $row = tenant_row($big['slug']);
        $this->assertSame('free', tenant_edition($row));
        $this->assertTrue(free_size_limited($row));
        $this->assertFalse(free_size_check($row));
    }

    public function testFreeSizeSkipsPaidDemoAndUnbilled(): void
    {
        $this->setPset('free_max_units', '5');
        $this->assertFalse(free_size_check($this->tenant(30, ['paid_until' => date('Y-m-d', strtotime('+10 day'))])));
        $this->assertFalse(free_size_check($this->tenant(30, ['billing' => 0])));
        $this->assertFalse(free_size_check($this->tenant(30, ['demo' => 2])));
        $this->assertFalse(free_size_check(null));
    }
}
