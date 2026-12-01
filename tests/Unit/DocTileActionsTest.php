<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dokumenty: klik na dlaždici soubor otevře (PDF a obrázky v náhledu), šipka ho stáhne (dřív šipka i dlaždice otevíraly). */
final class DocTileActionsTest extends TestCase
{
    public function testTileOpensArrowDownloads(): void
    {
        $docs = [['id' => 7, 'title' => 'Stanovy', 'original_name' => 'stanovy.pdf', 'filename' => str_repeat('a', 32) . '.pdf', 'doc_date' => '2023-05-24', 'size' => 1000, 'unit_id' => null, 'visibility' => 'residents']];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/_doclist.php';
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('~<a class="doc" href="[^"]*/soubor/7\?nahled"~', $html);
        $this->assertMatchesRegularExpression('~<a class="doc-dl" href="[^"]*/soubor/7\?stahnout" download~', $html);
        $this->assertStringNotContainsString('doc-go', $html, 'šipka už není uvnitř odkazu na otevření');
    }
}
