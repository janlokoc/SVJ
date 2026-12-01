<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #5: hlídání zápisu ve veřejném rejstříku z otevřených dat justice.cz (smyšlená data ve formátu dataor). */
final class RegisterWatchTest extends TestCase
{
    private function fixture(): string
    {
        $member = fn(string $kod, string $head, string $first, string $last, string $role, string $since, string $extra = '') => "<Udaj><hlavicka>$head</hlavicka><zapisDatum>$since</zapisDatum>$extra<clenstviOd>$since</clenstviOd><funkce>$role</funkce>"
            . "<udajTyp><kod>$kod</kod></udajTyp><osoba><jmeno>$first</jmeno><prijmeni>$last</prijmeni><narozDatum>1970-01-01</narozDatum></osoba><adresa><obec>Tajná</obec></adresa></Udaj>";
        $subject = fn(string $ico, string $members) => "<Subjekt><nazev>SVJ Smyšlená $ico</nazev><ico>$ico</ico><udaje>"
            . "<Udaj><udajTyp><kod>SIDLO</kod></udajTyp><adresa><obec>Brno</obec><ulice>Smyšlená</ulice><cisloPo>1</cisloPo><cisloOr>2</cisloOr><psc>60200</psc></adresa></Udaj>"
            . "<Udaj><udajTyp><kod>STATUTARNI_ORGAN</kod></udajTyp><podudaje>$members</podudaje></Udaj></udaje></Subjekt>";
        $xml = '<?xml version="1.0" encoding="UTF-8"?><xml>'
            . $subject('11111111', '')
            . $subject('2345678', $member('STATUTARNI_ORGAN_CLEN', 'Předseda výboru', 'Jana', 'Testová', 'Předseda výboru', '2024-05-01')
                . $member('STATUTARNI_ORGAN_CLEN', 'Člen výboru', 'Petr', 'Ukázkový', 'Člen výboru', '2024-05-01')
                . $member('STATUTARNI_ORGAN_CLEN', 'Člen výboru', 'Starý', 'Vymazaný', 'Člen výboru', '2010-01-01', '<vymazDatum>2020-01-01</vymazDatum>')
                . $member('KONTROLNI_KOMISE_CLEN', 'Člen komise', 'Eva', 'Kontrolní', 'Člen kontrolní komise', '2024-05-01'))
            . '</xml>';
        $f = sys_get_temp_dir() . '/or-test-' . bin2hex(random_bytes(4)) . '.xml.gz';
        file_put_contents($f, gzencode($xml));
        return $f;
    }

    public function testParseOnlyWantedSubjectsWithoutPersonalExtras(): void
    {
        $f = $this->fixture();
        $r = orw_parse($f, [orw_ico('02345678') => true]);
        unlink($f);
        $this->assertSame(['2345678'], array_map('strval', array_keys($r)));
        $s = $r['2345678'];
        $this->assertSame('Smyšlená 1/2, 60200 Brno', $s['seat']);
        $this->assertCount(3, $s['members'], 'vymazaný člen se nepočítá');
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('1970-01-01', $json, 'datum narození se neukládá');
        $this->assertStringNotContainsString('Tajná', $json, 'adresa člena se neukládá');
    }

    public function testStoreDetectsChangeAndCompare(): void
    {
        $f = $this->fixture();
        $rec = orw_parse($f, ['2345678' => true]);
        unlink($f);
        $this->assertSame(0, orw_store($rec, 'brno', '2026-12-01'));
        $this->assertSame(0, orw_store($rec, 'brno', '2026-12-08'), 'beze změny');
        $rec['2345678']['members'][0]['role'] = 'Místopředseda výboru';
        $this->assertSame(1, orw_store($rec, 'brno', '2026-12-15'));
        $row = pq("SELECT * FROM or_records WHERE ico = '2345678'")->fetch();
        $this->assertSame('2026-12-15', $row['changed_at']);

        $cmp = orw_compare($rec['2345678']['members'], [['name' => 'Ing. Jana Testova', 'position' => 'predseda'], ['name' => 'Karel Nový', 'position' => 'clen_vyboru'],
            ['name' => 'Eva Kontrolní', 'position' => 'clen_kk'], ['name' => 'Soused', 'position' => '']]);
        $this->assertSame(['Petr Ukázkový'], $cmp['vybor']['only_register']);
        $this->assertSame(['Karel Nový'], $cmp['vybor']['only_web']);
        $this->assertSame([], $cmp['kk']['only_register']);
        pq("DELETE FROM or_records WHERE ico = '2345678'");
    }

    public function testCronRotatesCourtsAndCleansUp(): void
    {
        $this->assertNotSame(orw_court_for('2026-12-01'), orw_court_for('2026-12-02'));
        $courts = array_map(fn($d) => orw_court_for(date('Y-m-d', strtotime("2026-12-01 +$d day"))), range(0, 6));
        $this->assertCount(7, array_unique($courts), 'za týden všech 7 soudů');

        $old = setting('ico');
        q("DELETE FROM settings WHERE `key` = 'ico'");
        q("INSERT INTO settings (`key`, value) VALUES ('ico', '02345678')");
        setting('__reset');
        $fixture = $this->fixture();
        $asked = [];
        $GLOBALS['ORW_HTTP'] = function (string $dataset, string $dest) use ($fixture, &$asked) {
            $asked[] = $dataset;
            if (str_ends_with($dataset, '-2027')) {
                return 'HTTP 404';
            }
            copy($fixture, $dest);
            return '';
        };
        try {
            pset_save('orw_last_run', '');
            $out = orw_cron('2027-01-02');
            $this->assertStringContainsString('nalezeno domů 1', $out);
            $this->assertSame('svj-actual-' . orw_court_for('2027-01-02') . '-2026', $asked[1], 'na začátku roku loňský soubor');
            $this->assertSame('', orw_cron('2027-01-02'), 'jednou denně');
            $this->assertSame([], glob(rtrim(ROOT_STORAGE, '/') . '/tmp/or-*'), 'dočasný soubor smazán');
            $rec = orw_record();
            $this->assertSame('SVJ Smyšlená 2345678', $rec['data']['name']);
            // E-mail správcům jen při změně zápisu, jednou.
            pq("UPDATE or_records SET changed_at = '2027-01-09' WHERE ico = '2345678'");
            $before = count($this->mails());
            orw_daily();
            orw_daily();
            $this->assertGreaterThan($before, count($this->mails()));
            $sent = count($this->mails()) - $before;
            $this->assertSame((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"), $sent);
            $render = function () use ($rec) {
                $cmp = orw_compare($rec['data']['members'], []);
                $ico = '2345678';
                ob_start();
                require dirname(__DIR__, 2) . '/app/views/ext/orwatch/page.php';
                return (string) ob_get_clean();
            };
            $html = $render();
            $this->assertStringContainsString('jen v rejstříku', $html);
            $this->assertStringContainsString('Sbírka listin', $html);
        } finally {
            unset($GLOBALS['ORW_HTTP']);
            unlink($fixture);
            pq("DELETE FROM or_records WHERE ico = '2345678'");
            q("DELETE FROM settings WHERE `key` IN ('ico', 'orw_notified')");
            q("INSERT INTO settings (`key`, value) VALUES ('ico', ?)", [$old]);
            setting('__reset');
        }
    }
}
