<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/** Pojistky útraty za AI: hlavní vypínač, měsíční strop provozovatele s upozorněním, doporučení znovu jen 2×, denní počet otázek obyvatele. */
final class AiPojistkyTest extends TestCase
{
    private array $snap = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->snap = pq("SELECT key, value FROM platform_settings WHERE key LIKE 'ai_o%' OR key = 'contact_email'")->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    protected function tearDown(): void
    {
        foreach (['ai_off', 'ai_op_cap', 'ai_op_mczk_' . date('Y-m'), 'ai_op_warn_' . date('Y-m'), 'contact_email'] as $k) {
            pq('DELETE FROM platform_settings WHERE key = ?', [$k]);
            if (isset($this->snap[$k])) {
                pset_save($k, $this->snap[$k]);
            }
        }
        pset('__reset');
        q("DELETE FROM settings WHERE `key` LIKE 'ai_ask_%' OR `key` = 'ap_brief' OR `key` = 'ai_model'");
        q("DELETE FROM maintenance WHERE title = 'Revize AI pojistky'");
        setting('__reset');
        unset($GLOBALS['DEMO'], $GLOBALS['AI_MODEL_FORCE']);
        parent::tearDown();
    }

    private static function fakeSdk(): void
    {
        ini_set('error_log', ROOT_STORAGE . '/php-error.log');
        self::writeConfig(['ai' => ['api_key' => 'sk-ant-test-123']]);
        self::aiCreditForProcess();
        spl_autoload_register(function (string $class): void {
            if ($class === 'Anthropic\\Client') {
                class_alias(PojistkyFakeClient::class, 'Anthropic\\Client');
            }
        }, true, true);
        PojistkyFakeClient::$models = [];
    }

    private static function spent(float $kc): void
    {
        pset_save('ai_op_mczk_' . date('Y-m'), (string) (int) ($kc * 1000));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMasterSwitchStopsEveryCall(): void
    {
        self::fakeSdk();
        $u = $this->loginAs('admin');
        $this->assertTrue(ai_available());
        $this->assertTrue(ai_partner_available());
        pset_save('ai_off', '1');
        $this->assertFalse(ai_available());
        $this->assertFalse(ai_partner_available());
        $this->assertStringContainsString('vypnul provozovatel', ai_off_reason());
        $this->assertArrayHasKey('error', ai_run('polish', 'text'));
        $this->assertArrayHasKey('error', ai_text_call('x', 'polish', 'text'), 'ani přímé volání');
        $this->assertArrayHasKey('error', ai_call('x', [['role' => 'user', 'content' => 'a']], 100));
        $this->assertArrayHasKey('error', assistant_ask('Kdy je schůze?'));
        $this->assertStringContainsString('vypnutá', ai_run_partner(['id' => 1, 'name' => 'Firma'], 'polish', 'text')['error']);
        $this->assertSame([], PojistkyFakeClient::$models, 'AI se nezavolala');
        pset_save('ai_off', '0');
        $this->assertArrayHasKey('text', ai_run('polish', 'text'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeBriefUsesCheapModelCapAndRedoLimit(): void
    {
        self::fakeSdk();
        $this->loginAs('admin');
        pset_save('ai_op_cap', '500');
        self::spent(0);
        q("INSERT INTO settings (`key`, value) VALUES ('ai_model', 'claude-opus-5-5')");
        setting('__reset');
        q("INSERT INTO maintenance (title, contractor, interval_months, next_date) VALUES ('Revize AI pojistky', '', 12, '2026-01-10')");
        $kredit = credit_balance_h(TENANT);
        $this->assertArrayHasKey('text', ap_brief_make());
        $this->assertSame(['claude-haiku-5-5'], PojistkyFakeClient::$models, 'nejlevnější model i u domu, který si zvolil nejdražší');
        $this->assertSame('claude-opus-5-5', ai_settings()['model'], 'volba domu platí dál');
        // 1 000 000 vstupních tokenů Haiku nad hranicí délky: 2,30 Kč × 5; výstup 0.
        $this->assertEqualsWithDelta(11.5, ai_op_spent(), 0.01, 'cena podle levného modelu');
        $this->assertSame($kredit, credit_balance_h(TENANT), 'domu se nic nestrhne');
        $this->assertSame(['skip' => 'done'], ap_brief_make());
        $this->assertArrayHasKey('text', ap_brief_make(null, true));
        $this->assertSame(1, ap_brief_redo_left(ap_brief()));
        $this->assertArrayHasKey('text', ap_brief_make(null, true));
        $this->assertStringContainsString('nejvýš 2×', ap_brief_make(null, true)['error']);
        $this->assertCount(3, PojistkyFakeClient::$models);
        // Strop: ani první doporučení v měsíci, ani partner; AI z kreditu domu běží dál.
        q("DELETE FROM settings WHERE `key` = 'ap_brief'");
        setting('__reset');
        self::spent(500);
        $this->assertStringContainsString('vyčerpaná', ap_brief_make()['error']);
        $this->assertStringContainsString('vyčerpaná', ai_run_partner(['id' => 1, 'name' => 'Firma'], 'polish', 'text')['error']);
        $this->assertCount(3, PojistkyFakeClient::$models);
        $this->assertArrayHasKey('text', ai_run('polish', 'text'));
    }

    public function testWarnsOnceAtHalfAndAtCap(): void
    {
        pset_save('contact_email', 'provoz@example.cz');
        pset_save('ai_op_cap', '100');
        self::spent(49.9);
        ai_op_warn();
        $this->assertCount(0, $this->mails());
        self::spent(50);
        ai_op_warn();
        ai_op_warn();
        $this->assertCount(1, $this->mails());
        $this->assertStringContainsString('polovina', mb_decode_mimeheader($this->mails()[0]['subject']));
        $this->assertFalse(ai_op_blocked());
        self::spent(100);
        ai_op_warn();
        ai_op_warn();
        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('vyčerpaný', mb_decode_mimeheader($this->mails()[1]['subject']));
        $this->assertTrue(ai_op_blocked());
        $titles = fn(): string => json_encode(konzole_kokpit_items(console_overview()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('dosáhla měsíčního stropu', $titles(), 'je i na přehledu konzole');
        pset_save('ai_off', '1');
        $this->assertStringContainsString('AI je vypnutá na všech webech', $titles());
        pset_save('ai_op_cap', '180');
        ai_op_warn();
        $this->assertCount(3, $this->mails(), 'po zvýšení stropu se upozorňuje znovu');
        pset_save('ai_op_cap', '0');
        $this->assertFalse(ai_op_blocked(), '0 = bez stropu');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResidentDailyQuestions(): void
    {
        self::fakeSdk();
        PojistkyFakeClient::$in = 100;
        $u = $this->loginAs('resident');
        q('INSERT INTO settings (`key`, value) VALUES (?, ?)', ['ai_ask_' . $u['id'], date('Y-m-d') . ':' . (ASSISTANT_RESIDENT_DAILY - 1)]);
        setting('__reset');
        $this->assertArrayNotHasKey('noai', assistant_ask('Kdy se platí zálohy?'), 'poslední otázka ještě s AI');
        $r = assistant_ask('Kdy se platí zálohy?');
        $this->assertTrue($r['noai']);
        $this->assertStringContainsString('Zítra můžete pokračovat', $r['text']);
        $this->assertCount(1, PojistkyFakeClient::$models);
        q('UPDATE settings SET value = ? WHERE `key` = ?', [date('Y-m-d', strtotime('-1 day')) . ':99', 'ai_ask_' . $u['id']]);
        setting('__reset');
        $this->assertFalse(assistant_day_reached($u), 'druhý den znovu');
        $this->assertFalse(assistant_day_reached(['id' => $u['id'], 'role' => 'admin']), 'správců se netýká');
    }
}

/** Náhradní klient místo knihovny Anthropic: zapamatuje si model, nic nevolá. */
final class PojistkyFakeClient
{
    public static array $models = [];
    public static int $in = 1000000;
    public object $beta;

    public function __construct(...$args)
    {
        $this->beta = (object) ['messages' => new class {
            public function create(...$a): object
            {
                PojistkyFakeClient::$models[] = $a['model'];
                return (object) ['stopReason' => 'end_turn', 'content' => [(object) ['type' => 'text', 'text' => 'Hotovo.']],
                    'usage' => (object) ['inputTokens' => PojistkyFakeClient::$in, 'outputTokens' => 0, 'cacheCreationInputTokens' => 0, 'cacheReadInputTokens' => 0]];
            }
        }];
    }
}
