<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úkoly provozovatele přes MCP konzole: přidat, upravit, seřadit a potvrdit bez nasazení (app/ext/zarizeni_lib.php). */
final class OperatorTodoMcpTest extends TestCase
{
    protected function tearDown(): void
    {
        pq('DELETE FROM operator_todos');
        pq("DELETE FROM platform_settings WHERE key IN ('todo_next', 'todo_done_novy-ukol', 'todo_parked_novy-ukol', 'todo_done_hosting-provozovatel', 'todo_parked_hosting-provozovatel')");
        pset('__reset');
        parent::tearDown();
    }

    private const NEW = ['key' => 'novy-ukol', 'title' => 'Nový <b>úkol</b>', 'why' => 'Proto.', 'steps' => ['První krok.', 'Druhý krok.']];

    public function testAddConfirmAndDelete(): void
    {
        $this->assertSame('', operator_todo_save(self::NEW));
        $t = operator_todo()['novy-ukol'];
        $this->assertTrue($t['own'] && $t['manual']);
        $this->assertFalse($t['ready'] || $t['parked'] || $t['next'] || $t['priority']);
        $this->assertSame(['zdarma', '', ''], [$t['cost'], $t['config'], $t['callback']]);
        $this->assertSame('', operator_todo_set('novy-ukol', 'parked'));
        $this->assertTrue(operator_todo()['novy-ukol']['parked']);
        $this->assertSame('', operator_todo_set('novy-ukol', 'done'));
        $this->assertTrue(operator_todo()['novy-ukol']['ready']);
        $this->assertSame('', operator_todo_set('novy-ukol', 'open'));
        $this->assertFalse(operator_todo()['novy-ukol']['ready'] || operator_todo()['novy-ukol']['parked']);
        $items = operator_todo();
        $showDone = $showParked = false;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/zarizeni/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Nový &lt;b&gt;úkol', $html);
        $this->assertStringContainsString('přidala AI', $html);
        $this->assertStringContainsString('/zarizeni/vratit/novy-ukol', $html);
        operator_todo_set('novy-ukol', 'done');
        $this->assertSame('', operator_todo_revert('novy-ukol'));
        $this->assertArrayNotHasKey('novy-ukol', operator_todo());
        $this->assertSame('', pset('todo_done_novy-ukol'), 'znovu založený úkol nesmí být hned splněný');
    }

    public function testEditCodeTaskAndRevert(): void
    {
        $old = operator_todo()['hosting-provozovatel'];
        $this->assertSame('', operator_todo_save(['key' => 'hosting-provozovatel', 'steps' => ['Jen převést doménu.']]));
        $t = operator_todo()['hosting-provozovatel'];
        $this->assertSame([$old['title'], ['Jen převést doménu.'], false], [$t['title'], $t['steps'], $t['own']]);
        $this->assertTrue($t['next'], 'zařazení zůstalo');
        $this->assertSame('', operator_todo_revert('hosting-provozovatel'));
        $this->assertSame($old, operator_todo()['hosting-provozovatel']);
        $this->assertNotSame('', operator_todo_revert('hosting-provozovatel'));
    }

    public function testSectionAndPosition(): void
    {
        $this->assertSame('', operator_todo_save(self::NEW + ['section' => 'next', 'position' => 1]));
        $this->assertSame(['novy-ukol', ...OPERATOR_TODO_NEXT], operator_todo_next());
        $this->assertSame('novy-ukol', array_key_first(array_filter(operator_todo(), fn($t) => !$t['priority'])));
        $this->assertSame('', operator_todo_save(['key' => 'hosting-provozovatel', 'section' => 'later']));
        $this->assertFalse(operator_todo()['hosting-provozovatel']['next']);
        $this->assertSame('', operator_todo_saved()['hosting-provozovatel']['title'], 'jen zařazení: text dál bere z kódu');
        $urgent = operator_todo_urgent();
        $this->assertSame('', operator_todo_save(['key' => 'novy-ukol', 'section' => 'urgent']));
        $this->assertSame($urgent + 1, operator_todo_urgent());
        $this->assertStringContainsString('novy-ukol [open, urgent] Nový', operator_todo_text());
        $this->assertStringContainsString("1. První krok.\n2. Druhý krok.", operator_todo_text('novy-ukol'));
        $this->assertSame('', operator_todo_text('neni'));
    }

    /** Neplatný vstup nic neuloží; co se vkládá na server, přes MCP podstrčit nejde. */
    public function testInvalidInputIsRefused(): void
    {
        foreach ([['key' => 'Špatný klíč'] + self::NEW, ['key' => 'novy-ukol'], ['title' => ''] + self::NEW, ['title' => str_repeat('x', 121)] + self::NEW, ['title' => ['x']] + self::NEW,
            ['steps' => []] + self::NEW, ['steps' => 'text'] + self::NEW, ['steps' => [['x']]] + self::NEW, ['section' => 'jinam'] + self::NEW, ['position' => 1] + self::NEW] as $a) {
            $this->assertNotSame('', operator_todo_save($a), (string) json_encode($a));
        }
        $this->assertSame([], operator_todo_saved());
        $config = operator_todo()['katastr-api']['config'];
        $this->assertSame('', operator_todo_save(['key' => 'katastr-api', 'title' => 'Katastr', 'config' => 'zlo', 'callback' => '/zlo']));
        $t = operator_todo()['katastr-api'];
        $this->assertSame([$config, ''], [$t['config'], $t['callback']]);
        $this->assertNotSame('', operator_todo_set('katastr-api', 'done'), 'splnění pozná web sám');
        $this->assertNotSame('', operator_todo_set('neni', 'done'));
        $this->assertNotSame('', operator_todo_set('hosting-provozovatel', 'jinak'));
    }

    public function testToolsAreOffered(): void
    {
        $mcp = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_mcp.php');
        foreach (['list_todos', 'save_todo', 'set_todo_status'] as $tool) {
            $this->assertStringContainsString("'name' => '$tool'", $mcp);
            $this->assertStringContainsString("case '$tool':", $mcp);
        }
    }
}
