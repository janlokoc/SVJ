<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Web očima souseda (12/2026): místa, kde se člověk při prvním průchodu na telefonu ztratil – použitá pozvánka bez cesty dál,
 * výzva nájemníkovi k potvrzení účasti, zapomenutá druhá jednotka, Enter u zmocněnce a aktualita bez odkazu na shromáždění.
 */
final class WebOcimaSousedaTest extends TestCase
{
    private array $clean = [];

    protected function setUp(): void
    {
        parent::setUp();
        assembly_ready();
        $route = function (): void {};
        if (!function_exists('home_for_me')) {
            require_once dirname(__DIR__, 2) . '/app/routes_public.php';
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->clean) as [$sql, $args]) {
            q($sql, $args);
        }
        unset($_SESSION['uid'], $_SESSION['pv']);
        user(true);
        parent::tearDown();
    }

    private static function src(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }

    private function event(string $date): int
    {
        q("INSERT INTO events (title, event_date, event_time, place, note, rsvp, program, kind) VALUES ('Shromáždění souseda', ?, '18:00', '', '', 1, '', ?)", [$date, ASSEMBLY_KIND]);
        $id = (int) db()->lastInsertId();
        $this->clean[] = ['DELETE FROM events WHERE id = ?', [$id]];
        $this->clean[] = ['DELETE FROM event_rsvp WHERE event_id = ?', [$id]];
        return $id;
    }

    public function testPouzitaPozvankaNabidnePrihlaseniINovyOdkaz(): void
    {
        $html = render_partial_error(['title' => 'Pozvánka neplatí', 'message' => 'x', 'action' => ['/prihlaseni', 'Přihlásit se'], 'action2' => ['/zapomenute-heslo', 'Poslat nový odkaz']]);
        $this->assertStringContainsString('/prihlaseni"', $html);
        $this->assertStringContainsString('/zapomenute-heslo"', $html);
        $this->assertStringContainsString('Zpět na úvod', render_partial_error(['title' => 'a', 'message' => 'b', 'action' => ['/x', 'X']]));
        $src = self::src('app/routes_public.php');
        $this->assertMatchesRegularExpression("~'Pozvánka neplatí'.{0,400}'action' => \['/prihlaseni'.{0,80}'action2' => \['/zapomenute-heslo'~su", $src);
    }

    public function testVyzvaKUcastiAHlasovaniPlatiProKazdouJednotkuAJenProVlastnika(): void
    {
        // Dotazy z úvodu se zkouší v samostatném procesu: my_unit_ids() si jednotky pamatuje po celou dobu požadavku.
        $src = self::src('app/routes_public.php');
        $this->assertStringContainsString("if (\$units && (\$u['kind'] ?? 'owner') !== 'tenant' && (\$ev = one(", $src);
        $this->assertStringContainsString('[$ev[\'id\']]) < count($units)) {', $src);
        $this->assertStringContainsString('v.unit_id IN ($in)) < ? ORDER BY p.closes_at', $src);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testVlastnikDvouJednotekMaVyzvuDokudNeodpoviZaObe(): void
    {
        [$a, $b] = array_map('intval', array_column(all('SELECT id FROM units ORDER BY id LIMIT 2'), 'id'));
        $hash = password_hash('Soused-2027-zk', PASSWORD_DEFAULT);
        q("INSERT INTO users (name, email, role, kind, password_hash) VALUES ('Dva Byty', 'dva.byty@example.cz', 'resident', 'owner', ?)", [$hash]);
        $uid = (int) db()->lastInsertId();
        $this->clean[] = ['DELETE FROM users WHERE id = ?', [$uid]];
        $this->clean[] = ['DELETE FROM user_units WHERE user_id = ?', [$uid]];
        foreach ([$a, $b] as $id) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$uid, $id]);
        }
        $ev = $this->event(date('Y-m-d'));
        $_SESSION['uid'] = $uid;
        $_SESSION['pv'] = pw_fingerprint($hash);
        user(true);
        $asks = fn(): bool => in_array('/terminy/' . $ev, array_column(home_for_me(), 2), true);
        $this->assertTrue($asks(), 'bez odpovědi');
        q("INSERT INTO event_rsvp (event_id, unit_id, user_id, status) VALUES (?,?,?,'yes')", [$ev, $a, $uid]);
        $this->assertTrue($asks(), 'druhá jednotka zatím neodpověděla');
        q("INSERT INTO event_rsvp (event_id, unit_id, user_id, status) VALUES (?,?,?,'no')", [$ev, $b, $uid]);
        $this->assertFalse($asks(), 'odpověděly obě');
        q('DELETE FROM event_rsvp WHERE event_id = ?', [$ev]);
        q("UPDATE users SET kind = 'tenant' WHERE id = ?", [$uid]);
        user(true);
        $this->assertFalse($asks(), 'nájemník účast potvrdit nemůže, nesmí k ní být vyzván');
    }

    public function testEnterUJmenaZmocnenceNeposlePrijduOsobne(): void
    {
        $src = self::src('app/views/event.php');
        $form = substr($src, (int) strpos($src, 'class="rsvp-proxy"'));
        $form = substr($form, 0, (int) strpos($form, '</form>'));
        $this->assertStringContainsString('name="proxy_name"', $form);
        $this->assertSame(1, substr_count($form, 'type="submit"'));
        $this->assertStringContainsString('value="proxy"', $form);
        $this->assertStringNotContainsString('vzor najdete', $src, 'plnou moc vyplní web, v Dokumentech být nemusí');
        $this->assertLessThan(strpos($src, 'class="quorum'), strpos($src, 'Přijdete?'), 'nejdřív otázka, pak stav přihlášek');
    }

    public function testPozvankaVAktualitachVedeNaShromazdeni(): void
    {
        $posted = date('Y-m-d', strtotime('-3 days'));
        $ev = $this->event(date('Y-m-d'));
        $found = post_assembly(['title' => 'Pozvánka na shromáždění vlastníků', 'published_at' => $posted]);
        $this->assertNotNull($found);
        $this->assertSame(ASSEMBLY_KIND, $found['kind']);
        $this->assertSame($ev, (int) $found['id']);
        $this->assertNull(post_assembly(['title' => 'Zápis ze shromáždění', 'published_at' => $posted]), 'zápis na příští shromáždění neodkazuje');
        $this->assertNull(post_assembly(['title' => 'Pozvánka na shromáždění vlastníků', 'published_at' => '2020-01-10']), 'stará pozvánka');
        $this->assertNull(post_assembly(['title' => 'Pozvánka na shromáždění', 'published_at' => '']));
    }
}

function render_partial_error(array $vars): string
{
    extract($vars);
    ob_start();
    require dirname(__DIR__, 2) . '/app/views/error.php';
    return (string) ob_get_clean();
}
