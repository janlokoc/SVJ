<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dokument, u kterého analýza skončila chybou, se automaticky nezkouší znovu (neplýtvá limitem); useknutá odpověď AI se částečně zachrání. */
final class AidocErrorsTest extends TestCase
{
    public function testErrorNotPendingAndListed(): void
    {
        aidoc_ready();
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size) VALUES ('Příručka', 'technicke', 'residents', 'e1.pdf', 'e1.pdf', 1)");
        $id = (int) db()->lastInsertId();
        $before = aidoc_pending_count();
        aidoc_store(one('SELECT * FROM documents WHERE id = ?', [$id]), 'error', [], 'Odpověď služby AI se nepodařilo přečíst.');
        $this->assertSame($before - 1, aidoc_pending_count(), 'chybný dokument už není mezi nezpracovanými');
        $this->assertContains($id, array_map('intval', array_column(aidoc_error_rows(), 'id')));
        q('DELETE FROM documents WHERE id = ?', [$id]);
        q('DELETE FROM docai_results WHERE document_id = ?', [$id]);
    }

    public function testTruncatedJsonSalvaged(): void
    {
        $r = aif_json('{"title": "Zasklení lodžií – příručka", "category": "technicke", "summary": "Uživatelská příru');
        $this->assertSame(['title' => 'Zasklení lodžií – příručka', 'category' => 'technicke', 'partial' => true], $r);
        $this->assertNull(aif_json('bez JSON'));
    }
}
