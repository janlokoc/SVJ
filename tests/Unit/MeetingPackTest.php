<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Podklady k tisku na shromáždění: výběr částí, návrhy (z prezence nebo z programu) a obsah dokumentu. */
final class MeetingPackTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!function_exists('presence')) {
            $route = function (): void {};   // soubor tras se jen načte kvůli funkcím prezence
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
    }

    private function render(array $ev, array $parts, int $copies = 2): string
    {
        $p = \presence((int) $ev['id']);
        $motions = meeting_pack_motions($ev);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/podklady/pack.php';
        return (string) ob_get_clean();
    }

    public function testPartsSelection(): void
    {
        $this->assertSame(['listina', 'karty', 'archy', 'archy-skupiny', 'plne-moci', 'program'], meeting_pack_parts([]));
        $this->assertSame(['karty', 'listky'], meeting_pack_parts(['cast' => ['listky', 'karty', 'nesmysl']]));
        $this->assertSame([], meeting_pack_parts(['cast' => []]));
    }

    public function testMotionsFromProgramThenFromPresence(): void
    {
        $ev = ['id' => 999999, 'program' => "1. Zahájení\n2. Schválení účetní závěrky\n3. Volba výboru\n4. Diskuze"];
        $this->assertSame([['Schválení účetní závěrky', ''], ['Volba výboru', '']], meeting_pack_motions($ev));
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (999999, 'Výměna oken', 'two_thirds', 1, 'open', '')");
        try {
            $this->assertSame([['Výměna oken', MAJORITY['two_thirds'][0]]], meeting_pack_motions($ev));
        } finally {
            q('DELETE FROM meeting_motions WHERE event_id = 999999');
        }
    }

    public function testDocumentContainsEveryUnitOnCardsSheetsAndBallots(): void
    {
        $ev = one('SELECT * FROM events ORDER BY id LIMIT 1');
        $units = all_units();
        $html = $this->render($ev, ['program', 'listina', 'karty', 'archy', 'listky', 'plne-moci'], 2);
        $this->assertSame(count($units), substr_count($html, 'class="vote-card"'), 'karta pro každou jednotku');
        $this->assertSame(count($units), substr_count($html, '<div class="ballot">'), 'lístek pro každou jednotku');
        $this->assertStringContainsString('pack-ballots is-half', $html, 'lístky po dvou na A4');
        $this->assertSame(2, substr_count($html, '<h1>Plná moc</h1>'));
        $this->assertStringContainsString('<h1>Prezenční listina</h1>', $html);
        $this->assertStringContainsString('Sčítací arch – návrh 1', $html);
        $this->assertStringContainsString(e(unit_name($units[0])), $html);
        $this->assertStringContainsString('hlasů', $html, 'váha hlasu na kartě');
        // Každá část kromě první začíná na nové stránce.
        $this->assertSame(substr_count($html, 'class="pack-part') - 1, substr_count($html, 'pack-part page-break'));

        $only = $this->render($ev, ['karty'], 0);
        $this->assertStringNotContainsString('<h1>Prezenční listina</h1>', $only);
        $this->assertStringNotContainsString('<h1>Plná moc</h1>', $only);
        $this->assertStringNotContainsString('page-break', $only, 'jediná část bez zalomení navíc');
    }

    public function testPrintedTablesHaveNoToolsAndChromeIsHidden(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("table.closest('[data-no-tools], .print-doc')", $js, 'tiskové tabulky bez hledání a stránkování');
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.admin-tabs, .page-help, .site-footer', $css, 'záložky a nápověda se netisknou');
        // Běžný tisk má okraje (tiskárna k okraji papíru netiskne); nulové okraje smí mít jen pojmenovaná stránka (leták).
        $this->assertStringContainsString('@page { size: A4; margin: 14mm 12mm; }', $css);
        $this->assertDoesNotMatchRegularExpression('/@page\s*\{[^}]*margin:\s*0\s*;/', $css, 'žádné globální nulové okraje');
    }

    public function testManyMotionsBallotFullPage(): void
    {
        $ev = one('SELECT * FROM events ORDER BY id LIMIT 1');
        $ev['program'] = implode("\n", array_map(fn($i) => $i . '. Schválení bodu číslo ' . $i, range(1, MEETING_PACK_HALF_MAX + 1)));
        $ev['id'] = 999998;
        $html = $this->render($ev, ['listky']);
        $this->assertStringNotContainsString('is-half', $html, 's mnoha návrhy celý list na lístek');
    }

    public function testRouteIsAdminOnlyAndLinked(): void
    {
        $this->assertStringContainsString('require_admin();', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_podklady.php'));
        foreach (['attendance.php', 'presence.php'] as $v) {
            $this->assertStringContainsString("/podklady'", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/' . $v));
        }
    }
}
