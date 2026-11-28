<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Verze dokumentů (app/ext/docver_lib.php): nová verze nahradí aktuální soubor, předchozí zůstane v historii
 * (datum, kdo, poznámka), hledání vidí jen aktuální verzi, historie zabírá místo v úložišti, obyvatelé ji vidí jen
 * se svolením správce.
 */
final class DocVersionsTest extends TestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    private array $docs = [];

    protected function tearDown(): void
    {
        foreach ($this->docs as $id) {
            delete_document($id);
        }
        parent::tearDown();
    }

    private function doc(string $orig, string $vis = 'residents'): int
    {
        $up = store_file_data($orig, self::PDF . str_repeat('%', 2000));
        $this->assertIsArray($up);
        q('INSERT INTO documents (title, category, visibility, doc_date, filename, original_name, size) VALUES (?,?,?,?,?,?,?)',
            ['Domovní řád', 'stanovy', $vis, '2026-01-10', $up[0], $up[1], $up[2]]);
        return $this->docs[] = (int) db()->lastInsertId();
    }

    public function testNewVersionReplacesCurrentAndKeepsHistory(): void
    {
        $admin = $this->loginAs('admin');
        $id = $this->doc('rad-kvetakov.pdf');
        $old = one('SELECT * FROM documents WHERE id = ?', [$id]);
        q('UPDATE documents SET content = ? WHERE id = ?', ['starý text', $id]);

        $new = store_file_data('rad-pampeliska.pdf', self::PDF);
        docver_add($id, $new, 'Doplněn článek 5');

        $cur = one('SELECT * FROM documents WHERE id = ?', [$id]);
        $this->assertSame($new[0], $cur['filename']);
        $this->assertSame('rad-pampeliska.pdf', $cur['original_name']);
        $this->assertNull($cur['content'], 'obsah nové verze se znovu přečte pro hledání');
        $info = docver_info($cur);
        $this->assertSame('Doplněn článek 5', $info['note']);
        $this->assertSame($admin['name'], $info['uploaded_by']);

        $list = docver_list($id);
        $this->assertCount(1, $list);
        $this->assertSame($old['filename'], $list[0]['filename']);
        $this->assertSame('rad-kvetakov.pdf', $list[0]['original_name']);
        $this->assertFileExists(UPLOAD_DIR . '/' . $old['filename'], 'předchozí soubor zůstává');

        // Třetí verze: v historii jsou dvě, nejnovější první, s poznámkou té verze, kterou nahradila.
        docver_add($id, store_file_data('rad-tulipan.pdf', self::PDF), 'Oprava překlepu');
        $list = docver_list($id);
        $this->assertCount(2, $list);
        $this->assertSame('rad-pampeliska.pdf', $list[0]['original_name']);
        $this->assertSame('Doplněn článek 5', $list[0]['note']);
        $this->assertSame(2, docver_counts()[$id]);
    }

    public function testSearchSeesOnlyCurrentVersion(): void
    {
        $this->loginAs('admin');
        $id = $this->doc('rad-kvetakov.pdf');
        $this->assertNotEmpty(site_search('kvetakov'));
        docver_add($id, store_file_data('rad-pampeliska.pdf', self::PDF));
        $this->assertSame([], site_search('kvetakov'), 'starší verze se nehledá');
        $this->assertNotEmpty(site_search('pampeliska'));
    }

    public function testHistoryCountsTowardStorage(): void
    {
        $this->loginAs('admin');
        $id = $this->doc('velky.pdf');
        $before = plan_storage_mb();
        docver_add($id, store_file_data('velky2.pdf', self::PDF . str_repeat('%', 300000)));
        $this->assertGreaterThan($before + 0.25, plan_storage_mb(), 'nová verze i historie zabírají místo');
        $v = docver_list($id)[0];
        $this->assertTrue(docver_delete($id, (int) $v['id']));
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $v['filename']);
        $this->assertSame([], docver_list($id));
        $this->assertFalse(docver_delete($id, (int) $v['id']));
    }

    public function testDeleteDocumentRemovesAllVersions(): void
    {
        $this->loginAs('admin');
        $id = $this->doc('a.pdf');
        $old = (string) val('SELECT filename FROM documents WHERE id = ?', [$id]);
        docver_add($id, store_file_data('b.pdf', self::PDF));
        delete_document($id);
        $this->docs = [];
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $old);
        $this->assertSame([], docver_list($id));
        $this->assertNull(one('SELECT * FROM doc_version_info WHERE document_id = ?', [$id]));
    }

    public function testResidentsSeeHistoryOnlyWhenAllowed(): void
    {
        $this->loginAs('admin');
        $id = $this->doc('a.pdf');
        docver_add($id, store_file_data('b.pdf', self::PDF));
        $doc = one('SELECT * FROM documents WHERE id = ?', [$id]);
        $this->assertTrue(docver_can_see($doc), 'správce vidí historii vždy');

        $this->loginAs('resident');
        $this->assertFalse(docver_can_see($doc));
        $this->assertArrayNotHasKey($id, docver_shown(true));
        docver_info_save($id, ['show_old' => 1]);
        $this->assertTrue(docver_can_see($doc));
        $this->assertArrayHasKey($id, docver_shown(true));
        $this->assertSame('b.pdf', $doc['original_name'], 'údaje o aktuální verzi se volbou nemění');

        $_SESSION = [];
        user(true);
        $this->assertFalse(docver_can_see($doc), 'nepřihlášený historii nevidí');
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $r = (string) file_get_contents($root . '/app/ext/routes_docver.php');
        $this->assertSame(3, substr_count($r, 'require_admin();'), 'všechny změny jen pro správce');
        $this->assertStringContainsString('store_upload(', $r, 'nová verze přes bezpečné ukládání');
        $p = (string) file_get_contents($root . '/app/views/ext/docver/_panel.php');
        $this->assertSame(substr_count($p, '<form'), substr_count($p, 'csrf_field()'));
        $this->assertStringContainsString('Nahrát novou verzi', $p);
        $this->assertStringContainsString('docver_add(', (string) file_get_contents($root . '/app/routes_extra.php'), 'základní dokumenty také drží historii');
    }
}
