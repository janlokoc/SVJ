<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Oprava 12/2026: zápis ze shromáždění se zmínkou „viz stanovy“ web navrhl jako „Stanovy společenství“ (Základní dokument
 * se poznával podle slova kdekoli na začátku textu). Teď jen podle názvu, souboru a nadpisu; už přejmenované dokumenty se
 * jednou vrátí k analýze a výbor dostane upozornění.
 */
final class AidocCoreGuessTest extends TestCase
{
    private const ZAPIS = "ZÁPIS\nZE SHROMÁŽDĚNÍ ČLENŮ SVJ Zahradní 12, které se konalo ve společenské místnosti, dne 5. března 2024 v 18 hodin.\n\n"
        . "Přítomni: členové SVJ dle prezenční listiny\nBody schůze:\n1. Zahájení schůze / odsouhlasení bodů schůze\n"
        . "2. Zvolení zapisovatele průběhu jednání shromáždění členů SVJ /za správnost zápisu zodpovídá předsedající, viz stanovy/\n3. Informace o dění v SVJ";

    public function testMentionInTextIsNotCoreDocument(): void
    {
        $this->assertSame('', aidoc_core_guess('Scan', 'scan001.pdf', self::ZAPIS), 'zmínka „viz stanovy“ v textu');
        $this->assertSame('', aidoc_core_guess('Stanovy společenství', 'ZÁPIS_shromáždění_členů_SVJ_5._3._2024.pdf', self::ZAPIS), 'soubor zápisu s chybným názvem');
        $this->assertSame('stanovy', aidoc_core_guess('Scan', 'scan002.pdf', "STANOVY\nspolečenství vlastníků jednotek Zahradní 12\nČást první"), 'nadpis dokumentu');
        $this->assertSame('stanovy', aidoc_core_guess('Stanovy SVJ 2024', 'stanovy.pdf'));
        $this->assertSame('', aidoc_core_guess('Pozvánka', 'pozvanka.pdf', "POZVÁNKA na shromáždění – změna stanov\nProgram: 1. Schválení změny stanov"));
    }

    public function testAlreadyRenamedDocumentsAreRepairedOnce(): void
    {
        aidoc_ready();
        $orig = setting('core_doc_stanovy');
        $file = bin2hex(random_bytes(16)) . '.txt';
        q('INSERT INTO documents (title, category, visibility, filename, original_name, size, content) VALUES (?,?,?,?,?,?,?)',
            ['Stanovy společenství', 'zakladni', 'residents', $file, 'ZÁPIS_shromáždění_členů_SVJ_5._3._2024.pdf', 100, self::ZAPIS]);
        $id = (int) db()->lastInsertId();
        q('INSERT INTO documents (title, category, visibility, filename, original_name, size, content) VALUES (?,?,?,?,?,?,?)',
            ['Stanovy společenství', 'zakladni', 'residents', $file . 'x', 'stanovy-2016.pdf', 100, "STANOVY\nspolečenství"]);
        $real = (int) db()->lastInsertId();
        try {
            foreach ([[$id, $file], [$real, $file . 'x']] as [$d, $f]) {
                q('INSERT INTO docai_results (document_id, file_key, status, data, error, decision, analyzed_at) VALUES (?,?,?,?,?,?,?)', [$d, $f, 'ok', '{"core":"stanovy","title":"Stanovy společenství"}', '', 'applied', '2026-11-30 10:00:00']);
            }
            q("DELETE FROM settings WHERE `key` IN ('aidoc_core_fix', 'core_doc_stanovy')");
            q("INSERT INTO settings (`key`, value) VALUES ('core_doc_stanovy', ?)", [(string) $id]);
            setting('__reset');
            $this->assertSame([$id], aidoc_core_fix());
            $this->assertSame(0, (int) val('SELECT COUNT(*) FROM docai_results WHERE document_id = ?', [$id]), 'zápis se znovu nabídne k analýze');
            $this->assertSame(1, (int) val('SELECT COUNT(*) FROM docai_results WHERE document_id = ?', [$real]), 'skutečné stanovy zůstanou');
            $this->assertSame('', setting('core_doc_stanovy'), 'místo Základního dokumentu je volné');
            $this->assertSame([$id], array_map(fn($d) => (int) $d['id'], aidoc_core_fix_open()));
            $this->assertSame([$id], aidoc_core_fix(), 'oprava proběhne jen jednou');
            q("UPDATE documents SET title = 'Zápis ze shromáždění 5. 3. 2024' WHERE id = ?", [$id]);
            $this->assertSame([], aidoc_core_fix_open(), 'po přejmenování upozornění zmizí');
        } finally {
            q('DELETE FROM docai_results WHERE document_id IN (?, ?)', [$id, $real]);
            q('DELETE FROM documents WHERE id IN (?, ?)', [$id, $real]);
            q("DELETE FROM settings WHERE `key` IN ('aidoc_core_fix', 'core_doc_stanovy')");
            if ($orig !== '') {
                q("INSERT INTO settings (`key`, value) VALUES ('core_doc_stanovy', ?)", [$orig]);
            }
            setting('__reset');
        }
    }
}
