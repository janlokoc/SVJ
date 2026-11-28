<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Průkaz PENB jde propojit s dokumentem, který už je v Dokumentech – bez nového nahrání; propojený dokument se nikdy nesmaže. */
final class PenbLinkTest extends TestCase
{
    private int $docId = 0;
    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $this->file, "%PDF-1.4\n%%EOF\n");
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size, doc_date) VALUES ('Průkaz energetické náročnosti', 'technicke', 'residents', ?, 'penb-2023.pdf', 15, '2023-01-10')", [$this->file]);
        $this->docId = (int) db()->lastInsertId();
        foreach (['penb_doc_id', 'penb_doc_linked', 'penb_file', 'penb_file_name'] as $k) {
            listing_setting_save($k, '');
        }
    }

    protected function tearDown(): void
    {
        q('DELETE FROM documents WHERE id = ?', [$this->docId]);
        @unlink(UPLOAD_DIR . '/' . $this->file);
        foreach (['penb_doc_id', 'penb_doc_linked', 'penb_file', 'penb_file_name'] as $k) {
            listing_setting_save($k, '');
        }
        parent::tearDown();
    }

    public function testLinkKeepsDocumentAndUnlinkLeavesIt(): void
    {
        $this->assertSame($this->docId, (int) listing_penb_candidates()[0]['id'], 'průkaz nahoře v nabídce');
        $this->assertNull(listing_penb_link($this->docId));
        $this->assertSame([(string) $this->docId, '1'], [setting('penb_doc_id'), setting('penb_doc_linked')]);
        listing_penb_file(null, false);   // uložení formuláře bez změny (odškrtnuté „nabídnout“) dokument nesmaže
        $this->assertNotNull(one('SELECT id FROM documents WHERE id = ?', [$this->docId]));
        $this->assertSame((string) $this->docId, setting('penb_doc_id'));
        listing_penb_file(null, false, true);   // zrušit propojení
        $this->assertNotNull(one('SELECT id FROM documents WHERE id = ?', [$this->docId]), 'dokument zůstal v Dokumentech');
        $this->assertFileExists(UPLOAD_DIR . '/' . $this->file);
        $this->assertSame(['', ''], [setting('penb_doc_id'), setting('penb_doc_linked')]);
    }

    public function testOnlyPdfCanBeLinked(): void
    {
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size) VALUES ('Fotka', 'ostatni', 'residents', 'x.jpg', 'x.jpg', 1)");
        $jpg = (int) db()->lastInsertId();
        $this->assertSame('Vybraný dokument není PDF.', listing_penb_link($jpg));
        q('DELETE FROM documents WHERE id = ?', [$jpg]);
    }
}
