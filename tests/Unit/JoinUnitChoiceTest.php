<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Přiřazení k jednotce (12/2026): výběr podle vchodu a patra, „Nevím přesně“ s popisem bytu, jednotku pak vybere výbor. */
final class JoinUnitChoiceTest extends TestCase
{
    private static function loadJoin(): void
    {
        if (!function_exists('join_unit_options')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_join.php';
        }
    }

    public function testOptionsGroupedByEntranceAndFloorWithoutOwnerNames(): void
    {
        self::loadJoin();
        $units = all_units();
        $opts = join_unit_options($units);
        $this->assertNotEmpty($opts);
        $first = array_key_first($opts);
        $this->assertMatchesRegularExpression('/^(Vchod .+|Dům)( · \d+\. patro)?$/u', $first);
        $all = array_merge(...array_values($opts));
        $this->assertCount(count($units), $all);
        $flat = json_encode($opts, JSON_UNESCAPED_UNICODE);
        foreach ($units as $un) {
            if ($un['owner_note'] !== '') {
                $this->assertStringNotContainsString($un['owner_note'], $flat, 'jména vlastníků na veřejném formuláři nejsou');
            }
        }
        $this->assertMatchesRegularExpression('/^(byt|garáž|nebytový prostor) /u', $all[0][1]);
    }

    public function testFormAndApprovalSupportUnknownUnit(): void
    {
        $root = dirname(__DIR__, 2);
        $view = (string) file_get_contents($root . '/app/views/join.php');
        $this->assertStringContainsString('<option value="0"', $view);
        $this->assertStringContainsString('name="where"', $view);
        $this->assertStringContainsString('<optgroup', $view);
        $routes = (string) file_get_contents($root . '/app/routes_join.php');
        $this->assertStringContainsString("if (\$in['unit_id'] === 0)", $routes);
        $this->assertStringContainsString("(int) post('unit_id')", $routes, 'výbor jednotku vybere při schválení');
        $admin = (string) file_get_contents($root . '/app/views/admin/join_requests.php');
        $this->assertStringContainsString('žadatel ji nezná', $admin);
        $this->assertStringContainsString('[data-join-unit]', (string) file_get_contents($root . '/assets/app.js'));
    }
}
