<?php
declare(strict_types=1);

/*
 * Potvrzení o dluzích při převodu jednotky (§ 1186 odst. 2 občanského zákoníku): vlastník, který jednotku převádí,
 * dokládá nabyvateli potvrzení osoby odpovědné za správu domu o dluzích spojených se správou domu a pozemku.
 * Částka se bere z účetnictví domu (import POHODA – ledger_account), jinak ze zůstatků jednotek (Platby a zálohy).
 * Bez údajů zůstane částka prázdná k ručnímu vyplnění. Text je vzor – podobu si výbor může nechat zkontrolovat.
 */

/** Údaje pro potvrzení: jednotka, vlastníci, dluh a odkud je. Null = jednotka neexistuje. */
function debt_certificate(int $unitId, ?string $today = null): ?array
{
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    if (!$unit) {
        return null;
    }
    $today ??= date('Y-m-d');
    $owners = array_column(all("SELECT u.name FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'owner' ORDER BY u.name", [$unitId]), 'name');
    $amount = null;
    $source = '';
    $items = [];
    $asOf = '';
    if (function_exists('ledger_account')) {
        $acc = ledger_account($unitId, 12, $today);
        if ($acc['receivables'] || $acc['payments']) {
            $amount = (float) $acc['open'];
            $source = 'účetnictví domu';
            $asOf = substr((string) $acc['as_of'], 0, 10);
            $items = array_values(array_filter($acc['receivables'], fn($r) => $r['open'] > 0));
        }
    }
    if ($amount === null && ($a = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$unitId]))) {
        // Stav z účetnictví + platby z banky po dni stavu (jinak by potvrzení ukázalo dluh, který už je zaplacený).
        $paid = function_exists('bank_paid_since') ? (bank_paid_since()[$unitId] ?? 0.0) : 0.0;
        $amount = max(0.0, -((float) $a['balance'] + $paid));
        $source = 'přehled plateb jednotky' . ($paid ? ' včetně plateb z banky' : '');
        $asOf = (string) ($a['as_of'] ?? '');
    }
    return ['unit' => $unit, 'owners' => $owners, 'amount' => $amount, 'source' => $source, 'as_of' => $asOf, 'items' => $items, 'date' => $today];
}
