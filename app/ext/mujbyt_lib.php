<?php
declare(strict_types=1);

/*
 * Můj byt (návrh 34): jedna stránka obyvatele s tím, co se týká jeho jednotky – zálohy a stav plateb, poslední odečty,
 * vyúčtování a závady. Nic nového neukládá ani nepočítá: bere stejná data a stejná pravidla viditelnosti jako stránky
 * Platby a zálohy, Odečty měřidel, Moje vyúčtování a Závady v bytě a vede na ně. Co obyvatel na těch stránkách nevidí
 * (vypnutá sekce, funkce mimo edici, vyúčtování jen pro vlastníky), nevidí ani tady.
 */

$GLOBALS['EXT_RESIDENT_NAV']['/muj-byt'] = ['Můj byt', fn() => (bool) my_unit_ids()];

/** Data stránky Můj byt pro přihlášeného obyvatele: jedna položka na jednotku. */
function mujbyt_data(array $u): array
{
    $ids = array_map('intval', user_unit_ids((int) $u['id']));
    if (!$ids) {
        return [];
    }
    $in = implode(',', $ids);
    $units = all("SELECT * FROM units WHERE id IN ($in) ORDER BY entrance, number + 0, number");
    $pay = feature_on('platby') && plan_has('platby');
    $accounts = $bank = [];
    if ($pay) {
        foreach (all("SELECT * FROM unit_accounts WHERE unit_id IN ($in)") as $a) {
            $accounts[(int) $a['unit_id']] = $a;
        }
        $bank = $accounts ? bank_paid_since() : [];
    }
    $readings = [];
    if (feature_on('odecty')) {
        foreach (all("SELECT r.unit_id, r.kind, MAX(r.amount) AS amount, r.read_date FROM readings r
            JOIN (SELECT unit_id, kind, MAX(read_date) AS d FROM readings WHERE unit_id IN ($in) GROUP BY unit_id, kind) x
              ON x.unit_id = r.unit_id AND x.kind = r.kind AND x.d = r.read_date
            GROUP BY r.unit_id, r.kind, r.read_date ORDER BY r.kind") as $r) {
            $readings[(int) $r['unit_id']][] = $r;
        }
    }
    $statements = [];
    // Vyúčtování jen v edici, která ho má – stránka /vyuctovani by jinak odkaz z Mého bytu odmítla.
    foreach (function_exists('modf_items_for_user') && plan_has('vyuctovani') ? modf_items_for_user($u) : [] as $it) {
        $statements[(int) $it['unit_id']] ??= $it;   // nejnovější doručené vyúčtování jednotky
    }
    // Vyúčtování nahrané jako dokument jednotky (Dokumenty → jen pro jednotku): Dokumenty jsou ve všech edicích.
    $docs = mujbyt_statement_docs($u, $ids);
    $cases = function_exists('unitcase_enabled') && unitcase_enabled() ? array_keys(unitcase_my_units($u)) : [];
    $out = [];
    foreach ($units as $un) {
        $id = (int) $un['id'];
        $acc = $accounts[$id] ?? null;
        $out[] = [
            'unit' => $un,
            'account' => $acc ? ['prescribed' => (float) $acc['prescribed'], 'balance' => pay_state_visible($u) ? (float) $acc['balance'] + (float) ($bank[$id] ?? 0) : null, 'as_of' => (string) $acc['as_of']] : null,
            'payOn' => $pay,
            'readings' => $readings[$id] ?? [],
            'readOn' => feature_on('odecty'),
            'statement' => $statements[$id] ?? null,
            'statementDoc' => $docs[$id] ?? null,
            // Řádek Vyúčtování (i „Zatím žádné“) jen vlastníkovi a jen když je kde vyúčtování dostat.
            'statementOn' => ($u['kind'] ?? '') === 'owner' && (feature_on('dokumenty') || (function_exists('modf_items_for_user') && plan_has('vyuctovani'))),
            'cases' => in_array($id, array_map('intval', $cases), true),
        ];
    }
    return $out;
}

/**
 * Poslední vyúčtování každé jednotky uživatele nahrané jako dokument jednotky („Vyúčtování služeb 2026“ z hromadného
 * nahrání Dokumenty pro jednotky): [unit_id => dokument]. Jen pro vlastníka (vyúčtování je pro vlastníky jako na stránce
 * Moje vyúčtování), jen jeho jednotky a jen se zapnutou sekcí Dokumenty. Vyúčtování se pozná podle názvu nebo souboru.
 */
function mujbyt_statement_docs(array $u, array $unitIds): array
{
    $unitIds = array_values(array_intersect(array_map('intval', $unitIds), user_unit_ids((int) ($u['id'] ?? 0))));
    if (($u['kind'] ?? '') !== 'owner' || !$unitIds || !feature_on('dokumenty')) {
        return [];
    }
    $out = [];
    foreach (all('SELECT * FROM documents WHERE unit_id IN (' . implode(',', $unitIds) . ') ORDER BY doc_date IS NULL, doc_date DESC, id DESC') as $d) {
        $name = mb_strtolower($d['title'] . ' ' . $d['original_name']);
        if (str_contains($name, 'vyúčt') || str_contains($name, 'vyuct')) {
            $out[(int) $d['unit_id']] ??= $d;
        }
    }
    return $out;
}
