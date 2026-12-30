<?php
declare(strict_types=1);

/*
 * Podklad pro účetní (12/2026, rozhodnutí provozovatele): stránka /pro-ucetni/{kód}, kde účetní projde, jak web účtuje a jak
 * navrhujeme účtovat dál, a u každého bodu odpoví ano / ne s poznámkou. Bez přihlášení, jen pro toho, kdo má odkaz z konzole
 * (Podpora a provoz → Podklad pro účetní). Odpovědi se ukládají průběžně a provozovatel je vidí v konzoli.
 *
 * Obsah je v app/ucetni_podklad_data.php, příklady jsou na smyšleném domě. Dokud účetní bod nepotvrdí, do produkce účtování nejde.
 */
const UDOT_ANSWERS = ['ano' => 'Ano', 'ne' => 'Ne'];
const UDOT_NOTE_MAX = 3000;
const UDOT_GENERAL = 'celkem';   // poznámka k celému podkladu na konci stránky (bez ano / ne)

function udot_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS accountant_answers (item TEXT PRIMARY KEY, answer TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
        $done = true;
    }
}
/** Části podkladu: [['id', 'title', 'text', 'items' => [id => [...]]], …] (popis polí je v app/ucetni_podklad_data.php). */
function udot_sections(): array
{
    static $data = null;
    return $data ??= require dirname(__DIR__) . '/ucetni_podklad_data.php';
}
/** Všechny body: id => bod. */
function udot_items(): array
{
    return array_merge(...array_column(udot_sections(), 'items'));
}
/** Kód v odkazu; '' = odkaz zatím není vytvořený nebo je zrušený. */
function udot_code(): string
{
    return pset('udot_code');
}
function udot_link(): string
{
    return udot_code() !== '' ? platform_url('/pro-ucetni/' . udot_code()) : '';
}
/** Nový odkaz; starý tím přestane platit, odpovědi zůstanou. */
function udot_code_new(): void
{
    pset_save('udot_code', bin2hex(random_bytes(16)));
}
function udot_code_ok(string $code): bool
{
    return udot_code() !== '' && hash_equals(udot_code(), $code);
}
/** Uložené odpovědi: id => ['answer', 'note', 'updated_at']. */
function udot_answers(): array
{
    udot_schema();
    return array_column(pq('SELECT * FROM accountant_answers')->fetchAll(PDO::FETCH_ASSOC), null, 'item');
}
/** Uloží odpověď k bodu; prázdná odpověď bez poznámky bod vrátí mezi nezodpovězené. Vrací false, když bod neexistuje. */
function udot_save(string $item, string $answer, string $note): bool
{
    if ($item !== UDOT_GENERAL && !isset(udot_items()[$item])) {
        return false;
    }
    udot_schema();
    $answer = $item !== UDOT_GENERAL && isset(UDOT_ANSWERS[$answer]) ? $answer : '';
    $note = mb_substr(trim(str_replace("\r\n", "\n", $note)), 0, UDOT_NOTE_MAX);
    $old = pq('SELECT answer, note FROM accountant_answers WHERE item = ?', [$item])->fetch(PDO::FETCH_NUM);
    if ($old === [$answer, $note]) {
        return true;
    }
    pq('DELETE FROM accountant_answers WHERE item = ?', [$item]);
    if ($answer . $note !== '') {
        pq('INSERT INTO accountant_answers (item, answer, note, updated_at) VALUES (?,?,?,?)', [$item, $answer, $note, date('Y-m-d H:i:s')]);
    }
    return true;
}
/** Uloží celý formulář (bez skriptu v prohlížeči, nebo tlačítko na konci). */
function udot_save_all(array $answers, array $notes): void
{
    foreach ([...array_keys(udot_items()), UDOT_GENERAL] as $id) {
        if (isset($answers[$id]) || isset($notes[$id])) {
            udot_save($id, is_string($answers[$id] ?? null) ? $answers[$id] : '', is_string($notes[$id] ?? null) ? $notes[$id] : '');
        }
    }
}
/** ['total', 'done', 'ano', 'ne', 'note' (jen poznámka bez ano / ne)]. */
function udot_progress(?array $answers = null): array
{
    $answers ??= udot_answers();
    $items = udot_items();
    $mine = array_intersect_key($answers, $items);
    $count = fn(string $a) => count(array_filter($mine, fn($r) => $r['answer'] === $a));
    return ['total' => count($items), 'done' => count($mine), 'ano' => $count('ano'), 'ne' => $count('ne'), 'note' => $count('')];
}
/** Účetní klikla na „Odeslat“: e-mail provozovateli, nejvýš jednou za hodinu. */
function udot_finish(): void
{
    $last = pset('udot_done_at');
    pset_save('udot_done_at', date('Y-m-d H:i:s'));
    if (pset('contact_email') === '' || ($last !== '' && strtotime($last) > time() - 3600)) {
        return;
    }
    $p = udot_progress();
    try {
        platform_mail(pset('contact_email'), 'Podklad pro účetní: odpovědi jsou odeslané', "Účetní prošla podklad a odeslala odpovědi.\n\nZodpovězeno: {$p['done']} z {$p['total']} (ano {$p['ano']}, ne {$p['ne']}).\n\n"
            . 'Najdete je v konzoli: ' . platform_url('/sprava/podklad-ucetni'));
    } catch (Throwable $e) {
        error_log('SVJ web, e-mail o podkladu pro účetní: ' . $e->getMessage());
    }
}
/** Částka v příkladu zápisu. */
function udot_money(float|int $v): string
{
    return number_format((float) $v, 0, ',', "\u{a0}");
}
