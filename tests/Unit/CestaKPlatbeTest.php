<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Cesta nového výboru od založení webu po zaplacenou fakturu (průchod 12/2026): co ho cestou zastavilo. */
final class CestaKPlatbeTest extends TestCase
{
    /** @var array<string, ?string> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['account' => '19-2000145399/0800', 'recipient' => 'Provozovatel', 'contact_email' => 'provoz@example.cz', 'mail_from' => 'sluzba@example.cz', 'vat_payer' => '0'] as $k => $v) {
            $old = pq('SELECT value FROM platform_settings WHERE key = ?', [$k])->fetchColumn();
            $this->saved[$k] = $old === false ? null : (string) $old;
            pset_save($k, $v);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $k => $old) {
            if ($old === null) {
                pq('DELETE FROM platform_settings WHERE key = ?', [$k]);
            } else {
                pset_save($k, $old);
            }
        }
        pset('__reset');
        parent::tearDown();
    }

    private function house(array $set = []): array
    {
        $slug = 'ck-' . bin2hex(random_bytes(3));
        tenant_create(['slug' => $slug, 'name' => 'SVJ Cesta ' . $slug, 'title' => 'Test', 'billing' => 1, 'owner_email' => $slug . '@example.cz']);
        pq('UPDATE tenants SET trial_ends = ?, trial_plan = ?, paid_until = ? WHERE slug = ?', [$set['trial_ends'] ?? '', $set['trial_plan'] ?? '', $set['paid_until'] ?? '', $slug]);
        return tenant_row($slug);
    }

    private static function day(string $rel): string
    {
        return date('Y-m-d', strtotime($rel));
    }

    /** @return array<int, array{to: string, subject: string, body: string}> */
    private function decoded(): array
    {
        return array_map(fn($m) => ['to' => (string) $m['to'], 'subject' => mb_decode_mimeheader((string) $m['subject']), 'body' => str_replace("\u{a0}", ' ', quoted_printable_decode((string) $m['body']))], $this->mails());
    }

    public function testPayingDuringTrialKeepsRemainingDays(): void
    {
        $end = self::day('+40 day');
        $t = $this->house(['trial_ends' => $end, 'trial_plan' => 'standard']);
        $this->assertStringContainsString('po konci zkoušky', billing_order_confirm($t, 'standard'));
        $r = billing_confirm(billing_order($t, 'standard'), 'test');
        $this->assertSame(date('Y-m-d', strtotime($end . ' +1 day')), $r['from'], 'zaplacený rok začíná až po zkoušce');
        $this->assertSame(date('Y-m-d', strtotime($r['from'] . ' +12 month -1 day')), $r['to']);
        $this->assertSame('standard', tenant_edition(tenant_row($t['slug'])), 'edice běží bez přerušení');
        $this->assertSame('paid', billing_state(tenant_row($t['slug']))['mode']);
    }

    public function testOtherEditionOrNoTrialStartsToday(): void
    {
        $t = $this->house(['trial_ends' => self::day('+40 day'), 'trial_plan' => 'standard']);
        $this->assertSame('', billing_trial_until($t, 'premium'));
        $this->assertSame(date('Y-m-d'), billing_confirm(billing_order($t, 'premium'), 'test')['from'], 'vyšší edice než zkoušená začne hned');
        $t = $this->house();
        $this->assertStringContainsString('Edice se zapne po připsání platby', billing_order_confirm($t, 'standard'));
        $this->assertSame(date('Y-m-d'), billing_confirm(billing_order($t, 'standard'), 'test')['from']);
        $this->assertSame('', billing_trial_until($this->house(['trial_ends' => self::day('-1 day'), 'trial_plan' => 'standard']), 'standard'), 'skončená zkouška nic neposouvá');
        $this->assertSame('', billing_trial_until($this->house(['trial_ends' => self::day('+9 day'), 'trial_plan' => 'standard', 'paid_until' => self::day('+90 day')]), 'standard'), 'zaplacená edice se prodlužuje od konce období');
    }

    public function testOrderMailsHouseAndOperator(): void
    {
        $t = $this->house();
        $p = billing_order($t, 'standard');
        billing_order_mails($t, $p, 'Predseda@example.cz');
        $m = $this->decoded();
        $this->assertSame([$t['owner_email'], 'Predseda@example.cz', 'provoz@example.cz'], array_column($m, 'to'));
        foreach (['990 Kč', '19-2000145399/0800', $p['vs'], '/admin/predplatne/doklad/' . $p['id'], 'sídlo a IČO'] as $needle) {
            $this->assertStringContainsString($needle, $m[0]['body']);
        }
        $this->assertStringNotContainsString('DPH', $m[0]['body'], 'neplátce');
        $this->assertStringContainsString('Zálohová faktura č. ' . $p['vs'], $m[0]['subject']);
        $this->assertStringContainsString('/sprava/platby', $m[2]['body']);
    }

    public function testOrderMailWithoutAccountDoesNotInventOne(): void
    {
        pset_save('account', '');
        $t = $this->house();
        billing_order_mails($t, billing_order($t, 'standard'));
        $body = $this->decoded()[0]['body'];
        $this->assertStringContainsString('Číslo účtu Vám pošleme', $body);
        $this->assertStringNotContainsString('Číslo účtu:', $body);
    }

    public function testClaimTellsOperator(): void
    {
        $t = $this->house();
        $p = billing_order($t, 'standard');
        payment_claim($p, $t['name']);
        $row = pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
        $this->assertSame('claimed', $row['status']);
        $this->assertNotSame('', $row['claimed_at']);
        $m = $this->decoded();
        $this->assertCount(1, $m);
        $this->assertSame('provoz@example.cz', $m[0]['to']);
        $this->assertStringContainsString($p['vs'], $m[0]['body']);
        // Žádné hlášení platby nesmí obejít payment_claim() – provozovatel by se o něm nedozvěděl.
        $root = dirname(__DIR__, 2) . '/app';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() === 'php' && $f->getFilename() !== 'platform_lib.php') {
                $this->assertStringNotContainsString("SET status = 'claimed'", (string) file_get_contents($f->getPathname()), $f->getFilename());
            }
        }
    }

    public function testTrialReminderNamesPriceAndOrder(): void
    {
        $t = $this->house(['trial_ends' => self::day('+7 day'), 'trial_plan' => 'premium']);
        billing_renewals_run();
        $m = array_values(array_filter($this->decoded(), fn($x) => $x['to'] === $t['owner_email']));
        $this->assertCount(1, $m);
        $this->assertStringStartsWith('Zkouška edice Premium končí ', $m[0]['subject']);
        $this->assertStringContainsString(str_replace("\u{a0}", ' ', money_czk(edition_price('premium', $t))), $m[0]['body']);
        $this->assertStringContainsString('/admin/predplatne#edice', $m[0]['body']);
        $this->assertStringNotContainsString('QR kód', $m[0]['body'], 'bez objednávky žádné platební údaje nejsou');
    }

    public function testMissingInvoiceData(): void
    {
        $this->assertSame(['sídlo', 'IČO'], invoice_missing($this->house()));
    }

    public function testDocumentStepLeadsToCoreDocuments(): void
    {
        // Hromadné nahrání je pro dokumenty jednotek a stanovy odmítlo („v názvu není jednotka“).
        $this->assertSame('/admin/dokumenty/zakladni', start_steps()['dokumenty']['href']);
        if (!function_exists('onboarding_steps')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_onboarding.php';
        }
        $this->assertSame('/admin/dokumenty/zakladni', onboarding_steps()['dokumenty']['href']);
    }

    public function testChairIsOfferedOwnFlat(): void
    {
        db()->beginTransaction();
        try {
            $this->loginAs('admin');
            $id = (int) user()['id'];
            q('DELETE FROM user_units WHERE user_id = ?', [$id]);
            $s = start_steps()['mujbyt'];
            $this->assertFalse($s['done']);
            $this->assertFalse($s['required'], 'kdo v domě byt nemá, krok přeskočí');
            $this->assertSame('/admin/uzivatele/' . $id, $s['href']);
            q('INSERT INTO user_units (user_id, unit_id) SELECT ?, id FROM units ORDER BY id LIMIT 1', [$id]);
            $this->assertTrue(start_steps()['mujbyt']['done']);
        } finally {
            db()->rollBack();
            $_SESSION = [];
            user(true);
        }
    }

    public function testRepliesGoToBoardNotToService(): void
    {
        $old = [setting('mail_reply_to'), setting('webmaster_email')];
        $set = function (string $k, string $v): void {
            q('DELETE FROM settings WHERE `key` = ?', [$k]);
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
            setting('__reset');
        };
        $replyTo = function (): string {
            send_mail('soused@example.cz', 'Zkouška', 'Text');
            $all = $this->mails();
            return json_encode(end($all), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };
        try {
            $set('mail_reply_to', '');
            $set('webmaster_email', 'spravce-domu@example.cz');
            $this->assertStringContainsString('spravce-domu@example.cz', $replyTo(), 'bez nastavené adresy odpovídá soused správci webu');
            $set('mail_reply_to', 'vybor-domu@example.cz');
            $this->assertStringContainsString('vybor-domu@example.cz', $replyTo(), 'adresa od výboru má přednost');
            platform_mail('soused@example.cz', 'Služba', 'Text');
            $all = $this->mails();
            $this->assertStringNotContainsString('vybor-domu@example.cz', (string) json_encode(end($all)), 'e-mail služby se výboru nevrací');
        } finally {
            $set('mail_reply_to', $old[0]);
            $set('webmaster_email', $old[1]);
        }
    }

    public function testCreditNeverHadIsNotExhausted(): void
    {
        $has = (bool) pq('SELECT 1 FROM credit_ledger WHERE tenant = ? LIMIT 1', [TENANT])->fetchColumn();
        $this->assertSame($has ? 'který je teď vyčerpaný' : 'který zatím nemáte', ai_credit_empty_text());
        $this->assertTrue(ai_upsell_first());
        $this->assertFalse(ai_upsell_first(), 'podruhé na stránce jen krátce');
    }
}
