<?php
declare(strict_types=1);

/*
 * Podklad pro účetní (12/2026, rozhodnutí provozovatele): stránka /pro-ucetni/{kód}, kde účetní projde, jak web účtuje a jak
 * navrhujeme účtovat dál, a u každého bodu odpoví ano / ne s poznámkou. Bez přihlášení, jen pro toho, kdo má odkaz z konzole
 * (Podpora a provoz → Podklad pro účetní). Odpovědi se ukládají průběžně a provozovatel je vidí v konzoli.
 *
 * Obsah je v app/ucetni_podklad_data.php, příklady jsou na smyšleném domě. Dokud účetní bod nepotvrdí, do produkce účtování nejde.
 *
 * Stejně funguje podklad pro právníka (/pro-pravnika/{kód}, app/pravnik_podklad_data.php). Druhy podkladů jsou v UDOT_KINDS; funkce berou druh
 * jako poslední parametr. Každý druh má vlastní odkaz, tabulku odpovědí i nastavení.
 */
const UDOT_ANSWERS = ['ano' => 'Ano', 'ne' => 'Ne'];
const UDOT_NOTE_MAX = 20000;   // 3000 nestačilo, prohlížeč text bez upozornění uřízl (1/2027)
const UDOT_GENERAL = 'celkem';   // poznámka k celému podkladu na konci stránky (bez ano / ne)

/** Druh podkladu => adresa, stránka v konzoli, tabulka odpovědí, předpona nastavení, soubor s obsahem a texty. */
const UDOT_KINDS = [
    'ucetni' => ['path' => '/pro-ucetni', 'console' => '/podklad-ucetni', 'table' => 'accountant_answers', 'set' => 'udot', 'file' => 'ucetni_podklad_data.php',
        'title' => 'Podklad pro účetní', 'send' => 'účetní', 'who' => 'Účetní', 'h1' => 'Jak web účtuje společenství vlastníků',
        'lead' => 'Prosíme o kontrolu. U každého bodu označte, jestli takové účtování souhlasí, a když ne, napište, jak má být.',
        'intro' => ['Společný WEB je služba pro výbory domů. Z plateb, faktur a předpisů záloh má sestavit účetní deník a později návrh závěrky. Co nepotvrdíte, domům nezapneme. Úřadům web nic neposílá.',
            'U bodů označených „Zdroje se liší“ jsme našli víc způsobů účtování. Na nich nám záleží nejvíc.'],
        'question' => 'Souhlasí?', 'badge' => 'Zdroje se liší', 'why' => 'Jiná možnost:', 'more' => 'Cokoli dalšího, co má web u účetnictví SVJ umět nebo hlídat',
        'console_lead' => 'Účetní projde na webu, jak účtujeme, a u každého bodu odpoví ano nebo ne. Co nepotvrdí, do produkce nepůjde.'],
    'pravnik' => ['path' => '/pro-pravnika', 'console' => '/podklad-pravnik', 'table' => 'lawyer_answers', 'set' => 'pdot', 'file' => 'pravnik_podklad_data.php',
        // Druhé kolo (1/2027, rozhodnutí provozovatele): stejný odkaz, jen body k potvrzení. Poznámka k celku a datum odeslání mají vlastní klíče, první kolo je v konzoli.
        'general' => 'k2-celkem', 'done' => 'pdot2_done_at', 'archive' => 'pravnik_kolo1_data.php', 'archive_done' => 'pdot_done_at',
        'title' => 'Podklad pro právníka', 'send' => 'právníkovi', 'who' => 'Právník', 'h1' => 'Právní texty Společného WEBu k potvrzení',
        'lead' => 'Prosíme o kontrolu. U každého bodu označte, jestli je v pořádku, a když ne, napište, co změnit.',
        'intro' => ['Děkujeme za první odpovědi. Podle nich jsme texty upravili a zbylo jen to, co prosíme potvrdit v novém znění. K ostatním bodům se vracet nemusíte.',
            'Texty připravila umělá inteligence, paragrafy jsme porovnali se zněním zákonů.'],
        'question' => 'Je to v pořádku?', 'badge' => 'Nejsme si jistí', 'why' => 'Proč si nejsme jistí:', 'more' => 'Cokoli dalšího, co by měl provozovatel nebo výbor domu ošetřit',
        'console_lead' => 'Na stránce jsou jen body, které má právník ještě potvrdit. Odkaz je stejný jako dřív. Odpovědi z prvního kola jsou dole.'],
];

function udot_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS accountant_answers (item TEXT PRIMARY KEY, answer TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
        platform_db()->exec("CREATE TABLE IF NOT EXISTS lawyer_answers (item TEXT PRIMARY KEY, answer TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
        $done = true;
    }
}
/** Části podkladu: [['id', 'title', 'text', 'items' => [id => [...]]], …] (popis polí je v app/ucetni_podklad_data.php). */
function udot_sections(string $k = 'ucetni'): array
{
    static $data = [];
    return $data[$k] ??= require dirname(__DIR__) . '/' . UDOT_KINDS[$k]['file'];
}
/** Klíč poznámky k celému podkladu a nastavení s datem odeslání (druhé kolo má vlastní, aby nevypadalo jako zodpovězené). */
function udot_general(string $k = 'ucetni'): string
{
    return UDOT_KINDS[$k]['general'] ?? UDOT_GENERAL;
}
function udot_done_at(string $k = 'ucetni'): string
{
    return pset(UDOT_KINDS[$k]['done'] ?? UDOT_KINDS[$k]['set'] . '_done_at');
}
/** Odpovědi z předchozího kola pro konzoli: [[část, [[pořadí, název bodu, odpověď nebo null]…]]…]; [] = žádné předchozí kolo nebo bez odpovědí. */
function udot_archive(string $k, array $answers): array
{
    if (!isset(UDOT_KINDS[$k]['archive'])) {
        return [];
    }
    $n = 0;
    $any = false;
    $out = [];
    foreach (require dirname(__DIR__) . '/' . UDOT_KINDS[$k]['archive'] as [$title, $items]) {
        $rows = [];
        foreach ($items as $id => $name) {
            $any = $any || isset($answers[$id]);
            $rows[] = [++$n, $name, $answers[$id] ?? null];
        }
        $out[] = [$title, $rows];
    }
    return $any || isset($answers[UDOT_GENERAL]) ? $out : [];
}
/** Všechny body: id => bod. */
function udot_items(string $k = 'ucetni'): array
{
    return array_merge(...array_column(udot_sections($k), 'items'));
}
/** Kód v odkazu; '' = odkaz zatím není vytvořený nebo je zrušený. */
function udot_code(string $k = 'ucetni'): string
{
    return pset(UDOT_KINDS[$k]['set'] . '_code');
}
function udot_link(string $k = 'ucetni'): string
{
    return udot_code($k) !== '' ? platform_url(UDOT_KINDS[$k]['path'] . '/' . udot_code($k)) : '';
}
/** Nový odkaz; starý tím přestane platit, odpovědi zůstanou. */
function udot_code_new(string $k = 'ucetni'): void
{
    pset_save(UDOT_KINDS[$k]['set'] . '_code', bin2hex(random_bytes(16)));
}
function udot_code_ok(string $code, string $k = 'ucetni'): bool
{
    return udot_code($k) !== '' && hash_equals(udot_code($k), $code);
}
/** Uložené odpovědi: id => ['answer', 'note', 'updated_at']. */
function udot_answers(string $k = 'ucetni'): array
{
    udot_schema();
    return array_column(pq('SELECT * FROM ' . UDOT_KINDS[$k]['table'])->fetchAll(PDO::FETCH_ASSOC), null, 'item');
}
/** Uloží odpověď k bodu; prázdná odpověď bez poznámky bod vrátí mezi nezodpovězené. Vrací false, když bod neexistuje. */
function udot_save(string $item, string $answer, string $note, string $k = 'ucetni'): bool
{
    if ($item !== udot_general($k) && !isset(udot_items($k)[$item])) {
        return false;
    }
    udot_schema();
    $table = UDOT_KINDS[$k]['table'];
    $answer = $item !== udot_general($k) && isset(UDOT_ANSWERS[$answer]) ? $answer : '';
    $note = mb_substr(trim(str_replace("\r\n", "\n", $note)), 0, UDOT_NOTE_MAX);
    $old = pq("SELECT answer, note FROM $table WHERE item = ?", [$item])->fetch(PDO::FETCH_NUM);
    if ($old === [$answer, $note]) {
        return true;
    }
    pq("DELETE FROM $table WHERE item = ?", [$item]);
    if ($answer . $note !== '') {
        pq("INSERT INTO $table (item, answer, note, updated_at) VALUES (?,?,?,?)", [$item, $answer, $note, date('Y-m-d H:i:s')]);
    }
    return true;
}
/** Uloží celý formulář (bez skriptu v prohlížeči, nebo tlačítko na konci). */
function udot_save_all(array $answers, array $notes, string $k = 'ucetni'): void
{
    foreach ([...array_keys(udot_items($k)), udot_general($k)] as $id) {
        if (isset($answers[$id]) || isset($notes[$id])) {
            udot_save($id, is_string($answers[$id] ?? null) ? $answers[$id] : '', is_string($notes[$id] ?? null) ? $notes[$id] : '', $k);
        }
    }
}
/** ['total', 'done', 'ano', 'ne', 'note' (jen poznámka bez ano / ne)]. */
function udot_progress(?array $answers = null, string $k = 'ucetni'): array
{
    $answers ??= udot_answers($k);
    $items = udot_items($k);
    $mine = array_intersect_key($answers, $items);
    $count = fn(string $a) => count(array_filter($mine, fn($r) => $r['answer'] === $a));
    return ['total' => count($items), 'done' => count($mine), 'ano' => $count('ano'), 'ne' => $count('ne'), 'note' => $count('')];
}
/** Účetní nebo právník klikl na „Odeslat“: e-mail provozovateli, nejvýš jednou za hodinu. */
function udot_finish(string $k = 'ucetni'): void
{
    $c = UDOT_KINDS[$k];
    $last = udot_done_at($k);
    pset_save($c['done'] ?? $c['set'] . '_done_at', date('Y-m-d H:i:s'));
    if (pset('contact_email') === '' || ($last !== '' && strtotime($last) > time() - 3600)) {
        return;
    }
    $p = udot_progress(null, $k);
    try {
        platform_mail(pset('contact_email'), $c['title'] . ': odpovědi jsou odeslané', "Odpovědi jsou odeslané.\n\nZodpovězeno: {$p['done']} z {$p['total']} (ano {$p['ano']}, ne {$p['ne']}).\n\n"
            . 'Najdete je v konzoli: ' . platform_url('/sprava' . $c['console']));
    } catch (Throwable $e) {
        error_log('SVJ web, e-mail o podkladu (' . $k . '): ' . $e->getMessage());
    }
}
/** Částka v příkladu zápisu. */
function udot_money(float|int $v): string
{
    return number_format((float) $v, 0, ',', "\u{a0}");
}
