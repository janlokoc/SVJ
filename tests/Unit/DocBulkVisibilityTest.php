<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dokumenty: hromadná změna viditelnosti vybraných dokumentů; dokument jednotky se nemění. */
final class DocBulkVisibilityTest extends TestCase
{
    public function testWiringAndUnitDocsUntouched(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/admin/documents.php');
        $this->assertStringContainsString('id="hromadne"', $v);
        $this->assertStringContainsString('name="ids[]" value="<?= (int) $d[\'id\'] ?>" form="hromadne"', $v);
        $this->assertStringContainsString("<?php if (!\$d['unit_id']): ?><input type=\"checkbox\" name=\"ids[]\"", $v, 'dokument jednotky nejde vybrat');
        $r = (string) file_get_contents($root . '/app/routes_admin.php');
        $this->assertStringContainsString("'/admin/dokumenty/viditelnost-hromadne'", $r);
        $this->assertStringContainsString('WHERE id = ? AND unit_id IS NULL', $r);
        $this->assertStringContainsString("document.querySelectorAll('[data-bulk]')", (string) file_get_contents($root . '/assets/app.js'));
    }

    public function testUpdateSkipsUnitDocuments(): void
    {
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size) VALUES ('Test A', 'oznameni', 'residents', 'a.pdf', 'a.pdf', 1)");
        $a = (int) db()->lastInsertId();
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size, unit_id) VALUES ('Test B', 'oznameni', 'residents', 'b.pdf', 'b.pdf', 1, ?)", [$unit]);
        $b = (int) db()->lastInsertId();
        foreach ([$a, $b] as $id) {
            q('UPDATE documents SET visibility = ? WHERE id = ? AND unit_id IS NULL', ['public', $id]);
        }
        $this->assertSame('public', val('SELECT visibility FROM documents WHERE id = ?', [$a]));
        $this->assertSame('residents', val('SELECT visibility FROM documents WHERE id = ?', [$b]));
        q('DELETE FROM documents WHERE id IN (?, ?)', [$a, $b]);
    }
}
