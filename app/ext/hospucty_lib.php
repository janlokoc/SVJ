<?php
declare(strict_types=1);

/*
 * Hospodaření pro vlastníky – doplněk (návrh 37, 12/2026) k app/ext/hospodareni_lib.php:
 *  - porovnání let: výdaje podle kategorií, příjmy a fond oprav ve zveřejněných zprávách vedle sebe se změnou proti loňsku;
 *  - pohyby na účtech domu po měsících, když je výbor vlastníkům zapne (výchozí stav: vypnuto).
 * Soukromí: u příchozí platby vlastník nevidí plátce, protiúčet, variabilní symbol ani zprávu – jen druh příjmu.
 * U odchozí platby vidí dodavatele a kategorii jen z faktury, se kterou je platba spárovaná; údaje z banky se neukazují.
 */

const HOSP_COMPARE_YEARS = 3;

/**
 * Porovnání zveřejněných let do roku $y včetně (nejvýš HOSP_COMPARE_YEARS, vzestupně).
 * Vrací null, když není s čím porovnávat. Řádek: ['label', 'vals' => [rok => částka|null], 'pct' => změna posledního roku proti předchozímu].
 */
function hosp_compare(int $y, array $published): ?array
{
    $years = array_values(array_filter($published, fn($p) => $p <= $y));
    rsort($years);
    $years = array_reverse(array_slice($years, 0, HOSP_COMPARE_YEARS));
    if (count($years) < 2 || !in_array($y, $years, true)) {
        return null;
    }
    $reports = [];
    foreach ($years as $yy) {
        $reports[$yy] = hosp_view($yy)[1];
    }
    $pct = function (array $vals) use ($years): ?int {
        $last = $vals[$years[count($years) - 1]] ?? null;
        $prev = $vals[$years[count($years) - 2]] ?? null;
        return $last !== null && $prev !== null && abs((float) $prev) >= 1 ? (int) round(((float) $last - (float) $prev) / abs((float) $prev) * 100) : null;
    };
    $rows = [];
    $labels = [];
    foreach ($reports as $r) {
        foreach ((array) ($r['expense']['cats'] ?? []) as $k => $c) {
            $labels[(string) $k] = (string) ($c['label'] ?? $k);
        }
    }
    foreach ($labels as $k => $label) {
        $vals = [];
        foreach ($years as $yy) {
            $vals[$yy] = round((float) ($reports[$yy]['expense']['cats'][$k]['sum'] ?? 0), 2);
        }
        if (array_sum(array_map('abs', $vals)) > 0) {
            $rows[] = ['label' => $label, 'vals' => $vals, 'pct' => $pct($vals)];
        }
    }
    $line = function (string $label, callable $get) use ($years, $reports, $pct): array {
        $vals = [];
        foreach ($years as $yy) {
            $v = $get($reports[$yy]);
            $vals[$yy] = $v === null ? null : round((float) $v, 2);
        }
        return ['label' => $label, 'vals' => $vals, 'pct' => $pct($vals)];
    };
    return ['years' => $years, 'rows' => $rows,
        'expense' => $line('Výdaje celkem', fn($r) => $r['expense']['total'] ?? null),
        'income' => $line('Příjmy celkem', fn($r) => $r['income']['total'] ?? null),
        'fund' => $line('Fond oprav k 31. 12.', fn($r) => $r['fund']['end'] ?? null)];
}

/** Výbor zapnul vlastníkům pohyby na účtech a web nějaké účty s pohyby má. */
function hosp_bank_public(): bool
{
    return setting('hosp_bank_public') === '1' && hosp_bank_ok() && hosp_accounts_ok();
}
/** Měsíce (RRRR-MM, nejnovější první), ve kterých jsou na účtech domu pohyby. */
function hosp_bank_months(): array
{
    $m = array_values(array_unique(array_map(fn($d) => substr((string) $d, 0, 7), array_column(all("SELECT DISTINCT tx_date FROM bank_tx WHERE account_id > 0 AND tx_date <> ''"), 'tx_date'))));
    rsort($m);
    return $m;
}
/**
 * Pohyby na účtech domu za měsíc ve tvaru pro vlastníky. Vrací účty: ['name', 'kind', 'balance', 'balance_at', 'in', 'out',
 * 'rows' => [['date', 'amount', 'label', 'detail']]]. Z údajů banky jde ven jen datum a částka.
 */
function hosp_bank_statement(string $month): array
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return [];
    }
    $cats = hosp_expense_cats();
    $hasInv = function_exists('vyd_ready');
    if ($hasInv) {
        vyd_ready();
    }
    $out = [];
    foreach (all('SELECT * FROM bank_accounts ORDER BY id') as $a) {
        $rows = [];
        $in = $outSum = 0.0;
        foreach (all('SELECT id, tx_date, amount, unit_id, invoice_id FROM bank_tx WHERE account_id = ? AND tx_date LIKE ? ORDER BY tx_date DESC, id DESC', [(int) $a['id'], $month . '-%']) as $t) {
            $amount = round((float) $t['amount'], 2);
            $detail = '';
            if ($amount >= 0) {
                $label = (int) $t['unit_id'] > 0 ? 'Platba vlastníka' : 'Ostatní příjem';
                $in += $amount;
            } else {
                $label = 'Výdaj bez přiřazené faktury';
                $inv = $hasInv && (int) $t['invoice_id'] > 0 ? one('SELECT supplier_name, category FROM vyd_invoices WHERE id = ?', [(int) $t['invoice_id']]) : null;
                if ($inv) {
                    $label = trim((string) $inv['supplier_name']) !== '' ? (string) $inv['supplier_name'] : 'Faktura dodavatele';
                    $detail = (string) ($cats[(string) $inv['category']] ?? '');
                }
                $outSum += $amount;
            }
            $rows[] = ['date' => (string) $t['tx_date'], 'amount' => $amount, 'label' => $label, 'detail' => $detail];
        }
        $out[] = ['name' => (string) $a['name'], 'kind' => (string) $a['kind'], 'balance' => (string) $a['balance_at'] !== '' ? round((float) $a['balance'], 2) : null,
            'balance_at' => (string) $a['balance_at'], 'in' => round($in, 2), 'out' => round(-$outSum, 2), 'rows' => $rows];
    }
    return $out;
}
