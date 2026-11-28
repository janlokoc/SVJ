<?php
declare(strict_types=1);

/*
 * Texty automatických e-mailů (edice Standard, funkce 'sablony-emailu').
 *
 * Výbor si u hlavních automatických zpráv domu upraví úvodní a závěrečný text. Povinná část uprostřed (údaje, odkaz,
 * zákonné upozornění) se skládá v kódu a upravit nejde – tak nejde rozbít odkaz ani právní text.
 * Proměnné ve složených závorkách ({jmeno}, {dum} …) se doplní u každého příjemce; neznámou proměnnou nejde uložit.
 * Uloženo v nastavení domu (settings: mailtpl_<klíč> = {"intro": …, "outro": …}). Bez funkce platí výchozí texty.
 *
 * Použití: mail_tpl_text('upominka', ['jmeno' => …], $povinnaCast) – vrátí celý text zprávy.
 */

/**
 * Šablony: klíč => [název, kdy se posílá, výchozí úvod, výchozí závěr, proměnné => popis, ukázkové hodnoty, ukázka povinné části, přípona].
 * Výchozí texty skládají přesně dosavadní znění zpráv.
 */
const MAIL_TEMPLATES = [
    'pozvanka-ucet' => [
        'Pozvánka na web (nový účet)',
        'Když výbor založí obyvateli účet nebo mu pozvánku pošle znovu.',
        "Dobrý den,\n\nvýbor {dum} Vám založil účet na webu společenství. Najdete tam oznámení výboru, dokumenty a můžete potvrdit účast na shromáždění.",
        'Pokud zprávu nečekáte, ignorujte ji prosím.',
        ['jmeno' => 'jméno příjemce', 'dum' => 'název společenství'],
        ['jmeno' => 'Jana Nováková'],
        "Účet si aktivujete nastavením hesla na této adrese (platí 14 dní):\nhttps://lipova12.example.cz/pozvanka/…\n\nPřihlašovat se budete tímto e-mailem.",
        "\n",
    ],
    'upominka' => [
        'Upomínka nedoplatku',
        'Tlačítko „Poslat upomínku dlužníkům“ v části Platby na jednotku – vlastníkům jednotek s nedoplatkem.',
        'Dobrý den,',
        "Pokud jste platbu mezitím odeslali, považujte tuto zprávu za bezpředmětnou.\n\n{dum}",
        ['jmeno' => 'jméno vlastníka', 'dum' => 'název společenství', 'jednotka' => 'označení jednotky', 'castka' => 'výše nedoplatku'],
        ['jmeno' => 'Jana Nováková', 'jednotka' => '12/A/3', 'castka' => '1 250 Kč'],
        "u jednotky 12/A/3 evidujeme k 1. 11. 2026 nedoplatek 1 250 Kč.\nProsíme o úhradu na účet společenství 123456789/0800, variabilní symbol 103.\nPlatební údaje včetně QR kódu najdete po přihlášení: https://lipova12.example.cz/platby",
        '',
    ],
    'spotreba' => [
        'Informace o spotřebě (měsíčně)',
        'Každý měsíc obyvatelům jednotek s dálkovými odečty (povinné upozornění podle zákona č. 67/2013 Sb., § 8a).',
        'Dobrý den,',
        '',
        ['jmeno' => 'jméno příjemce', 'dum' => 'název společenství', 'mesic' => 'měsíc, za který je spotřeba'],
        ['jmeno' => 'Jana Nováková', 'mesic' => 'říjen 2026'],
        "na webu {dum} je informace o spotřebě tepla a vody ve Vaší jednotce za říjen 2026.\nNajdete ji po přihlášení v části Odečty měřidel: https://lipova12.example.cz/odecty\n\nTuto zprávu posíláme každý měsíc, protože měřidla se odečítají na dálku (zákon č. 67/2013 Sb., § 8a).",
        "\n",
    ],
    'pozvanka-shromazdeni' => [
        'Pozvánka na shromáždění (předvyplněný text)',
        'Odkaz „Poslat pozvánku e-mailem“ u termínu – předvyplní text hromadné zprávy, který můžete před odesláním ještě upravit.',
        'Výbor SVJ Vás zve:',
        '',
        ['dum' => 'název společenství', 'nazev' => 'název termínu', 'datum' => 'datum termínu'],
        ['nazev' => 'Shromáždění vlastníků', 'datum' => '15. 12. 2026'],
        "Shromáždění vlastníků se koná **úterý 15. 12. 2026 v 18:00**, společenská místnost.\n\nDejte nám prosím vědět, zda přijdete – stačí jedno kliknutí po přihlášení:\nhttps://lipova12.example.cz/terminy/7\n\nPotřebujeme vědět předem, zda bude shromáždění usnášeníschopné.",
        '',
    ],
];
/** Oddělovač úvodu od povinné části: u pozvánky na shromáždění je úvod začátkem první věty. */
const MAIL_TPL_JOIN = ['pozvanka-shromazdeni' => ' '];
const MAIL_TPL_MAX = 1000;

$GLOBALS['EXT_ADMIN_NAV']['/admin/texty-emailu'] = ['Texty automatických e-mailů', 'Komunikace'];

function mail_tpl_on(): bool
{
    return plan_has('sablony-emailu');
}
/** Uložený (nebo výchozí) úvod a závěr: ['intro', 'outro', 'custom' => bool]. */
function mail_tpl_get(string $key): array
{
    $t = MAIL_TEMPLATES[$key];
    $out = ['intro' => $t[2], 'outro' => $t[3], 'custom' => false];
    if (!mail_tpl_on()) {
        return $out;
    }
    $saved = json_decode(setting('mailtpl_' . $key), true);
    if (is_array($saved) && isset($saved['intro'], $saved['outro'])) {
        $out = ['intro' => (string) $saved['intro'], 'outro' => (string) $saved['outro'], 'custom' => true];
    }
    return $out;
}
/** Doplní proměnné ({dum} vždy). Neznámé proměnné zůstanou, jak jsou (uložit je nejde, viz mail_tpl_errors). */
function mail_tpl_fill(string $text, array $vars): string
{
    $vars += ['dum' => site('name'), 'jmeno' => ''];
    return preg_replace_callback('/\{([a-z]+)\}/', fn($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text);
}
/** Chyby úvodu a závěru před uložením. */
function mail_tpl_errors(string $key, string $intro, string $outro): array
{
    $errors = [];
    $allowed = array_keys(MAIL_TEMPLATES[$key][4]);
    foreach (['úvodní' => $intro, 'závěrečný' => $outro] as $what => $text) {
        if (mb_strlen($text) > MAIL_TPL_MAX) {
            $errors[] = 'Úvodní i závěrečný text může mít nejvýše ' . MAIL_TPL_MAX . ' znaků.';
        }
        preg_match_all('/\{([^{}]*)\}/', $text, $m);
        $unknown = array_diff(array_unique($m[1]), $allowed);
        if ($unknown) {
            $errors[] = ucfirst($what) . ' text obsahuje neznámou proměnnou ' . implode(', ', array_map(fn($v) => '{' . $v . '}', $unknown)) . '. Použít jde: ' . implode(', ', array_map(fn($v) => '{' . $v . '}', $allowed)) . '.';
        }
        if (preg_match('~https?://~i', $text)) {
            $errors[] = 'Do úvodu a závěru nepište odkazy – odkaz na web je v povinné části zprávy.';
        }
    }
    if (trim($intro) === '') {
        $errors[] = 'Úvodní text nesmí být prázdný (stačí třeba „Dobrý den,“).';
    }
    return array_values(array_unique($errors));
}
function mail_tpl_save(string $key, string $intro, string $outro): array
{
    $intro = trim(str_replace("\r\n", "\n", $intro));
    $outro = trim(str_replace("\r\n", "\n", $outro));
    $errors = mail_tpl_errors($key, $intro, $outro);
    if (!$errors) {
        $t = MAIL_TEMPLATES[$key];
        $value = $intro === $t[2] && $outro === $t[3] ? '' : json_encode(['intro' => $intro, 'outro' => $outro], JSON_UNESCAPED_UNICODE);
        mail_tpl_store($key, $value);
    }
    return $errors;
}
function mail_tpl_reset(string $key): void
{
    mail_tpl_store($key, '');
}
function mail_tpl_store(string $key, string $value): void
{
    if ($value === '') {
        q('DELETE FROM settings WHERE `key` = ?', ['mailtpl_' . $key]);
    } else {
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", ['mailtpl_' . $key, $value]);
    }
    setting('__reset');
}
/**
 * Celý text zprávy: úvod + povinná část + závěr (prázdné části se vynechají). $intro/$outro lze předat pro náhled neuloženého textu.
 */
function mail_tpl_text(string $key, array $vars, string $core, ?string $intro = null, ?string $outro = null): string
{
    $t = MAIL_TEMPLATES[$key];
    $saved = mail_tpl_get($key);
    $intro = mail_tpl_fill($intro ?? $saved['intro'], $vars);
    $outro = mail_tpl_fill($outro ?? $saved['outro'], $vars);
    $text = trim($intro) !== '' ? rtrim($intro) . (MAIL_TPL_JOIN[$key] ?? "\n\n") . $core : $core;
    return $text . (trim($outro) !== '' ? "\n\n" . trim($outro) : '') . $t[7];
}
/** Náhled s ukázkovými údaji. */
function mail_tpl_preview(string $key, ?string $intro = null, ?string $outro = null): string
{
    $t = MAIL_TEMPLATES[$key];
    return mail_tpl_text($key, $t[5], mail_tpl_fill($t[6], $t[5]), $intro, $outro);
}
