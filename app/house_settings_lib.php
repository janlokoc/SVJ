<?php
declare(strict_types=1);

/*
 * Nastavení webu domu (/admin/nastaveni) po záložkách (12/2026, dřív jedna dlouhá stránka s jedním formulářem).
 * Stejný vzor jako konzole provozovatele (app/console_settings_lib.php): záložky nahoře, každá část je vlastní formulář
 * s tlačítkem Uložit a server uloží a zkontroluje jen klíče té části. Zaškrtávátko v jiné části se tak nemůže omylem
 * vypnout (chybělo by v odeslaném formuláři) a chyba v jedné části neblokuje uložení jiné.
 *
 * Klíče a kontroly jsou stejné jako dřív. POST bez části (nebo celý dřívější formulář ze staré otevřené stránky)
 * uloží všechny části jako dřív.
 */

/** Klíče tabulky settings, které stránka ukládá (bez AI, loga a menu – ty mají vlastní pravidla níže). */
const SETTING_KEYS = ['site_name', 'site_title', 'site_accent', 'site_tagline', 'site_full', 'site_unit_prefix', 'site_entrances', 'site_look', 'site_style', 'site_lang', 'site_url', 'intro', 'address', 'ico', 'account', 'forum_note', 'webmaster_email', 'powered_hide', 'mail_from', 'mail_from_name', 'mail_reply_to',
    'mail_tracking', 'invite_enabled', 'invite_by_tenants', 'invite_kind', 'invite_max', 'invite_days', 'quorum_percent', 'privacy_text', 'site_glass', 'site_festive', 'meeting_negative', 'meeting_negative_ref'];
const BOOL_SETTINGS = ['powered_hide', 'mail_tracking', 'invite_enabled', 'invite_by_tenants', 'site_glass', 'site_festive', 'meeting_negative'];
/** Zaškrtávátka části Umělá inteligence (ukládají se jen tam, kde je AI na serveru k dispozici). */
const AI_SETTING_CHECKS = ['ai_enabled', 'ai_residents', 'ai_house_context', 'ai_assistant_data', 'ai_docread'];

/**
 * Část: klíč (= kotva #id) => [záložka, název části, co v ní je (pro hledání), klíče SETTING_KEYS].
 * Pořadí = pořadí na stránce. Logo patří k části „vzhled“, menu (FEATURES, moduly) k „menu“, volby AI k „ai“.
 */
const HOUSE_SETTINGS_PARTS = [
    'nazev' => ['dum', 'Název společenství', 'Jak se dům jmenuje na webu, v e-mailech a v patičce.',
        ['site_name', 'site_title', 'site_accent', 'site_full', 'site_tagline']],
    'udaje' => ['dum', 'Údaje o domě a texty webu', 'Adresa webu a domu, IČ, číslo účtu, úvodní texty a e-mail správce webu.',
        ['site_url', 'intro', 'address', 'ico', 'account', 'forum_note', 'webmaster_email', 'powered_hide']],
    'jednotky' => ['dum', 'Značení jednotek', 'Číslo před označením jednotky a vchody domu.', ['site_unit_prefix', 'site_entrances']],
    'vzhled' => ['vzhled', 'Vzhled webu', 'Šablona, barvy, styl, logo a jazyk webu.', ['site_style', 'site_look', 'site_glass', 'site_festive', 'site_lang']],
    'menu' => ['obyvatele', 'Menu – co se na webu zobrazuje', 'Které části webu obyvatelé a výbor uvidí.', []],
    'pozvanky' => ['obyvatele', 'Pozvánky členů domácnosti', 'Kdo smí zvát další členy domácnosti, kolik účtů na jednotku a platnost pozvánky.',
        ['invite_enabled', 'invite_by_tenants', 'invite_kind', 'invite_max', 'invite_days']],
    'emaily' => ['emaily', 'Rozesílání e-mailů', 'Odesílatel, adresa pro odpovědi a evidence otevření zpráv.',
        ['mail_from', 'mail_from_name', 'mail_reply_to', 'mail_tracking']],
    'shromazdeni' => ['shromazdeni', 'Shromáždění', 'Usnášeníschopnost a negativní hlasování v sále.', ['quorum_percent', 'meeting_negative', 'meeting_negative_ref']],
    'ai' => ['ai', 'Umělá inteligence', 'Zapnutí AI, co smí používat obyvatelé, model a měsíční limit.', []],
    'gdpr' => ['gdpr', 'Ochrana osobních údajů', 'Text stránky Ochrana osobních údajů.', ['privacy_text']],
];

/** Záložky: klíč => název. „ai“ jen s AI na serveru, „uloziste“ jen u webu na službě (house_settings_tabs()). */
const HOUSE_SETTINGS_TABS = ['dum' => 'Dům', 'vzhled' => 'Vzhled', 'obyvatele' => 'Obyvatelé a menu', 'emaily' => 'E-maily',
    'shromazdeni' => 'Shromáždění', 'ai' => 'Umělá inteligence', 'gdpr' => 'Ochrana údajů', 'uloziste' => 'Úložiště'];

/** Záložky, které má tento web (bez AI se část Umělá inteligence nenabízí, úložiště jen u webu na službě). */
function house_settings_tabs(): array
{
    $tabs = HOUSE_SETTINGS_TABS;
    if (!ai_configured()) {
        unset($tabs['ai']);
    }
    if (!plan_managed()) {
        unset($tabs['uloziste']);
    }
    return $tabs;
}

/** Části, které jde na tomto webu uložit. */
function house_settings_parts(): array
{
    $parts = HOUSE_SETTINGS_PARTS;
    if (!ai_configured()) {
        unset($parts['ai']);   // volba se ukládá jen tam, kde je pomocník na serveru k dispozici – jinak by se omylem vypnul
    }
    return $parts;
}

/**
 * Otevřená záložka podle adresy ?cast= (záložka nebo část, např. ?cast=vzhled, ?cast=emaily, ?cast=ai-model).
 * Kotva (#vzhled) funguje taky – tu řeší assets/app.js. Neznámá hodnota = ''.
 */
function house_settings_open(string $cast): string
{
    if (isset(house_settings_tabs()[$cast]) || isset(house_settings_parts()[$cast])) {
        return $cast;
    }
    return $cast === 'ai-model' && ai_configured() ? 'ai-model' : '';
}

/** Řada záložek (bez JavaScriptu odkazy na části pod sebou). Stejné prvky a skript jako konzole (data-set-tabs). */
function house_set_tabs(string $open = ''): string
{
    $h = '<nav class="admin-tabs set-tabs" data-set-tabs aria-label="Části nastavení"' . ($open !== '' ? ' data-set-open="' . e($open) . '"' : '') . '>';
    foreach (house_settings_tabs() as $k => $label) {
        $h .= '<a href="#' . e($k) . '" data-set-tab="' . e($k) . '">' . e($label) . '</a>';
    }
    return $h . '</nav>';
}

/** Začátek formuláře části: karta s nadpisem a skrytou částí (sekce). */
function house_set_form_open(string $part, bool $files = false): string
{
    [$tab, $name, $desc] = HOUSE_SETTINGS_PARTS[$part];
    return '<form method="post"' . ($files ? ' enctype="multipart/form-data"' : '') . ' class="card form set-part" data-group="' . e($tab) . '" id="' . e($part) . '" data-find="' . e($desc) . '">'
        . csrf_field() . '<input type="hidden" name="sekce" value="' . e($part) . '"><h2>' . e($name) . '</h2>';
}

/** Konec formuláře části: tlačítko Uložit jen pro tuto část a po uložení poznámka „Uloženo“. */
function house_set_form_close(string $part, string $saved = ''): string
{
    $name = HOUSE_SETTINGS_PARTS[$part][1];
    return '<div class="actions set-save"><button class="btn" type="submit" aria-label="Uložit – ' . e($name) . '">Uložit</button>'
        . ($saved === $part ? '<span class="saved-note">Uloženo</span>' : '')
        . '<small class="muted">Uloží jen část „' . e($name) . '“.</small></div></form>';
}

/**
 * Uloží jednu část (klíč HOUSE_SETTINGS_PARTS) nebo – bez části – všechny jako dřívější jeden formulář.
 * Mění jen klíče ukládané části; ostatní nastavení zůstávají, jak jsou uložená.
 * Vrací ['errors' => [text…] (nic se neuložilo), 'notes' => [text…] (uloženo, ale něco jsme nezapnuli), 'label' => název].
 */
function house_settings_save(array $post, array $files, ?string $part): array
{
    $all = house_settings_parts();
    if ($part !== null && !isset($all[$part])) {
        return ['errors' => ['Neznámá část nastavení – nic se neuložilo.'], 'notes' => [], 'label' => 'Nastavení'];
    }
    $parts = $part === null ? $all : [$part => $all[$part]];
    $label = $part === null ? 'Nastavení webu' : $all[$part][1];
    $p = fn(string $k): string => isset($post[$k]) && is_string($post[$k]) ? trim($post[$k]) : '';
    $keys = [];
    foreach ($parts as [, , , $pk]) {
        $keys = array_merge($keys, $pk);
    }
    $has = fn(string $k): bool => in_array($k, $keys, true);
    // Kontroly – jen u polí ukládané části (texty hlášení beze změny).
    if ($has('site_url') && $p('site_url') !== '' && !preg_match('~^https?://[A-Za-z0-9.\-]+(:\d+)?(/[^\s]*)?$~', $p('site_url'))) {
        return ['errors' => ['Adresa webu musí začínat https:// (např. https://www.vase-svj.cz). Nastavení nebylo uloženo.'], 'notes' => [], 'label' => $label];
    }
    if ($has('mail_from') && $p('mail_from') !== '' && !filter_var($p('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return ['errors' => ['Adresa odesílatele e-mailů nemá správný tvar. Nastavení nebylo uloženo.'], 'notes' => [], 'label' => $label];
    }
    if ($has('mail_reply_to') && $p('mail_reply_to') !== '' && !filter_var($p('mail_reply_to'), FILTER_VALIDATE_EMAIL)) {
        return ['errors' => ['Adresa pro odpovědi na e-maily nemá správný tvar. Nastavení nebylo uloženo.'], 'notes' => [], 'label' => $label];
    }
    if ($has('site_name') && ($p('site_name') === '' || $p('site_title') === '')) {
        return ['errors' => ['Název společenství a krátký název na web nesmí být prázdné. Nastavení nebylo uloženo.'], 'notes' => [], 'label' => $label];
    }
    $save = fn(string $k, string $v) => q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $v]);
    // Logo (část Vzhled): obrázek PNG nebo JPG; staré se při výměně smaže.
    if (isset($parts['vzhled'])) {
        if (plan_managed() && !plan_has('sablony')) {
            // Edice Zdarma: bez vlastního loga (případné dřívější logo zůstává uložené a vrátí se s edicí Standard).
        } elseif (($files['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $ext = strtolower(pathinfo((string) $files['logo']['name'], PATHINFO_EXTENSION));
            $up = in_array($ext, ['png', 'jpg', 'jpeg'], true) && (int) $files['logo']['size'] <= 1048576 ? store_upload($files['logo']) : 'Logo musí být obrázek PNG nebo JPG do 1 MB.';
            if (is_string($up)) {
                return ['errors' => [$up . ' Nastavení nebylo uloženo.'], 'notes' => [], 'label' => $label];
            }
            if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', setting('logo'))) {
                @unlink(UPLOAD_DIR . '/' . setting('logo'));
            }
            $save('logo', $up[0]);
        } elseif (isset($post['logo_remove']) && preg_match('/^[a-f0-9]{32}\.[a-z]+$/', setting('logo'))) {
            @unlink(UPLOAD_DIR . '/' . setting('logo'));
            $save('logo', '');
        }
    }
    $notes = [];
    foreach ($keys as $k) {
        $v = in_array($k, BOOL_SETTINGS, true) ? (isset($post[$k]) ? '1' : '0') : $p($k);
        if ($k === 'site_style' && !isset(STYLES[$v])) {
            $v = 'klasik';
        }
        if ($k === 'site_look' && !isset(LOOKS[$v])) {
            $v = 'les';
        }
        // Prémiovou šablonu a barvu jde uložit jen v Premium nebo při běžící zkoušce – dřív šla „vybrat do zásoby“
        // a správce nevěděl, že web vypadá jinak, než zvolil (11/2026).
        if (plan_managed() && !plan_has('vzhledy-plus') && (($k === 'site_style' && in_array($v, PREMIUM_STYLES, true)) || ($k === 'site_look' && in_array($v, PREMIUM_LOOKS, true)))) {
            $v = $k === 'site_style' ? site_style_used() : site_look_used();
        }
        if ($k === 'quorum_percent') {
            $v = (string) max(50, min(99, (int) $v));   // stanovy hranici smí zvýšit, ne snížit (§ 1206 odst. 2 OZ)
        }
        if ($k === 'meeting_negative_ref') {
            $v = mb_substr(trim($v), 0, 200);
        }
        if ($k === 'meeting_negative' && $v === '1' && $p('meeting_negative_ref') === '') {
            $v = '0';   // negativní hlasování jen s odkazem na článek stanov
            $notes[] = 'Negativní hlasování („kdo se nepřihlásí, je pro“) jsme nezapnuli – doplňte článek stanov, který ho připouští.';
        }
        if ($k === 'site_lang' && !isset(LANGS[$v])) {
            $v = 'cs';
        }
        $save($k, $v);
    }
    if (isset($parts['ai'])) {
        foreach (AI_SETTING_CHECKS as $aiKey) {
            $save($aiKey, isset($post[$aiKey]) ? '1' : '0');
        }
        if (plan_has('jazyky')) {
            $save('ai_translate', isset($post['ai_translate']) ? '1' : '0');
        }
        if (platform_enabled() && ctype_digit($p('ai_resident_cap'))) {
            $save('ai_resident_cap', (string) min(100000, (int) $p('ai_resident_cap')));
        }
        if (platform_enabled() && isset(AI_MODELS[$p('ai_model')]) && $p('ai_model') !== setting('ai_model')) {
            $save('ai_model', $p('ai_model'));   // model AI pro tento dům – podle něj se účtuje kredit
            audit('settings_saved', 'Model AI: ' . AI_MODELS[$p('ai_model')][0]);
        }
    }
    if (isset($parts['menu'])) {
        // Menu: zaškrtnuté části se zobrazují, ostatní se schovají.
        $shown = array_map('strval', (array) ($post['features'] ?? []));
        $save('hidden_features', implode(',', array_values(array_diff(array_keys(FEATURES), $shown))));
        ext_menu_save(array_map('strval', (array) ($post['ext_menu'] ?? [])));   // části z modulů (např. Inzeráty)
    }
    setting('__reset');
    if ($has('intro') && function_exists('aif_tr_queue')) {
        aif_tr_queue('intro', 0);   // AI blok F: úvodní text se přeloží, jen když se změnil
    }
    return ['errors' => [], 'notes' => $notes, 'label' => $label];
}

/**
 * Část, kterou POST ukládá: skryté pole „sekce“ z formuláře části. Celý dřívější formulář (stránka otevřená před změnou,
 * se všemi poli včetně zaškrtávátek) = null, uloží se vše jako dřív. Bez části a bez celého formuláře = '' (neznámá část).
 */
function house_settings_post_part(array $post): ?string
{
    if (isset($post['site_name'], $post['privacy_text'], $post['mail_from'], $post['quorum_percent'])) {
        return null;
    }
    return isset($post['sekce']) && is_string($post['sekce']) ? $post['sekce'] : '';
}
