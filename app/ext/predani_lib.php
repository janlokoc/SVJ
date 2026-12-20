<?php
declare(strict_types=1);

/*
 * Předání agendy novému výboru (návrh #4): kontrolní seznam kroků po volbě výboru a předávací protokol k tisku,
 * předvyplněný z webu (správci webu, vydané klíče, smlouvy, otevřené úkoly a závady). Zaškrtnuté kroky se ukládají.
 * Postupy u úřadů (rejstřík, datová schránka, banka, evidence skutečných majitelů) jsou obecné – neověřené pro konkrétní dům.
 */
$GLOBALS['EXT_ADMIN_NAV']['/admin/predani'] = ['Předání agendy výboru', 'Správa webu'];

/** Kroky předání: klíč => [název, popis]. */
const HANDOVER_STEPS = [
    'zapis' => ['Zápis do veřejného rejstříku', 'Bez zbytečného odkladu po volbě podat návrh na zápis změny členů výboru do rejstříku společenství vlastníků (justice.cz, formulář s ověřenými podpisy nebo elektronicky). Přiložit zápis ze shromáždění a souhlasy s volbou.'],
    'esm' => ['Evidence skutečných majitelů', 'Ověřit na esm.justice.cz, že se změna výboru propsala; pokud ne, podat zápis.'],
    'ds' => ['Datová schránka SVJ', 'Nový výbor si v datové schránce zřídí přístupy (oprávněné osoby) a starým členům je zruší.'],
    'banka' => ['Banka', 'Změnit podpisová práva a přístupy do internetového bankovnictví účtů společenství.'],
    'web' => ['Web domu', 'Novým členům výboru dát roli správce a funkci (Uživatelé, Výbor), odcházejícím roli odebrat. Zapnout dvoufázové ověření.'],
    'klice' => ['Klíče, čipy a razítko', 'Předat klíče od společných prostor, čipy, razítko a heslo k e-mailu společenství; zapsat do Klíče a čipy.'],
    'dokumenty' => ['Dokumenty a archiv', 'Předat stanovy, zápisy, smlouvy, účetní doklady, revizní zprávy a projektovou dokumentaci (co není na webu).'],
    'dodavatele' => ['Dodavatelé a smlouvy', 'Oznámit správci, účetní, odečtové firmě, pojišťovně a dodavatelům nové kontaktní osoby.'],
];

function handover_done(): array
{
    return array_values(array_filter(explode(',', setting('handover_done'))));
}
function handover_set(array $done): void
{
    $keys = array_values(array_intersect(array_keys(HANDOVER_STEPS), $done));
    q('DELETE FROM settings WHERE `key` = ?', ['handover_done']);
    q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['handover_done', implode(',', $keys)]);
    setting('__reset');
}
/** Podklady pro protokol z webu. */
function handover_facts(): array
{
    $has = fn(string $t) => (bool) (db_driver() === 'mysql' ? one('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) : one("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?", [$t]));
    return [
        'admins' => all("SELECT name, email, position FROM users WHERE role = 'admin' AND active = 1 ORDER BY name"),
        'keys' => $has('keys_log') ? all('SELECT * FROM keys_log WHERE returned_at IS NULL ORDER BY label') : [],
        'contracts' => $has('modf_contracts') ? all("SELECT * FROM modf_contracts ORDER BY end_date = '', end_date") : [],
        'tasks' => (int) val('SELECT COUNT(*) FROM tasks WHERE done = 0'),
        'tickets' => (int) val("SELECT COUNT(*) FROM tickets WHERE status <> 'done'"),
    ];
}
