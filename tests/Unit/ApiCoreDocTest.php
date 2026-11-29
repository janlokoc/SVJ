<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Převod přes API/MCP: asistent pošle druh základního dokumentu (core) a web ho zařadí do Základních dokumentů bez vlastní AI. */
final class ApiCoreDocTest extends TestCase
{
    private array $ids = [];
    private string $old = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->old = setting('core_doc_domovni-rad');
        q("DELETE FROM settings WHERE `key` = 'core_doc_domovni-rad'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            q('DELETE FROM documents WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` = 'core_doc_domovni-rad'");
        if ($this->old !== '') {
            q("INSERT INTO settings (`key`, value) VALUES ('core_doc_domovni-rad', ?)", [$this->old]);
        }
        setting('__reset');
        parent::tearDown();
    }

    private function upload(string $ext, string $core): array
    {
        $file = store_file_data('domovni-rad.pdf', "%PDF-1.4\n%%EOF\n");
        $r = api_document_save(['title' => 'Domovní řád', 'category' => 'oznameni', 'ext_id' => $ext, 'core' => $core], $file);
        $this->ids[] = $r[0];
        return $r;
    }

    public function testCoreSlotFilledOnceAndNotOverwritten(): void
    {
        [$id, , $core] = $this->upload('t-dr-1', 'domovni-rad');
        $this->assertSame('ok', $core);
        setting('__reset');
        $this->assertSame($id, (int) core_doc('domovni-rad')['id']);
        $this->assertSame('zakladni', val('SELECT category FROM documents WHERE id = ?', [$id]), 'kategorie podle základního dokumentu');
        [, , $core2] = $this->upload('t-dr-2', 'domovni-rad');
        $this->assertSame('taken', $core2, 'obsazené místo se nepřepíše');
        [, , $core3] = $this->upload('t-dr-3', 'nesmysl');
        $this->assertSame('unknown', $core3);
    }

    public function testPromptAndSchemaMentionCore(): void
    {
        $p = api_prompts()[0][2];
        $this->assertStringContainsString('domovní řád (core=domovni-rad)', $p);
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("'core' => ['type' => 'string', 'enum' => array_keys(CORE_DOCS)]", (string) file_get_contents($root . '/app/ext/api_lib.php'));
    }
}
