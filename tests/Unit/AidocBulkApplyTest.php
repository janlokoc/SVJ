<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Analýza dokumentů: dávka po 10, „Použít všechny návrhy“ a žádný nicneříkající název („Nečitelný dokument“). */
final class AidocBulkApplyTest extends TestCase
{
    public function testJunkTitleDroppedAndBatchTen(): void
    {
        $this->assertSame(10, AIDOC_BATCH);
        foreach (['Nečitelný dokument', 'Neznámý dokument', 'Bez názvu'] as $t) {
            $this->assertSame('', aidoc_clean(['title' => $t])['title'], $t);
        }
        $this->assertSame('Rozvaha 2018', aidoc_clean(['title' => 'Rozvaha 2018'])['title']);
    }

    public function testApplyAll(): void
    {
        aidoc_ready();
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size) VALUES ('Sken 1', 'oznameni', 'residents', 'x1.pdf', 'x1.pdf', 1)");
        $a = (int) db()->lastInsertId();
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size) VALUES ('Výkaz 2018', 'oznameni', 'residents', 'x2.pdf', 'x2.pdf', 1)");
        $b = (int) db()->lastInsertId();
        aidoc_store(one('SELECT * FROM documents WHERE id = ?', [$a]), 'ok', ['title' => 'Účetní závěrka 2018', 'category' => 'uzaverky', 'doc_date' => '2019-03-31']);
        aidoc_store(one('SELECT * FROM documents WHERE id = ?', [$b]), 'ok', ['title' => 'Nečitelný dokument', 'category' => 'uzaverky']);
        [$n] = aidoc_apply_all();
        $this->assertGreaterThanOrEqual(2, $n);
        $this->assertSame(['Účetní závěrka 2018', 'uzaverky', '2019-03-31'], array_values(one('SELECT title, category, doc_date FROM documents WHERE id = ?', [$a])));
        $this->assertSame('Výkaz 2018', val('SELECT title FROM documents WHERE id = ?', [$b]), 'nicneříkající název se nepoužije');
        $this->assertSame('uzaverky', val('SELECT category FROM documents WHERE id = ?', [$b]));
        q('DELETE FROM documents WHERE id IN (?, ?)', [$a, $b]);
    }
}
