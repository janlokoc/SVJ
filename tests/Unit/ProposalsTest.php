<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrhy zlepšení: agent přidává (MCP), rozhoduje provozovatel; agent jen rozpracuje přijaté. */
final class ProposalsTest extends TestCase
{
    public function testAgentAddsOperatorDecides(): void
    {
        $id = proposal_add(['title' => 'Test návrh ' . uniqid(), 'area' => 'agenda', 'benefit' => 'Výbor ušetří čas.', 'detail' => 'Postup.', 'effort' => 'S', 'confidence' => 'vysoká', 'source' => 'https://example.cz']);
        $this->assertIsInt($id);
        $p = pq('SELECT * FROM proposals WHERE id = ?', [$id])->fetch();
        $this->assertSame('new', $p['status']);
        $this->assertIsString(proposal_add(['title' => $p['title'], 'area' => 'agenda']), 'stejný název podruhé ne');
        $this->assertIsString(proposal_add(['title' => 'X', 'area' => 'neznama']), 'neznámá oblast');

        $this->assertNotNull(proposal_set_status($id, 'accepted', true), 'přijmout smí jen provozovatel');
        $this->assertNotNull(proposal_set_status($id, 'in_progress', true), 'nepřijatý návrh agent nerozpracuje');
        $this->assertNull(proposal_set_status($id, 'accepted', false, 'Ano, udělat.'));
        $this->assertNull(proposal_set_status($id, 'in_progress', true, 'Na stagingu.'));
        $p = pq('SELECT * FROM proposals WHERE id = ?', [$id])->fetch();
        $this->assertSame('in_progress', $p['status']);
        $this->assertStringContainsString('Na stagingu.', $p['note']);
        $this->assertStringContainsString('Ano, udělat.', $p['note']);
        $this->assertNull(proposal_set_status($id, 'rejected', false));
        $this->assertGreaterThanOrEqual(0, proposals_waiting());
        $this->assertSame('rejected', proposals_list('rejected')[0]['status'] ?? 'rejected');
    }

    public function testConsolePageMenuMcpAndRules(): void
    {
        $root = dirname(__DIR__, 2);
        $items = $all = proposals_list();
        $filter = '';
        ob_start();
        require $root . '/app/views/ext/navrhy/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Návrhy zlepšení', $html);
        $this->assertSame('podpora', console_current('/navrhy')[0]);
        $mcp = (string) file_get_contents($root . '/app/platform_mcp.php');
        foreach (["'list_proposals'", "case 'get_proposal':", "'add_proposal'", "'set_proposal_status'", 'PROPOSAL_AGENT_STATUS'] as $s) {
            $this->assertStringContainsString($s, $mcp);
        }
        $this->assertStringContainsString('`get_proposal`', (string) file_get_contents($root . '/docs/agent-stavitel.md'), 'Stavitel čte celý návrh, ne jen název');
        $rules = (string) file_get_contents($root . '/docs/agent-zlepsovani.md');
        $this->assertStringContainsString('nejvýš 5 nových návrhů', $rules);
        $this->assertStringContainsString('Nic nepushuje do `main`', $rules);
    }
}
