<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Plakát a pozvánky (12/2026): názory a dotazy výboru, a když dům výbor na webu nemá, kontrolní komisi. */
final class PosterFeedbackTest extends TestCase
{
    public function testFeedbackGoesToBoardOrSupervisoryCommission(): void
    {
        $users = all('SELECT id, position FROM users');
        $contacts = all('SELECT * FROM contacts');
        try {
            $f = moda_feedback();
            $this->assertSame('výboru', $f['to'], 'ukázkový dům má výbor');

            q("UPDATE users SET position = '' WHERE position IN ('predseda_svj','predseda','mistopredseda','clen_vyboru')");
            q("DELETE FROM contacts WHERE grp = 'vybor'");
            q("INSERT INTO contacts (grp, name, role, phone, email, note, sort) VALUES ('vybor', 'Karel Kontrolor', 'Předseda kontrolní komise', '', 'komise@example.cz', '', 1)");
            $f = moda_feedback();
            $this->assertSame('kontrolní komisi', $f['to'], 'bez výboru kontrolní komisi');
            $this->assertSame('Kontrolní komise', $f['signed']);
            $this->assertStringContainsString('komise@example.cz', $f['contact'], 'kontakt komise z Kontaktů');

            $this->loginAs('admin');
            $p = moda_poster(false);
            $features = [];
            $trial = true;
            $qr = $p['qr']; $steps = $p['steps'];
            $feedback = $f;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/moda/_trial.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('Názory a dotazy posílejte kontrolní komisi: <strong>', $html);
            $this->assertStringContainsString('Kontrolní komise ' . e($p['title']), $html);
        } finally {
            foreach ($users as $u) {
                q('UPDATE users SET position = ? WHERE id = ?', [$u['position'], $u['id']]);
            }
            q('DELETE FROM contacts');
            foreach ($contacts as $c) {
                q('INSERT INTO contacts (' . implode(',', array_keys($c)) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($c));
            }
        }
    }
}
