<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #49: SVJ zastupuje vlastníky jednotek ve stavebním řízení (zákon č. 283/2021 Sb., § 183) – evidence
 * vyrozumění o zahájení řízení a hlídání lhůty pro námitky (§ 188 odst. 1: 10 dnů od doručení výzvy; § 190).
 */
final class StavebniRizeniTest extends TestCase
{
    protected function tearDown(): void
    {
        stav_ready();
        q('DELETE FROM stav_rizeni');
        parent::tearDown();
    }

    public function testDefaultDeadlineIsTenDaysFromDelivery(): void
    {
        $this->assertSame('2027-01-11', stav_default_deadline('2027-01-01'));
        $this->assertSame('', stav_default_deadline(''));
        $this->assertSame('', stav_default_deadline('1. 1. 2027'));
    }

    public function testSaveValidatesAndStores(): void
    {
        $err = stav_save(['subject' => '', 'received_on' => 'x']);
        $this->assertIsArray($err);
        $this->assertArrayHasKey('subject', $err);
        $this->assertArrayHasKey('received_on', $err);

        $id = stav_save(['subject' => 'Nástavba domu Lipová 3', 'authority' => 'Stavební úřad Brno-střed', 'ref_no' => 'SÚ/123/2027',
            'received_on' => '2027-01-04', 'deadline' => '', 'note' => '<b>pozor</b>'], 'Jana');
        $this->assertIsInt($id);
        $r = stav_get($id);
        $this->assertSame('2027-01-14', $r['deadline'], 'bez zadané lhůty se doplní 10 dnů od doručení');
        $this->assertSame('open', $r['status']);
        $this->assertSame('<b>pozor</b>', $r['note'], 'text se ukládá, escapuje se až při výpisu');

        $this->assertIsArray(stav_save(['subject' => 'X', 'received_on' => '2027-01-04', 'deadline' => '2027-01-01']), 'lhůta nesmí být před doručením');
        $this->assertTrue(stav_set_status($id, 'objected'));
        $this->assertSame('objected', stav_get($id)['status']);
        $this->assertFalse(stav_set_status($id, 'hack'));
        stav_delete($id);
        $this->assertNull(stav_get($id));
    }

    public function testDeadlineReachesWhatIsNeeded(): void
    {
        $open = stav_save(['subject' => 'Přístavba garáže', 'received_on' => '2027-03-01', 'deadline' => '2027-03-11']);
        $far = stav_save(['subject' => 'Rekonstrukce sousedního domu', 'received_on' => '2027-03-01', 'deadline' => '2027-06-30']);
        $closed = stav_save(['subject' => 'Bez námitek', 'received_on' => '2027-03-01', 'deadline' => '2027-03-11']);
        stav_set_status($closed, 'no_objection');

        $items = array_column(ap_src_stav('2027-03-05'), null, 'key');
        $this->assertArrayHasKey('stav:' . $open, $items);
        $this->assertArrayNotHasKey('stav:' . $far, $items, 'lhůta za víc než 30 dní');
        $this->assertArrayNotHasKey('stav:' . $closed, $items, 'vyřízené řízení se nehlídá');
        $this->assertSame('week', $items['stav:' . $open]['level']);
        $this->assertStringContainsString('11. 3. 2027', $items['stav:' . $open]['why']);
        $this->assertSame('/admin/stavebni-rizeni#r' . $open, $items['stav:' . $open]['href']);

        $late = array_column(ap_src_stav('2027-03-12'), null, 'key')['stav:' . $open];
        $this->assertSame('late', $late['level']);
        $this->assertStringContainsString('§ 190', $late['why']);
        $this->assertContains('stav:' . $open, array_column(ap_collect('2027-03-05'), 'key'), 'zdroj je zapojený do Co je potřeba');
    }

    public function testPageExplainsLawAndEscapes(): void
    {
        $this->loginAs('admin');
        stav_save(['subject' => '<script>x</script>Nástavba', 'received_on' => '2027-01-04']);
        $rows = stav_list();
        $today = '2027-01-05';
        $errors = [];
        $in = [];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/stavrizeni/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>Stavební řízení</h1>', $html);
        $this->assertStringContainsString('§ 183', $html);
        $this->assertStringContainsString('§ 188', $html);
        $this->assertStringContainsString('nechce být zastupován', $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('14. 1. 2027', $html);
    }

    public function testMenuAndCatalog(): void
    {
        $this->assertSame('rozhodovani', admin_area_of('/admin/stavebni-rizeni'));
        $this->assertSame('Stavební řízení', $GLOBALS['EXT_ADMIN_NAV']['/admin/stavebni-rizeni'][0]);
        $this->assertContains('/admin/stavebni-rizeni', array_merge(...array_column(catalog_flat(), 'admin')));
        $this->assertNull(plan_feature_for('/admin/stavebni-rizeni'), 'zákonná povinnost – i v edici Zdarma');
    }
}
