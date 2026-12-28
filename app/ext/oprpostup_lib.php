<?php
declare(strict_types=1);

/*
 * Velká oprava od A do Z (edice Standard, součást Oprav): postup od odhadu ceny po konec záruky na stránce opravy.
 * Web z údajů pozná, co je hotové a co je na řadě: kdo smí rozhodnout (limit výboru), nabídky, schválení shromážděním,
 * výběr, objednání, převzetí s vadami a záruka. Malá oprava má postup sbalený.
 * Zákon: § 13 odst. 2 nařízení vlády č. 366/2013 Sb. (limit výboru), § 1208 OZ (působnost shromáždění), § 2605, § 2618, § 2628 a § 2629 OZ (převzetí a vady).
 * Tabulky opr_steps a opr_defects zakládá opr_ready().
 */

/** Limit výboru: náklad na opravu v průměru na jednotku (§ 13 odst. 2 nařízení vlády č. 366/2013 Sb.). */
const OPR_LIMIT_UNIT = 1000;
const OPR_DECISIONS = ['' => 'podle ceny a počtu jednotek', 'vybor' => 'výbor', 'shromazdeni' => 'shromáždění', 'havarie' => 'výbor, je to oprava po havárii'];
/** Kolik nabídek web doporučuje u opravy, o které rozhoduje shromáždění (doporučení webu, ne zákon). */
const OPR_OFFERS_WANTED = 3;
/** S jakým předstihem Co čeká připomene konec záruky, odstranění vady a konec platnosti nabídky (dny). */
const OPR_WARRANTY_DAYS = 60;
const OPR_DEFECT_DAYS = 14;
const OPR_VALID_DAYS = 14;

function opr_steps(int $repairId): array
{
    opr_ready();
    $s = one('SELECT * FROM opr_steps WHERE repair_id = ?', [$repairId]) ?? [];
    return array_map('strval', array_filter($s, fn($v) => $v !== null)) + ['repair_id' => (string) $repairId, 'decision' => '', 'event_id' => '0', 'motion' => '', 'approved_on' => '', 'handover_on' => '', 'warranty_until' => '', 'compare' => ''];
}
function opr_steps_set(int $repairId, array $set): void
{
    opr_ready();
    if (!one('SELECT repair_id FROM opr_steps WHERE repair_id = ?', [$repairId])) {
        q("INSERT INTO opr_steps (repair_id, motion, compare) VALUES (?, '', '')", [$repairId]);
    }
    $cols = array_intersect(array_keys($set), ['decision', 'event_id', 'motion', 'approved_on', 'handover_on', 'warranty_until', 'compare']);
    q('UPDATE opr_steps SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE repair_id = ?', [...array_map(fn($c) => $set[$c], array_values($cols)), $repairId]);
}

// ---------- Kdo rozhoduje ----------

/** Nejlepší známá cena opravy: skutečná, jinak odhad, jinak nejnižší nabídka. */
function opr_amount(array $r, array $offers): float
{
    $prices = array_filter(array_map(fn($o) => (float) $o['price'], $offers));
    return (float) $r['cost'] ?: ((float) $r['estimate'] ?: ($prices ? min($prices) : 0.0));
}
/** Je oprava v Plánu oprav financovaná úvěrem? (o úvěru rozhoduje vždy shromáždění) */
function opr_loan(array $r): bool
{
    if (!(int) $r['plan_repair_id'] || !function_exists('modf_repairs') || !plan_has('plan-oprav')) {
        return false;
    }
    foreach (modf_repairs() as $p) {
        if ((int) $p['id'] === (int) $r['plan_repair_id']) {
            return $p['funding'] !== 'fund';
        }
    }
    return false;
}
/** Údaje nové opravy převzaté z položky Plánu oprav (název, odhad, poznámka); neznámá nebo hotová položka = prázdné. */
function opr_from_plan(int $planId): array
{
    if (!isset(opr_plan_items()[$planId])) {
        return [];
    }
    $p = array_column(modf_repairs(), null, 'id')[$planId];
    return ['title' => (string) $p['title'], 'description' => (string) $p['note'], 'estimate' => (float) $p['cost'], 'plan_repair_id' => $planId];
}
/** Odkaz z Plánu oprav na opravu: založená k položce, nebo formulář nové předvyplněný z plánu. Prázdné = hotová položka nebo dům bez modulu Opravy. */
function opr_plan_link(array $p): string
{
    if ($p['status'] === 'done' || !plan_has('opravy')) {
        return '';
    }
    opr_ready();
    $id = (int) val('SELECT MAX(id) FROM opr_repairs WHERE plan_repair_id = ?', [(int) $p['id']]);
    return '<a href="' . url($id ? '/admin/opravy/' . $id : '/admin/opravy/nova?plan=' . (int) $p['id']) . '">' . ($id ? 'Postup opravy' : 'Začít opravu') . '</a>';
}
/**
 * Kdo o opravě rozhoduje: ['who' => 'vybor' | 'shromazdeni' | '' (chybí cena nebo jednotky), 'why' => věta, 'large' => velká oprava].
 * Volba výboru ($decision) má přednost, stanovy mohou limit změnit.
 */
function opr_decision(string $decision, float $amount, int $units, bool $loan = false): array
{
    $limit = $units * OPR_LIMIT_UNIT;
    $m = fn(float $v) => modf_money($v);
    if ($decision === 'havarie') {
        return ['who' => 'vybor', 'why' => 'Oprava po havárii na společných částech: limit výboru neplatí. Zapište, co se stalo a proč oprava nesnesla odklad.', 'large' => $amount > $limit && $limit > 0];
    }
    if ($decision !== '') {
        return ['who' => $decision, 'why' => $decision === 'vybor' ? 'Zvolili jste, že rozhoduje výbor. Ověřte, že to dovolují stanovy.' : 'Zvolili jste, že rozhoduje shromáždění.', 'large' => $decision === 'shromazdeni' || ($amount > $limit && $limit > 0)];
    }
    if ($loan) {
        return ['who' => 'shromazdeni', 'why' => 'V Plánu oprav je u opravy úvěr. Uzavření smlouvy o úvěru musí předem schválit shromáždění.', 'large' => true];
    }
    if ($amount <= 0 || !$units) {
        return ['who' => '', 'why' => $units ? 'Doplňte odhad ceny a web určí, jestli stačí rozhodnutí výboru.' : 'Dům nemá zapsané jednotky, limit výboru proto nejde spočítat.', 'large' => false];
    }
    $rule = 'Výbor smí sám rozhodnout do ' . $m($limit) . ' (' . cz_plural($units, 'jednotka', 'jednotky', 'jednotek') . ' × ' . $m(OPR_LIMIT_UNIT) . ')';
    if ($amount > $limit) {
        return ['who' => 'shromazdeni', 'why' => $rule . ', tato oprava stojí víc.', 'large' => true];
    }
    return ['who' => 'vybor', 'why' => $rule . '.' . ($amount * 1.21 > $limit ? ' Cena je těsně pod hranicí. Ověřte, že se do ní vejde i s DPH a vícepracemi.' : ''), 'large' => false];
}

// ---------- Shromáždění ----------

/** Nadcházející shromáždění, do jejichž programu jde bod přidat: id => popis. Pozvánka už rozeslaná = false (program se nemění). */
function opr_assemblies(): array
{
    $out = [];
    foreach (assembly_list()['upcoming'] as $ev) {
        $out[(int) $ev['id']] = ['title' => $ev['title'] . ' ' . cz_date((string) $ev['event_date']), 'open' => assembly_notice($ev)['sent'] === ''];
    }
    return $out;
}
/** Návrh usnesení k opravě. Vychází z vybrané firmy a ceny; co chybí, označí [doplnit]. */
function opr_motion(array $r, array $choice): string
{
    $chosen = $choice['chosen_at'] !== '' ? $choice['supplier'] : '';
    $price = $chosen !== '' && (float) $choice['price'] > 0 ? (float) $choice['price'] : 0.0;
    $tail = ($chosen !== '' ? ' firmou ' . $chosen : '') . ' za cenu nejvýše ' . ($price ? modf_money($price) . ' bez DPH' : '[doplnit] Kč bez DPH') . '.';
    $head = 'Shromáždění schvaluje opravu „';
    return $head . mb_strimwidth((string) $r['title'], 0, max(20, 296 - mb_strlen($head . $tail)), '…') . '“' . $tail;
}
/** Přidá opravu jako bod k hlasování do programu shromáždění (před různé a závěr). Vrací null, nebo větu s chybou. */
function opr_to_assembly(array $r, int $eventId, string $motion): ?string
{
    $motion = trim((string) preg_replace('/\s+/u', ' ', $motion));
    $a = opr_assemblies()[$eventId] ?? null;
    if (!$a) {
        return 'Vyberte nadcházející shromáždění.';
    }
    if (!$a['open']) {
        return 'Pozvánka na toto shromáždění už je rozeslaná, web do něj další bod nepřidá.';
    }
    if ($motion === '' || mb_strlen($motion) > 300) {
        return 'Návrh usnesení napište nejvýš na 300 znaků.';
    }
    if (str_contains($motion, '[doplnit')) {
        return 'V návrhu usnesení ještě doplňte cenu.';
    }
    $points = assembly_points($eventId);
    foreach ($points as $p) {
        if (assembly_point_motion($p) === $motion) {
            return 'Tento bod už v programu je.';
        }
    }
    $at = count($points);
    while ($at > 0 && svolani_closing_point((string) $points[$at - 1]['title'])) {
        $at--;
    }
    array_splice($points, $at, 0, [['title' => mb_substr('Oprava domu: ' . $r['title'], 0, 300), 'vote' => 1, 'body' => '', 'motion' => $motion, 'majority' => 'half']]);
    [$err] = assembly_points_save($eventId, svolani_points_post($points));
    if ($err) {
        return implode(' ', $err);
    }
    opr_steps_set((int) $r['id'], ['event_id' => $eventId, 'motion' => $motion, 'approved_on' => '']);
    opr_links_set((int) $r['id'], ['poll_id' => 0]);   // platí poslední zvolená cesta, ne dřívější hlasování mimo zasedání
    return null;
}
/** Výsledek hlasování o opravě: ['state' => '' | 'ceka' | 'ano' | 'ne', 'date', 'event' => řádek termínu nebo null, 'poll' => hlasování mimo zasedání nebo null]. Zapsané datum schválení má přednost. */
function opr_approval(array $s): array
{
    $ev = (int) $s['event_id'] ? one('SELECT * FROM events WHERE id = ?', [(int) $s['event_id']]) : null;
    $vote = opr_poll_result((int) opr_links((int) $s['repair_id'])['poll_id']);
    if ($s['approved_on'] !== '') {
        return ['state' => 'ano', 'date' => $s['approved_on'], 'event' => $ev, 'poll' => $vote['poll'] ?? null];
    }
    if ($vote) {
        return ['event' => null] + $vote;
    }
    if (!$ev) {
        return ['state' => '', 'date' => '', 'event' => null, 'poll' => null];
    }
    foreach (assembly_results((int) $ev['id'])['motions'] as $m) {
        if ($m['title'] === $s['motion']) {
            return ['state' => $m['passed'] ? 'ano' : 'ne', 'date' => (string) $ev['event_date'], 'event' => $ev, 'poll' => null];
        }
    }
    return ['state' => 'ceka', 'date' => (string) $ev['event_date'], 'event' => $ev, 'poll' => null];
}

// ---------- Převzetí a záruka ----------

/** Datum + počet měsíců; konec kratšího měsíce se nepřeteče (31. 1. + 1 měsíc = 28. 2.). */
function opr_add_months(string $date, int $months): string
{
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    $first = mktime(12, 0, 0, $m + $months, 1, $y);
    return date('Y-m-', $first) . sprintf('%02d', min($d, (int) date('t', $first)));
}
/** Kolik celých měsíců je mezi daty (zpětně z konce záruky na počet měsíců ve formuláři). */
function opr_months_between(string $from, string $to): int
{
    if (!valid_date($from) || !valid_date($to) || $to <= $from) {
        return 0;
    }
    [$y1, $m1] = array_map('intval', explode('-', $from));
    [$y2, $m2] = array_map('intval', explode('-', $to));
    return ($y2 - $y1) * 12 + $m2 - $m1;
}
function opr_defects(int $repairId): array
{
    opr_ready();
    return array_map(fn($d) => ['text' => (string) $d['text']] + $d, all("SELECT * FROM opr_defects WHERE repair_id = ? ORDER BY done_on <> '', due_on = '', due_on, id", [$repairId]));
}
/**
 * Zapíše převzetí: datum, záruku v měsících, skutečnou cenu a nové vady (defect[], due[]). Oprava se označí jako hotová.
 * Vrací chyby (prázdné = uloženo).
 */
function opr_handover_save(array $r, array $in, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $id = (int) $r['id'];
    $err = [];
    $date = trim((string) ($in['handover_on'] ?? ''));
    if (!valid_date($date) || $date > $today) {
        $err[] = 'Zadejte den převzetí, nejpozději dnešní.';
    }
    $months = trim((string) ($in['warranty_months'] ?? ''));
    if ($months !== '' && (!ctype_digit($months) || (int) $months > 600)) {
        $err[] = 'Záruku zadejte jako počet měsíců (celé číslo).';
    }
    $rawCost = trim((string) ($in['cost'] ?? ''));
    $cost = modf_number($rawCost);
    if ($rawCost !== '' && ($cost === null || $cost < 0 || $cost > 1e10)) {
        $err[] = 'Skutečnou cenu zadejte jako částku v korunách.';
    }
    $new = [];
    $due = (array) ($in['due'] ?? []);
    foreach (array_slice((array) ($in['defect'] ?? []), 0, 50, true) as $i => $text) {
        $text = is_string($text) ? mb_substr(trim($text), 0, 500) : '';
        $d = is_string($due[$i] ?? null) ? trim($due[$i]) : '';
        if ($text === '') {
            continue;
        }
        if ($d !== '' && !valid_date($d)) {
            $err[] = 'Termín odstranění u vady „' . mb_strimwidth($text, 0, 40, '…') . '“ není platné datum.';
        }
        $new[] = [$text, $d];
    }
    if ($err) {
        return $err;
    }
    opr_steps_set($id, ['handover_on' => $date, 'warranty_until' => (int) $months ? opr_add_months($date, (int) $months) : '']);
    q("UPDATE opr_repairs SET status = 'hotovo', done_on = ?, updated_at = ? WHERE id = ?", [$date, date('Y-m-d H:i:s'), $id]);
    if ($rawCost !== '') {
        q('UPDATE opr_repairs SET cost = ? WHERE id = ?', [round((float) $cost, 2), $id]);
    }
    foreach ($new as [$text, $d]) {
        q("INSERT INTO opr_defects (repair_id, text, due_on, done_on) VALUES (?,?,?,'')", [$id, $text, $d]);
    }
    return [];
}

// ---------- Postup ----------

/**
 * Kroky postupu: [['key', 'title', 'state' => hotovo | ted | ceka | pozor, 'text'], …]. 'ted' má první nedokončený krok.
 * Všechno potřebné je v argumentech, ať jde postup otestovat: $o = opr_offers(), $dec = opr_decision(), $app = opr_approval().
 */
function opr_postup(array $r, array $o, array $choice, array $s, array $dec, array $app, array $defects, float $amount, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $priced = count(array_filter($o, fn($x) => (float) $x['price'] > 0));
    $ordered = $r['status'] !== 'poptavka';
    $done = $r['status'] === 'hotovo';
    $steps = [];
    $add = function (string $key, string $title, bool $ok, string $text, bool $warn = false) use (&$steps) {
        $steps[] = ['key' => $key, 'title' => $title, 'state' => $ok ? 'hotovo' : ($warn ? 'pozor' : 'ceka'), 'text' => $text];
    };
    $add('cena', 'Odhad ceny', $amount > 0 || $done, $amount > 0 ? modf_money($amount) : 'Zapište aspoň hrubý odhad.');
    $add('rozhodnuti', 'Kdo rozhoduje', $dec['who'] !== '' || $done, trim(($dec['who'] === 'vybor' ? 'Výbor. ' : ($dec['who'] === 'shromazdeni' ? 'Shromáždění. ' : '')) . $dec['why']));

    $want = $dec['who'] === 'shromazdeni' ? OPR_OFFERS_WANTED : 1;
    $offersText = $o ? 'Oslovené firmy: ' . count($o) . ', s cenou: ' . $priced . '.' : 'Zatím žádná oslovená firma.';
    if ($s['decision'] === 'havarie') {
        $offersText .= ' Po havárii nabídky nemusíte sbírat.';
    } elseif ($want > 1 && $priced < $want) {
        $offersText .= ' U větší opravy doporučujeme aspoň tři.';
    }
    $add('nabidky', 'Nabídky firem', $priced >= $want || $ordered || $s['decision'] === 'havarie', $offersText);

    $chosen = $choice['chosen_at'] !== '' || ($ordered && ((int) $r['supplier_id'] || $r['supplier_name'] !== ''));
    $add('vyber', 'Výběr firmy', $chosen || $done, $chosen ? opr_supplier_label($r) : 'Vyberte firmu a zapište důvod.');

    if ($dec['who'] === 'shromazdeni') {
        $ev = $app['event'] ? $app['event']['title'] . ' ' . cz_date((string) $app['event']['event_date']) : '';
        $vote = $app['poll'] ?? null;
        $old = $done && $app['state'] === '';   // hotová oprava z doby před tímto postupem: nevyčítat, jen uvést
        $add('shromazdeni', 'Schválení shromážděním', $app['state'] === 'ano' || $old, $old ? 'Schválení není zapsané.' : match ($app['state']) {
            'ano' => 'Schváleno ' . cz_date($app['date']) . '.',
            'ne' => $vote ? 'V hlasování mimo zasedání návrh neprošel (skončilo ' . cz_date($app['date']) . ').' : 'Na shromáždění návrh neprošel (' . $ev . ').',
            'ceka' => $vote && !(int) $vote['published'] ? 'Hlasování mimo zasedání je připravené, ale ještě není spuštěné.' : ($vote ? 'Hlasuje se mimo zasedání do ' . cz_date($app['date']) . '. Výsledek web převezme sám.' : ($app['date'] < $today ? 'Shromáždění už bylo (' . $ev . '). Zapište, jak hlasování dopadlo.' : 'Je v programu: ' . $ev . '.')),
            default => 'Zařaďte opravu do programu shromáždění, nebo nechte hlasovat mimo zasedání.',
        } . ($ordered && $app['state'] !== 'ano' ? ' Oprava už je objednaná, schválení ale není zapsané.' : ''), $app['state'] === 'ne' || ($ordered && !$old && $app['state'] !== 'ano'));
    }
    $add('objednani', 'Smlouva a objednání', $ordered, $r['ordered_on'] !== '' ? 'Objednáno ' . cz_date($r['ordered_on']) . '.' : ($ordered ? 'Objednáno.' : 'Uzavřete písemnou smlouvu a nahrajte ji do příloh.'));

    $open = array_filter($defects, fn($d) => $d['done_on'] === '');
    $late = array_filter($open, fn($d) => $d['due_on'] !== '' && $d['due_on'] < $today);
    $add('prevzeti', 'Převzetí', ($s['handover_on'] !== '' && !$open) || ($done && $s['handover_on'] === '' && !$open), ($s['handover_on'] !== '' ? 'Převzato ' . cz_date($s['handover_on']) . '.' : ($done ? 'Hotovo.' : 'Projděte dílo s firmou a zapište vady do protokolu.'))
        . ($open ? ' Neodstraněné vady: ' . count($open) . ($late ? ', po termínu: ' . count($late) : '') . '.' : ''), (bool) $late);
    if ($s['handover_on'] !== '') {
        $until = $s['warranty_until'];
        $add('zaruka', 'Záruka', true, $until === '' ? 'Záruka není zapsaná.' : ($until < $today ? 'Skončila ' : 'Do ') . cz_date($until) . '.' . ($until >= $today ? ' Web Vás ' . OPR_WARRANTY_DAYS . ' dní předem vyzve ke kontrole.' : ''));
    } else {
        $add('zaruka', 'Záruka', false, 'Zapíše se s převzetím.');
    }
    foreach ($steps as &$x) {
        if ($x['state'] !== 'hotovo') {
            $x['state'] = $x['state'] === 'pozor' ? 'pozor' : 'ted';
            break;
        }
    }
    unset($x);
    return $steps;
}
/** Vše pro stránku opravy: kroky, rozhodnutí, schválení, vady, přečtené nabídky a srovnání. */
function opr_postup_data(array $r, array $offers, array $choice): array
{
    $id = (int) $r['id'];
    $s = opr_steps($id);
    $amount = opr_amount($r, $offers);
    $dec = opr_decision($s['decision'], $amount, count(all_units()), opr_loan($r));
    $app = opr_approval($s);
    $defects = opr_defects($id);
    $reads = opr_read_by_offer($id);
    $links = opr_links($id);
    return ['links' => $links, 'survey' => opr_survey($links['survey_id']), 's' => $s, 'dec' => $dec, 'app' => $app, 'defects' => $defects, 'steps' => opr_postup($r, $offers, $choice, $s, $dec, $app, $defects, $amount), 'reads' => $reads,
        'compare' => opr_compare($r, $choice, $offers, $reads), 'docs' => opr_reads($id)];
}
/** Předvyplněná aktualita pro obyvatele k opravě (nadpis, text); bez cen, ty si výbor doplní sám. */
function opr_news(int $repairId): array
{
    if (!plan_has('opravy') || !($r = opr_get($repairId))) {
        return [];
    }
    $firm = opr_supplier_label($r);
    $s = opr_steps($repairId);
    if ($r['status'] === 'hotovo') {
        $body = 'Oprava „' . $r['title'] . '“ je hotová' . ($s['handover_on'] !== '' ? ', převzali jsme ji ' . cz_date($s['handover_on']) : '') . ".\n\nVšimnete-li si vady, nahlaste ji prosím na webu v části Závady, ať ji stihneme reklamovat.";
    } else {
        $deadline = '';
        foreach (opr_offers($repairId) as $o) {
            $deadline = $o['chosen'] ? (string) $o['deadline'] : $deadline;
        }
        $body = 'V domě nás čeká oprava „' . $r['title'] . '“' . ($firm !== '' ? ', provede ji firma ' . $firm : '') . ".\n\nZačátek prací: [doplnit]\nPředpokládané dokončení: " . ($deadline !== '' ? cz_date($deadline) : '[doplnit]') . "\nCo to pro Vás znamená: [doplnit, třeba hluk, omezený vstup, odstávka vody]\n\nS dotazy se obraťte na výbor.";
    }
    if (opr_links($repairId)['shown']) {
        $body .= "\n\nJak oprava postupuje, najdete po přihlášení na webu: " . absolute_url('/opravy');
    }
    return ['title' => mb_substr($r['title'], 0, 180), 'body' => $body, 'visibility' => 'residents'];
}

/** Co čeká: vady k odstranění, konec záruky a končící platnost nabídek. */
function ap_src_repairs(string $today): array
{
    if (!ap_has('opravy')) {
        return [];
    }
    opr_ready();
    $out = [];
    foreach (all("SELECT d.*, r.title FROM opr_defects d JOIN opr_repairs r ON r.id = d.repair_id WHERE d.done_on = '' AND d.due_on <> '' AND d.due_on <= ? ORDER BY d.due_on, d.id", [ap_add_days($today, OPR_DEFECT_DAYS)]) as $d) {
        $out[] = ap_item('oprv:' . $d['id'], 'Oprava', 'Vada k odstranění: ' . mb_strimwidth((string) preg_replace('/\s+/u', ' ', (string) $d['text']), 0, 80, '…'), 'Oprava „' . $d['title'] . '“. Zkontrolujte, jestli firma vadu odstranila.',
            (string) $d['due_on'], '/admin/opravy/' . $d['repair_id'] . '/prevzeti', (string) $d['due_on'], $today);
    }
    foreach (all("SELECT s.repair_id, s.warranty_until, r.title FROM opr_steps s JOIN opr_repairs r ON r.id = s.repair_id WHERE s.warranty_until >= ? AND s.warranty_until <= ?", [$today, ap_add_days($today, OPR_WARRANTY_DAYS)]) as $s) {
        $out[] = ap_item('oprz:' . $s['repair_id'], 'Oprava', 'Končí záruka: ' . $s['title'], 'Projděte opravené místo. Vady vytkněte firmě písemně, dokud záruka platí.', (string) $s['warranty_until'],
            '/admin/opravy/' . $s['repair_id'] . '/prevzeti', (string) $s['warranty_until'], $today);
    }
    foreach (all("SELECT * FROM opr_repairs WHERE status = 'poptavka' AND id IN (SELECT repair_id FROM opr_offer_docs WHERE state = 'hotovo')") as $r) {
        $ends = array_filter(array_map(fn($d) => $d['valid_until'], opr_read_by_offer((int) $r['id'])), fn($v) => $v >= $today && $v <= ap_add_days($today, OPR_VALID_DAYS));
        if ($ends) {
            $out[] = ap_item('oprn:' . $r['id'], 'Oprava', 'Končí platnost nabídky: ' . $r['title'], 'Vyberte firmu, nebo si nechte cenu potvrdit na delší dobu.', min($ends), '/admin/opravy/' . $r['id'] . '#vyber', min($ends), $today);
        }
    }
    return $out;
}
