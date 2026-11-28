<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Záloha dat ke stažení obsahuje i tabulky modulů z app/ext (přihlášené přes $GLOBALS['EXT_BACKUP']). */
final class BackupExtTablesTest extends TestCase
{
    public function testModuleTablesAreBackedUpAndRestored(): void
    {
        $tables = backup_ext_tables();
        foreach (['cm_meetings', 'task_items', 'opr_repairs', 'vyd_invoices', 'revf_findings', 'cin_confirms', 'rcpt_groups', 'sched_items', 'doc_versions', 'label_templates'] as $t) {
            $this->assertContains($t, $tables, "$t je v záloze");
        }
        $data = backup_data();
        $this->assertArrayHasKey('cm_meetings', $data['tables']);
        // Starší záloha bez tabulek modulů je při obnově nechá být.
        $old = $data;
        unset($old['tables']['task_items']);
        $before = (int) val('SELECT COUNT(*) FROM task_items');
        restore_data($old);
        $this->assertSame($before, (int) val('SELECT COUNT(*) FROM task_items'));
    }
}
