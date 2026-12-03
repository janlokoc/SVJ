<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Jmenovka na zvonku: volba obyvatele (jméno / vlastní text / jen číslo), přednost ruční úpravy výboru, šablona „jen se souhlasem“. */
final class DoorbellConsentTest extends TestCase
{
    private function pair(): array
    {
        $r = one('SELECT uu.user_id, uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1 ORDER BY uu.unit_id LIMIT 1');
        $this->assertNotNull($r);
        return [(int) $r['user_id'], (int) $r['unit_id']];
    }
    private function label(array $t, int $unitId): array
    {
        return array_values(array_filter(stitky_labels($t), fn($l) => $l['unit_id'] === $unitId))[0];
    }

    public function testChoices(): void
    {
        [$user, $unit] = $this->pair();
        $t = STITKY_DEFAULT;
        $un = one('SELECT * FROM units WHERE id = ?', [$unit]);
        try {
            q('DELETE FROM label_prefs WHERE unit_id = ?', [$unit]);
            $auto = $this->label($t, $unit)['auto'];
            $this->assertSame($auto, $this->label($t, $unit)['text'], 'bez volby a bez „jen se souhlasem“ beze změny');
            $this->assertSame(unit_name($un), $this->label(['consent' => 1] + $t, $unit)['text'], 'šablona jen se souhlasem: bez volby jen číslo');
            $this->assertContains($unit, stitky_pref_missing([$unit]));

            $this->assertSame('', stitky_pref_save($user, $unit, 'own', '  Novákovi  '));
            $this->assertSame('Novákovi', $this->label(['consent' => 1] + $t, $unit)['text']);
            $this->assertSame([], stitky_pref_missing([$unit]));

            $this->assertSame('', stitky_pref_save($user, $unit, 'number', 'ignorováno'));
            $this->assertSame(unit_name($un), $this->label($t, $unit)['text'], 'jen číslo platí vždy');

            $this->assertSame('', stitky_pref_save($user, $unit, 'name', ''));
            $this->assertSame($auto, $this->label(['consent' => 1] + $t, $unit)['text'], 'souhlas se jménem');

            // Ruční úprava výboru má přednost.
            $ov = [$unit => ['text' => 'Výbor ručně', 'skip' => false]];
            $this->assertSame('Výbor ručně', array_values(array_filter(stitky_labels($t, $ov), fn($l) => $l['unit_id'] === $unit))[0]['text']);

            $this->assertNotSame('', stitky_pref_save($user, $unit, 'own', ''), 'vlastní text nesmí být prázdný');
            $this->assertNotSame('', stitky_pref_save($user, $unit, 'nesmysl', ''));
            $other = (int) val('SELECT id FROM units WHERE id NOT IN (SELECT unit_id FROM user_units WHERE user_id = ?) LIMIT 1', [$user]);
            $this->assertSame('K této jednotce nemáte přístup.', stitky_pref_save($user, $other, 'number', ''), 'cizí jednotku nastavit nejde');
        } finally {
            q('DELETE FROM label_prefs WHERE unit_id = ?', [$unit]);
        }
    }

    public function testTemplateOptionAndScreens(): void
    {
        $this->assertSame(1, stitky_normalize(['consent' => '1'])['consent']);
        $this->assertSame(0, stitky_normalize([])['consent']);
        [$user] = $this->pair();
        $html = stitky_pref_box(one('SELECT * FROM users WHERE id = ?', [$user]));
        $this->assertStringContainsString('id="zvonek"', $html);
        $this->assertStringContainsString('Jen číslo jednotky', $html);
        $this->assertStringContainsString("route('POST', '/muj-ucet/zvonek'", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_stitky.php'));
        $this->assertStringContainsString('name="consent"', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/stitky/admin.php'));
        $this->assertContains('label_prefs', array_merge(BACKUP_TABLES, backup_ext_tables()));
    }
}
