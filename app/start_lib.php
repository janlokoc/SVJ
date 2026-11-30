<?php
declare(strict_types=1);

/*
 * Spuštění webu (11/2026): jedna lineární cesta od založení po oznámení sousedům, místo plného přehledu a průvodce se
 * 14 kroky. Na začátku otázka „Odkud začínáte?“ (starý web/export, nebo od nuly), pak 5 kroků: Dům → Obsah → Lidé →
 * Kontrola → Spustit. Hotovo pozná web sám a řekne konkrétně co (žádné ruční odškrtávání). Dokud web není spuštěný,
 * přehled administrace ukazuje tuto cestu; volitelné věci (logo, dvoufázové ověření, druhý správce…) přijdou až potom.
 */

const START_PHASES = ['dum' => 'Dům', 'obsah' => 'Obsah', 'lide' => 'Lidé', 'kontrola' => 'Kontrola', 'spustit' => 'Spustit'];
const START_FROM = ['prevod' => 'Máme starý web nebo export od správce', 'nula' => 'Začínáme od nuly'];

/** Je web spuštěný (oznámený sousedům)? Starší weby, které už rozeslaly e-mail nebo průvodce skryly, se berou jako spuštěné. */
function start_launched(): bool
{
    return setting('launched_at') !== '' || (int) val('SELECT COUNT(*) FROM mailings') > 0 || setting('onb_hidden') === '1';
}
/** Odkud správce začíná: 'prevod', 'nula', nebo '' (ještě neodpověděl). */
function start_from(): string
{
    $v = setting('start_from');
    return isset(START_FROM[$v]) ? $v : '';
}
function start_setting(string $key, string $value): void
{
    q('DELETE FROM settings WHERE `key` = ?', [$key]);
    if ($value !== '') {
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
    }
    setting('__reset');
}

/**
 * Kroky cesty: klíč => [fáze, název, k čemu, odkaz, text tlačítka, hotovo?, co je hotové (konkrétně), co nesedí ('' = nic), povinné?].
 * Volitelné kroky (povinné = false) jdou přeskočit a spuštění nebrání.
 */
function start_steps(): array
{
    $n = fn(string $sql, array $p = []) => (int) val($sql, $p);
    $from = start_from();
    $units = $n('SELECT COUNT(*) FROM units');
    $sharesSum = array_sum(array_map(fn($s) => share_value((string) $s), array_column(all('SELECT share FROM units'), 'share')));
    $sharesPct = round($sharesSum * 100, 1);
    $contacts = $n('SELECT COUNT(*) FROM contacts');
    $havarie = $n("SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'");
    $docs = $n('SELECT COUNT(*) FROM documents');
    $ownPost = $n("SELECT COUNT(*) FROM posts WHERE title <> 'Vítejte na novém webu'");
    $people = $n("SELECT COUNT(*) FROM users WHERE active = 1 AND role <> 'admin'");
    $loggedIn = $n("SELECT COUNT(*) FROM users WHERE active = 1 AND role <> 'admin' AND last_login_at IS NOT NULL AND last_login_at <> ''");
    $pending = function_exists('join_pending_count') ? join_pending_count() : 0;
    $imported = false;
    if (function_exists('api_ready')) {
        api_ready();
        $imported = $n('SELECT COUNT(*) FROM api_refs') > 0;
    }
    $plural = fn(int $c, string $one, string $few, string $many) => $c . ' ' . ($c === 1 ? $one : ($c >= 2 && $c <= 4 ? $few : $many));
    $steps = [];
    if ($from === 'prevod') {
        $steps['prevod'] = ['dum', 'Převod ze starého webu', 'AI asistent přenese aktuality, dokumenty, kontakty, termíny a jednotky ze starého webu nebo z exportu správce. Zdarma, za pár minut; obyvatelům se nic neposílá.',
            '/admin/prevod', 'Převést starý web', $imported, $imported ? 'Převedeno – zkontrolujte, co v dalších krocích chybí.' : '', '', true];
    }
    $steps['udaje'] = ['dum', 'Údaje společenství', 'Celý název, adresa a IČO – ukazují se v patičce webu a v kontaktech.',
        '/admin/nastaveni', 'Doplnit údaje', setting('address') !== '' && setting('ico') !== '', trim(setting('address') . (setting('ico') !== '' ? ' · IČO ' . setting('ico') : '')), '', true];
    $steps['jednotky'] = ['dum', 'Jednotky a podíly', 'Seznam bytů a nebytových prostor s vlastníky a podíly – naráz z výpisu z katastru. Bez nich nejde přiřadit obyvatele k bytům ani hlasovat podle podílů.',
        '/admin/jednotky/import', 'Import z katastru', $units > 0,
        $units ? $plural($units, 'jednotka', 'jednotky', 'jednotek') . ($sharesSum > 0 ? ', podíly dávají ' . str_replace('.', ',', (string) $sharesPct) . ' %' : '') : '',
        $units && abs($sharesPct - 100) > 0.5 ? 'Součet podílů není 100 % (' . str_replace('.', ',', (string) $sharesPct) . ' %) – zkontrolujte jednotky.' : '', true];
    $steps['kontakty'] = ['dum', 'Kontakty a havarijní čísla', 'Na koho se obrátit: výbor, správce, havarijní služba. Nejčastější důvod, proč sousedé web otevřou.',
        '/admin/kontakty', 'Přidat kontakty', $contacts > 0, $contacts ? $plural($contacts, 'kontakt', 'kontakty', 'kontaktů') . ($havarie ? ', z toho havarijní ' . $havarie : '') : '',
        $contacts && !$havarie ? 'Chybí havarijní čísla (voda, plyn, výtah).' : '', true];
    $steps['dokumenty'] = ['obsah', 'Základní dokumenty', 'Stanovy, domovní řád a poslední zápis ze shromáždění. Více souborů nahrajete najednou.',
        '/admin/dokumenty/hromadne', 'Nahrát dokumenty', $docs > 0, $docs ? $plural($docs, 'dokument', 'dokumenty', 'dokumentů') : '', '', true];
    $steps['aktualita'] = ['obsah', 'Uvítací aktualita', 'Pár vět sousedům: k čemu web je a co na něm najdou. Uvítací text z registrace stačí upravit.',
        '/admin/aktuality', 'Upravit uvítání', $ownPost > 0 || setting('start_welcome_ok') === '1', $ownPost ? $plural($ownPost, 'aktualita', 'aktuality', 'aktualit') : (setting('start_welcome_ok') === '1' ? 'Uvítací text ponechán' : ''), '', false];
    $steps['lide'] = ['lide', 'Pozvat obyvatele', 'Z tabulky (každý dostane e-mail a heslo si zvolí sám), nebo odkazem s QR kódem do vchodu – sousedé se přihlásí sami a Vy jen schválíte.',
        '/admin/uzivatele', 'Pozvat obyvatele', $people > 0 || $pending > 0,
        $people || $pending ? trim(($people ? $plural($people, 'pozvaný obyvatel', 'pozvaní obyvatelé', 'pozvaných obyvatel') . ', přihlášeno ' . $loggedIn : '') . ($pending ? ($people ? ' · ' : '') . 'čeká na schválení ' . $pending : '')) : '', '', true];
    $steps['email'] = ['kontrola', 'Potvrzený e-mail', 'Dokud nepotvrdíte e-mail z registrace, web vidíte jen Vy – sousedé uvidí „Web se připravuje“.',
        '/admin', 'Poslat odkaz znovu', setting('verify_pending') === '', setting('verify_pending') === '' ? 'Potvrzeno – web je veřejný' : '', '', true];
    $steps['nahled'] = ['kontrola', 'Náhled očima souseda', 'Projděte si úvodní stránku tak, jak ji uvidí obyvatelé, než jim web oznámíte.',
        '/admin/start/nahled', 'Zobrazit web', setting('start_preview') !== '', setting('start_preview') !== '' ? 'Prohlédnuto ' . cz_date(substr(setting('start_preview'), 0, 10)) : '', '', false];
    $steps['spustit'] = ['spustit', 'Oznámit web sousedům', 'Jeden e-mail všem s adresou webu (připravený text upravíte) a plakát s QR kódem do vchodu. Tím je web spuštěný.',
        '/admin/zpravy/nova?spusteni=1', 'Napsat oznámení', start_launched(), start_launched() ? 'Spuštěno' . (setting('launched_at') !== '' ? ' ' . cz_date(substr(setting('launched_at'), 0, 10)) : '') : '', '', true];
    $out = [];
    foreach ($steps as $key => [$phase, $title, $why, $href, $label, $done, $summary, $problem, $required]) {
        $skipped = !$required && setting('start_skip_' . $key) === '1';
        $out[$key] = compact('key', 'phase', 'title', 'why', 'href', 'label', 'summary', 'problem', 'required') + ['done' => (bool) $done || $skipped, 'skipped' => $skipped && !$done];
    }
    return $out;
}
/** Souhrn: fáze s kroky, aktuální fáze (první nehotová), čísla pro „Krok X z 5“. */
function start_summary(): array
{
    $steps = start_steps();
    $phases = [];
    foreach (START_PHASES as $p => $label) {
        $in = array_filter($steps, fn($s) => $s['phase'] === $p);
        $phases[$p] = ['key' => $p, 'label' => $label, 'steps' => $in, 'done' => !array_filter($in, fn($s) => !$s['done'])];
    }
    $current = array_key_first(array_filter($phases, fn($ph) => !$ph['done'])) ?? 'spustit';
    // Spustit až po potvrzeném e-mailu a povinných krocích; jinak tlačítko vysvětlí, co chybí.
    $blocking = array_values(array_filter($steps, fn($s) => $s['required'] && !$s['done'] && $s['key'] !== 'spustit'));
    return ['steps' => $steps, 'phases' => $phases, 'current' => $current, 'index' => array_search($current, array_keys(START_PHASES), true) + 1,
        'total' => count(START_PHASES), 'from' => start_from(), 'launched' => start_launched(), 'blocking' => $blocking];
}
/** Krok, na kterém správce právě je (lišta „Spuštění webu“ na obrazovkách, kam krok vede), nebo null. */
function start_active_step(): ?array
{
    $key = (string) ($_SESSION['start_step'] ?? '');
    if ($key === '' || start_launched()) {
        return null;
    }
    $steps = start_steps();
    return $steps[$key] ?? null;
}
