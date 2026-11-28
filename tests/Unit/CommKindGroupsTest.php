<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Skupiny příjemců: hotové skupiny podle druhu jednotky z evidence (byty, garáže, nebytové prostory) a rychlý výběr ve formuláři. */
final class CommKindGroupsTest extends TestCase
{
    private array $old = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->old = all('SELECT id, kind FROM units');
    }

    protected function tearDown(): void
    {
        foreach ($this->old as $u) {
            q('UPDATE units SET kind = ? WHERE id = ?', [$u['kind'], $u['id']]);
        }
        parent::tearDown();
    }

    public function testKindPlacesFollowUnitEvidence(): void
    {
        q("UPDATE units SET kind = 'byt'");
        $this->assertSame(['byt' => 'Byty'], rcpt_kinds());
        $this->assertArrayNotHasKey('Druh jednotky', rcpt_places(), 'jen jeden druh – volba by nic nezměnila');
        $g = (int) $this->old[0]['id'];
        q("UPDATE units SET kind = 'garaz' WHERE id = ?", [$g]);
        $kinds = rcpt_kinds();
        $this->assertSame('Garáže', $kinds['garaz']);
        if (rcpt_on()) {
            $this->assertSame('Garáže', rcpt_places()['Druh jednotky']['druh:garaz']);
        }
        $this->assertSame([$g], rcpt_unit_ids('druh:garaz'));
        $this->assertSame('garáže', rcpt_places_all()['druh:garaz']);
    }

    public function testQuickSelectWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/ext/komunikace/groups.php');
        $this->assertStringContainsString('data-rcpt-select="kind:', $v);
        $this->assertStringContainsString('data-kind="', $v);
        $this->assertStringContainsString('<span class="tag tag-kind-', $v, 'u jednotky je vidět, zda je to byt, nebo garáž');
        $this->assertStringContainsString("document.querySelectorAll('[data-rcpt-units]')", (string) file_get_contents($root . '/assets/app.js'));
    }
}
