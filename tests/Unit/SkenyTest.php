<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Hledání v naskenovaných dokumentech: text čte prohlížeč výboru (app/ext/skeny_lib.php, assets/skeny.js). */
final class SkenyTest extends TestCase
{
    /** @var int[] */
    private array $ids = [];

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            q('DELETE FROM documents WHERE id = ?', [$id]);
            q('DELETE FROM doc_scans WHERE document_id = ?', [$id]);
            q('DELETE FROM docai_results WHERE document_id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function doc(string $ext, ?string $content = ''): array
    {
        scan_ready();
        aidoc_ready();
        $file = bin2hex(random_bytes(16)) . '.' . $ext;
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size, content) VALUES ('Sken','technicke','residents',?,?,1,?)", [$file, 'sken.' . $ext, $content]);
        $this->ids[] = $id = (int) db()->lastInsertId();
        return [$id, $file];
    }

    private function queued(int $id): bool
    {
        return in_array($id, array_column(scan_queue($id), 'id'), true);
    }

    public function testQueueHoldsOnlyScansWithoutText(): void
    {
        [$scan] = $this->doc('pdf');
        [$photo] = $this->doc('jpg');
        [$text] = $this->doc('pdf', 'Stanovy společenství vlastníků, úplné znění.');
        [$word] = $this->doc('docx');
        $this->assertTrue($this->queued($scan));
        $this->assertTrue($this->queued($photo));
        $this->assertFalse($this->queued($text), 'PDF s textem prohlížeč nečte');
        $this->assertFalse($this->queued($word), 'Word není sken');
    }

    public function testSavedTextIsSearchableAndReadOnce(): void
    {
        [$id, $file] = $this->doc('pdf');
        aidoc_store(['id' => $id, 'filename' => $file], 'notext', []);
        $n = scan_save($id, $file, "SMLOUVA O ÚKLIDU\r\n\r\n\r\n\r\nVýpovědní lhůta   činí tři měsíce.\x07");
        $this->assertGreaterThan(30, $n);
        $this->assertSame("SMLOUVA O ÚKLIDU\n\nVýpovědní lhůta činí tři měsíce.", val('SELECT content FROM documents WHERE id = ?', [$id]));
        $this->assertFalse($this->queued($id));
        $this->assertFalse(one('SELECT 1 FROM docai_results WHERE document_id = ?', [$id]) !== null, 'AI dokument znovu nabídne ke čtení');
        $this->assertNull(scan_save($id, $file, 'Podvržený text, který nikdo nečetl.'), 'přečtený text nejde přepsat');
    }

    public function testRejectsOtherFileAndTextDocuments(): void
    {
        [$id, $file] = $this->doc('pdf');
        $this->assertNull(scan_save($id, str_repeat('a', 32) . '.pdf', 'Text jiné verze dokumentu.'), 'mezitím nahraná nová verze');
        [$text, $textFile] = $this->doc('pdf', 'Stanovy společenství vlastníků, úplné znění.');
        $this->assertNull(scan_save($text, $textFile, 'Přepsané stanovy společenství.'));
        $this->assertSame('', val('SELECT content FROM documents WHERE id = ?', [$id]));
    }

    public function testPhotoWithoutTextIsNotReadAgainButNewVersionIs(): void
    {
        [$id, $file] = $this->doc('jpg');
        $this->assertSame(0, scan_save($id, $file, "| ~ l1\n. ii"), 'pár náhodných znaků není text');
        $this->assertFalse($this->queued($id));
        q('UPDATE documents SET filename = ? WHERE id = ?', [bin2hex(random_bytes(16)) . '.jpg', $id]);
        $this->assertTrue($this->queued($id), 'nový soubor se přečte znovu');
    }

    public function testReindexKeepsTextFromScans(): void
    {
        [$id, $file] = $this->doc('pdf');
        scan_save($id, $file, 'Výpovědní lhůta činí tři měsíce od doručení výpovědi.');
        $old = setting('pdf_text_v');
        q('DELETE FROM settings WHERE `key` = ?', ['pdf_text_v']);
        setting('__reset');
        search_index_pending(0);
        $this->assertStringContainsString('Výpovědní lhůta', (string) val('SELECT content FROM documents WHERE id = ?', [$id]));
        $this->assertNotSame('', setting('pdf_text_v'), $old);
    }

    public function testOnlyBoardReadsAndNothingLeavesTheHouse(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("if (!is_admin())", (string) file_get_contents($root . '/app/ext/routes_skeny.php'));
        $js = (string) file_get_contents($root . '/assets/skeny.js');
        $this->assertDoesNotMatchRegularExpression('~https?://~', $js, 'žádná cizí adresa');
        foreach (['workerPath', 'corePath', 'langPath', 'workerBlobURL: false', 'isEvalSupported: false'] as $x) {
            $this->assertStringContainsString($x, $js, 'bez ' . $x . ' by si knihovna sahala na cizí server nebo použila eval');
        }
        foreach (['tesseract.js', 'tesseract-worker.js', 'tesseract-core.js', 'ces.traineddata.gz', 'pdfjs.js', 'pdfjs-worker.js', 'LICENSE.txt'] as $f) {
            $this->assertFileExists($root . '/assets/vendor/cteni-skenu/' . $f);
        }
        $this->assertStringNotContainsString('unsafe-eval', (string) file_get_contents($root . '/index.php'), 'WebAssembly jen na stránkách, kde se skeny čtou');
    }

    public function testFinishedFeatureIsNoLongerPlanned(): void
    {
        $this->assertArrayNotHasKey('ocr', PLANNED_FEATURES);
        $this->assertArrayNotHasKey('ocr', PLANNED_DETAILS);
        $this->assertArrayNotHasKey('ocr', operator_todo());
        $this->assertStringContainsString("'/pripravujeme/ocr'", (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_site.php'));
    }
}
