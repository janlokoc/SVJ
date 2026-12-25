<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Bez kreditu nebo po vyčerpání limitu pro obyvatele asistent odpovídá bez AI (zdarma); výbor nastavuje měsíční limit obyvatel. */
final class AiNoCreditTest extends TestCase
{
    public function testNoAiAnswerFromSources(): void
    {
        $this->loginAs('resident');
        $src = [[1, 'Domovní řád', '/soubor/1', "Noční klid platí od 22 do 6 hodin.\nPsy venčíme mimo dům."], [2, 'Stanovy', '/soubor/2', 'Čl. 5 – Shromáždění']];
        $r = assistant_noai_answer($src);
        $this->assertTrue($r['noai']);
        $this->assertStringStartsWith('Odpovídám bez AI', $r['text']);
        $this->assertStringContainsString('Noční klid platí od 22 do 6 hodin.', $r['text']);
        $this->assertStringNotContainsString('Dobijete', $r['text'], 'obyvatel kredit nedobíjí');
        $this->assertStringContainsString('nemá kredit', $r['text'], 'obyvatel se dozví, proč AI neodpovídá');
        $this->assertStringContainsString('rozhoduje výbor', $r['text']);
        $cap = assistant_noai_answer($src, 'cap')['text'];
        $this->assertStringContainsString('vyčerpali částku', $cap, 'jiný důvod: limit obyvatel');
        $this->assertStringContainsString('prvního dne příštího měsíce', $cap);
        $this->assertStringContainsString('vyčerpal svůj limit', assistant_noai_answer($src, 'limit')['text']);
        $this->assertStringContainsString('nemá kredit', assistant_noai_answer([])['text'], 'důvod i bez nalezených podkladů');
        $this->assertSame($src, $r['sources']);
        $none = assistant_noai_answer([]);
        $this->assertStringContainsString('obraťte na výbor', $none['text']);
        $this->loginAs('admin');
        $this->assertStringContainsString('Dobijete ho v Administraci → Kredit služeb', assistant_noai_answer($src)['text'], 'správce ví, jak získat odpověď AI');
    }

    public function testResidentCap(): void
    {
        $u = $this->loginAs('resident');
        $key = 'ai_resh_' . date('Y-m');
        $orig = [setting('ai_resident_cap'), setting($key)];
        $set = function (string $k, ?string $v): void {
            q('DELETE FROM settings WHERE `key` = ?', [$k]);
            if ($v !== null) {
                q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
            }
            setting('__reset');
        };
        try {
            $set('ai_resident_cap', null);
            $set($key, null);
            $this->assertSame(AI_RESIDENT_CAP_DEFAULT, ai_resident_cap_kc());
            $this->assertFalse(ai_resident_cap_reached($u));
            $set($key, (string) (AI_RESIDENT_CAP_DEFAULT * 100));
            $this->assertTrue(ai_resident_cap_reached($u), 'limit vyčerpaný');
            $this->assertFalse(ai_resident_cap_reached(['role' => 'admin']), 'správců se netýká');
            $set('ai_resident_cap', '0');
            $set($key, null);
            $this->assertTrue(ai_resident_cap_reached($u), '0 = obyvatelé AI z kreditu nečerpají');
            $r = ai_run_resident($u, 'polish', 'text');
            $this->assertArrayHasKey('error', $r);
        } finally {
            $set('ai_resident_cap', $orig[0] !== '' ? $orig[0] : null);
            $set($key, $orig[1] !== '' ? $orig[1] : null);
        }
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $lib = (string) file_get_contents($root . '/app/assistant_lib.php');
        $this->assertStringContainsString('return assistant_noai_answer($sources, ai_quota_error() !== null ? (ai_credits_mode() ? \'credit\'', $lib);
        $this->assertStringNotContainsString("ai_available() && ai_has_budget() && feature_on('asistent')", $lib, 'asistent se bez kreditu neschová');
        $ai = (string) file_get_contents($root . '/app/ai_lib.php');
        $this->assertStringContainsString("['ai_resh_' . date('Y-m')", $ai, 'útrata obyvatel se počítá');
        $this->assertStringContainsString('name="ai_resident_cap"', (string) file_get_contents($root . '/app/views/admin/settings.php'));
    }
}
