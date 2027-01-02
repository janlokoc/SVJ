<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Tlačítko říká, co udělá: sloveso a věc („Uložit smlouvu“), ne samotné „Uložit“ (rozhodnutí provozovatele 2. 1. 2027).
 * Kdo čte jen tlačítko, má vědět, co se stane – hlavně u mazání a rušení.
 */
final class TlacitkaTest extends TestCase
{
    private const VERBS = 'Uložit|Smazat|Odeslat|Přidat|Zapsat|Změnit|Vystavit|Sloučit|Nahrát|Odebrat|Zrušit|Potvrdit|OK';

    public function testButtonsNameTheThingTheyActOn(): void
    {
        $bare = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) as $i => $line) {
                // samotné sloveso v tlačítku, přímo nebo jako jedna z možností: <button …><?= $id ? 'Uložit' : 'Založit úkol' …
                if (preg_match('~>\s*(' . self::VERBS . ')\s*</button>~u', $line)
                    || preg_match('~<button\b[^\n]*?>\s*<\?=[^\n]*?\'(' . self::VERBS . ')\'[^\n]*?\?>\s*</button>~u', $line)) {
                    $bare[] = $file->getFilename() . ':' . ($i + 1);
                }
            }
        }
        $this->assertSame([], $bare, 'Tlačítko má říct sloveso a věc, např. „Uložit smlouvu“.');
    }

    public function testRowMenuDeleteSaysWhatItDeletes(): void
    {
        $html = row_delete('/admin/kontakty/1/smazat', 'Opravdu smazat?', 'Správa domu', 'Smazat kontakt');
        $this->assertStringContainsString('Smazat kontakt</button>', $html);
        $this->assertSame(4, (new \ReflectionFunction('row_delete'))->getNumberOfRequiredParameters(), 'popisek se musí vždy uvést');
    }

    /** Stránky pro obyvatele jsou i v dalších jazycích – delší popisek nesmí zůstat česky. */
    public function testResidentButtonsAreTranslated(): void
    {
        foreach (['Smazat příspěvek', 'Smazat odečet', 'Smazat inzerát', 'Zrušit rezervaci', 'Odeslat dotaz', 'Uložit jmenovku', 'Odebrat passkey', 'Zrušit zapnutí'] as $label) {
            foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
                $this->assertNotSame($label, t($label, $lang), $label . ' · ' . $lang);
            }
        }
    }
}
