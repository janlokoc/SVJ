<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * AI pomocník u volných textových polí výboru (app/views/admin/_ai.php): pasport domu, schůze výboru, žádosti obyvatel,
 * opravy a úkoly. Bez sítě – stránky se jen vykreslují, model se nevolá.
 */
final class AiTextovaPoleTest extends TestCase
{
    /** Pohled => [cíl pomocníka, nabízené úkoly]. */
    private const VIEWS = [
        'ext/revkatalog/pasport.php' => ["'textarea[name=\"p[' . \$k . ']\"]'", "['polish', 'shorten']"],
        'ext/vybor/detail.php' => ["'textarea[name=notes]'", "['polish', 'shorten']"],
        'ext/zadosti/admin_show.php' => ["'textarea[name=note]'", "['polish']"],
        'ext/opravy/form.php' => ["'textarea[name=description]'", "['polish', 'shorten']"],
        'ext/ukoly/detail.php' => ["'textarea[name=note]'", "['polish', 'shorten']"],
    ];

    /** Samostatný proces: klíč v config.php (AI zapnutá), nic se nevolá. Musí běžet před prvním ai_*(). */
    private static function aiOn(): void
    {
        ini_set('error_log', ROOT_STORAGE . '/php-error.log');
        file_put_contents(ROOT_STORAGE . '/config.php', "<?php\nreturn ['platform' => ['domain' => 'test.invalid'], 'ai' => ['api_key' => 'sk-ant-test-pole']];\n");
    }

    private function pasport(): string
    {
        $this->loginAs('admin');
        $values = ['poznamka' => 'Uzávěr vody je ve sklepě vlevo.'];
        $progress = [1, 10];
        $units = 12;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/revkatalog/pasport.php';
        return (string) ob_get_clean();
    }

    /** Detail existujícího úkolu – stránka má vlastní proměnnou $task, kterou pomocník nesmí přepsat. */
    private function ukol(bool $ro = false): string
    {
        $id = task_save(['title' => 'TEST Úkol s popisem', 'note' => 'Objednat revizi.', 'due_date' => '', 'source' => '', 'assignee_id' => 0, 'remind_days' => 3, 'done' => 0]);
        $task = task_get($id);
        $errors = $links = $from = $files = [];
        $people = task_people();
        $items = task_items($id);
        $notes = task_notes($id);
        $next = null;
        try {
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/ukoly/detail.php';
            return (string) ob_get_clean();
        } finally {
            task_delete($id);
        }
    }

    public function testEveryViewIncludesTheHelper(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views/';
        foreach (self::VIEWS as $view => [$target, $tasks]) {
            $src = (string) file_get_contents($root . $view);
            $this->assertSame(1, substr_count($src, "require __DIR__ . '/../../admin/_ai.php'"), $view);
            $this->assertStringContainsString('$aiTarget = ' . $target . ';', $src, $view);
            $this->assertStringContainsString('$aiTasks = ' . $tasks . ';', $src, $view);
            // Proměnné pomocníka nesmí zůstat z jiného místa stránky (kontext, další pole, cíl výstupu).
            $this->assertStringContainsString("\$aiContext = ''; \$aiFields = []; \$aiOutput = null;", $src, $view);
            // Pole, na které pomocník míří, ve formuláři opravdu je.
            preg_match('/name=("?)([a-z]+)/', $target, $m);
            $this->assertMatchesRegularExpression('/<textarea[^\n]*? name="' . preg_quote($m[2], '/') . '[\["]/', $src, $view);
        }
        foreach (['polish', 'shorten'] as $task) {
            $this->assertArrayHasKey($task, AI_TASKS);
        }
        // Pomocník se vkládá do cizích stránek: smí používat jen proměnné $ai… (stránka Úkoly má vlastní $task).
        preg_match_all('/\$([A-Za-z_]+)/', (string) file_get_contents($root . 'admin/_ai.php'), $vars);
        $this->assertSame([], array_values(array_filter(array_unique($vars[1]), fn($v) => !str_starts_with($v, 'ai'))));
        // Pole s omezenou délkou: delší výsledek se při uložení uřízne – skript na to upozorní.
        $this->assertStringContainsString('d.text.length > field.maxLength', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'));
    }

    public function testReadOnlyAndPrintAreLeftAlone(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views/';
        // Kontrolní komise má úkol i schůzi jen pro čtení – pomocník se jí nenabízí.
        $this->assertStringContainsString("<?php if (!\$ro): \$aiTarget = 'textarea[name=note]';", (string) file_get_contents($root . 'ext/ukoly/detail.php'));
        $vybor = (string) file_get_contents($root . 'ext/vybor/detail.php');
        $this->assertGreaterThan(strpos($vybor, '<?php if ($ro): ?><div class="prose">'), strpos($vybor, '_ai.php'));
        $this->assertLessThan(strpos($vybor, 'id="zverejneni"'), strpos($vybor, '_ai.php'));
        // Pasport se tiskne; pomocník do tisku nepatří.
        $this->assertMatchesRegularExpression('/<div class="no-print">\s*<\?php \$aiTarget/', (string) file_get_contents($root . 'ext/revkatalog/pasport.php'));
        // Šablony automatických e-mailů mají proměnné ve složených závorkách – tam se pomocník záměrně nenabízí.
        $this->assertStringNotContainsString('_ai.php', (string) file_get_contents($root . 'ext/komunikace/text_edit.php'));
        // Žádost obyvatele (osobní údaje) se do kontextu neposílá.
        $this->assertStringNotContainsString('$aiContext = $', (string) file_get_contents($root . 'ext/zadosti/admin_show.php'));
    }

    public function testNothingIsOfferedWithoutAi(): void
    {
        $this->assertFalse(ai_available(), 'v testech není klíč – AI je vypnutá');
        $html = $this->pasport();
        $this->assertStringContainsString('name="p[poznamka]"', $html);
        $this->assertStringContainsString('Uzávěr vody je ve sklepě vlevo.', $html);
        $this->assertStringContainsString('Uložit pasport', $html);
        $this->assertStringNotContainsString('ai-box', $html);
        $this->assertStringNotContainsString('AI pomocník', $html);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHelperIsOfferedWithCredit(): void
    {
        self::aiOn();
        self::aiCreditForProcess();
        $this->assertTrue(ai_available());
        $html = $this->pasport();
        $this->assertSame(1, substr_count($html, 'class="ai-box"'), 'jen u pole s volným textem');
        $this->assertStringContainsString('data-ai-target="textarea[name=&quot;p[poznamka]&quot;]"', $html);
        $this->assertStringContainsString('data-ai-task="polish"', $html);
        $this->assertStringContainsString('data-ai-task="shorten"', $html);
        $this->assertStringContainsString('data-ai-context=""', $html);
        $this->assertStringNotContainsString('data-ai-fields', $html);
        $this->assertStringNotContainsString('data-ai-output', $html);
        $this->assertStringNotContainsString('ai-upsell', $html);
        // Bez JavaScriptu formulář funguje dál: tlačítka pomocníka ho neodesílají.
        $this->assertStringNotContainsString('<button class="btn btn-small btn-ghost" type="submit" data-ai', $html);
        $this->assertStringContainsString('<button class="btn" type="submit">Uložit pasport</button>', $html);

        // Úkol: pomocník nesmí přepsat proměnné stránky – formulář i zbytek stránky se vykreslí celý.
        $ukol = $this->ukol();
        $this->assertSame(1, substr_count($ukol, 'class="ai-box"'), 'jen u popisu úkolu');
        $this->assertStringContainsString('data-ai-target="textarea[name=note]"', $ukol);
        $this->assertStringContainsString('name="done" value="1"', $ukol);
        $this->assertStringContainsString('>Uložit</button>', $ukol);
        $this->assertStringContainsString('name="do" value="note-add"', $ukol);
        $this->assertStringContainsString('Smazat úkol', $ukol);

        // Kontrolní komise (jen pro čtení) pomocníka nevidí – požadavek na AI by jí server stejně odmítl.
        q("INSERT INTO users (name, email, role, kind, password_hash) VALUES ('Kontrolorka', ?, 'kontrola', 'owner', ?)", ['kk-' . bin2hex(random_bytes(3)) . '@example.cz', password_hash('x', PASSWORD_DEFAULT)]);
        $kk = (int) db()->lastInsertId();
        try {
            $this->loginAs('kontrola');
            $this->assertTrue(is_audit());
            $this->assertStringNotContainsString('ai-box', $this->ukol(true));
            $values = [];
            $progress = [0, 10];
            $units = 12;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/revkatalog/pasport.php';
            $this->assertStringNotContainsString('ai-box', (string) ob_get_clean());
        } finally {
            q('DELETE FROM users WHERE id = ?', [$kk]);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHouseWithoutCreditSeesPriceWithoutVat(): void
    {
        self::aiOn();
        self::aiNoCredit();
        setting('__reset');
        if (ai_has_budget()) {
            $this->markTestSkipped('edice s použitími AI v ceně');
        }
        $html = $this->pasport();
        $this->assertSame(1, substr_count($html, 'ai-upsell'));
        $this->assertStringContainsString('bez DPH', $html);
        $this->assertStringContainsString(e(ai_price_examples()), $html);
        $this->assertStringContainsString('#dobit">Dobít kredit služeb</a>', $html);
        $this->assertStringNotContainsString('data-ai-task', $html, 'bez kreditu se tlačítka nenabízejí');
        $this->assertStringContainsString('bez DPH', ai_budget_note('Text.'), 'stejně u ostatních nabídek AI');

        // Výbor AI vypnul: nenabízí se nic, ani dobití.
        q("INSERT INTO settings (`key`, value) VALUES ('ai_enabled', '0') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        $off = $this->pasport();
        $this->assertStringNotContainsString('ai-box', $off);
        $this->assertSame('', ai_budget_note('Text.'));
    }
}
