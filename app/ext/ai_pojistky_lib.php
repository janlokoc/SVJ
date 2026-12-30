<?php
declare(strict_types=1);

/*
 * Pojistky útraty za AI (rozhodnutí provozovatele 25. 12. 2026):
 *  - hlavní vypínač v konzoli (ai_off): AI se nevolá na žádném webu domu ani v partnerském portálu,
 *  - měsíční strop pro AI, kterou platí provozovatel (ai_op_cap v Kč; 0 = bez stropu): měsíční doporučení domům zdarma,
 *    bezplatné čtení papírů a dokladů (app/ext/ai_zdarma_lib.php), pomocník v partnerském portálu a návrhy legislativních novinek. E-mail v polovině a při dosažení,
 *  - denní počet otázek asistentovi na jednoho obyvatele.
 * AI placená z kreditu domu se do stropu nepočítá – tu omezuje zůstatek kreditu.
 */

/** Model pro AI, kterou domy dostávají zdarma: nejlevnější, bez ohledu na volbu domu. */
const AI_FREE_MODEL = 'claude-haiku-5-5';
/** Kolik otázek denně položí jeden obyvatel asistentovi s AI; potom asistent odpovídá bez AI z dokumentů domu. */
const ASSISTANT_RESIDENT_DAILY = 30;

/** Vypnul provozovatel AI v konzoli pro všechny weby? */
function ai_paused(): bool
{
    return platform_enabled() && pset('ai_off') === '1';
}

/** Měsíční strop v Kč pro AI placenou provozovatelem (0 = bez stropu). */
function ai_op_cap(): int
{
    return platform_enabled() ? pset_int('ai_op_cap', 0, 1000000) : 0;
}

/** Kolik Kč tento měsíc stála AI placená provozovatelem. */
function ai_op_spent(?string $ym = null): float
{
    return platform_enabled() ? (int) pset('ai_op_mczk_' . ($ym ?? date('Y-m'))) / 1000 : 0.0;
}

function ai_op_blocked(): bool
{
    $cap = ai_op_cap();
    return $cap > 0 && ai_op_spent() >= $cap;
}

/** Připočte cenu volání (tisíciny Kč) a při překročení poloviny nebo celého stropu pošle jeden e-mail. */
function ai_op_track($message): void
{
    if (!platform_enabled()) {
        return;
    }
    try {
        $n = max(0, (int) round(ai_message_cost_czk($message) * 1000));
        pq('INSERT INTO platform_settings (key, value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value = value + ?', ['ai_op_mczk_' . date('Y-m'), (string) $n, $n]);
        pset('__reset');
        ai_op_warn();
        !empty($GLOBALS['AI_FREE_READING']) && ai_free_track($n);
    } catch (Throwable $e) {
        error_log('SVJ web, strop AI: ' . $e->getMessage());
    }
}

function ai_op_warn(): void
{
    $cap = ai_op_cap();
    $spent = ai_op_spent();
    $level = match (true) {
        $cap <= 0 => 0,
        $spent >= $cap => 100,
        $spent * 2 >= $cap => 50,
        default => 0,
    };
    // Co už odešlo: „úroveň:strop“. Po změně stropu se upozorňuje znovu.
    $key = 'ai_op_warn_' . date('Y-m');
    [$sent, $sentCap] = array_map('intval', explode(':', pset($key) . ':0'));
    if ($level === 0 || ($sentCap === $cap && $sent >= $level)) {
        return;
    }
    pset_save($key, $level . ':' . $cap);
    $to = pset('contact_email');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    $sum = number_format($spent, 2, ',', "\u{a0}") . "\u{a0}Kč z\u{a0}" . $cap . "\u{a0}Kč";
    platform_mail($to, $level === 100 ? 'AI: měsíční strop je vyčerpaný' : 'AI: utracena polovina měsíčního stropu',
        "Dobrý den,\n\nAI, kterou platíte za službu (měsíční doporučení domům, bezplatné čtení papírů a dokladů, pomocník správcovských firem, legislativní novinky), stála tento měsíc " . $sum . ".\n\n"
        . ($level === 100 ? 'Do konce měsíce se už nevolá. AI, kterou si domy platí z kreditu, funguje dál.' : 'Po dosažení stropu se do konce měsíce přestane volat.')
        . "\nStrop změníte v konzoli → Provoz → Nastavení služby → AI: " . platform_url('/sprava/nastaveni#ai-pojistky') . "\n");
}

/** Proč AI placená provozovatelem teď neběží, nebo null. */
function ai_op_error(): ?string
{
    return match (true) {
        ai_paused() => 'AI je teď vypnutá provozovatelem služby.',
        ai_op_blocked() => 'AI zdarma je pro tento měsíc vyčerpaná. Obnoví se prvního dne příštího měsíce.',
        default => null,
    };
}

/** Spustí $fn s daným modelem (volání i výpočet ceny berou model z ai_settings()). */
function ai_with_model(string $model, callable $fn): mixed
{
    $old = $GLOBALS['AI_MODEL_FORCE'] ?? null;
    $GLOBALS['AI_MODEL_FORCE'] = $model;
    try {
        return $fn();
    } finally {
        if ($old === null) {
            unset($GLOBALS['AI_MODEL_FORCE']);
        } else {
            $GLOBALS['AI_MODEL_FORCE'] = $old;
        }
    }
}

/**
 * Spustí $fn tak, že AI uvnitř platí provozovatel: nejlevnější model, bez kreditu a použití domu, jen do měsíčního stropu.
 * Stačí pro každé volání, které se ptá ai_quota_error() a účtuje přes ai_count_use() (např. aif_call).
 */
function ai_operator_pays(callable $fn): mixed
{
    $GLOBALS['AI_OPERATOR_PAYS'] = true;
    try {
        return ai_with_model(AI_FREE_MODEL, $fn);
    } finally {
        unset($GLOBALS['AI_OPERATOR_PAYS']);
    }
}

/** Kolik otázek dnes uživatel položil asistentovi s AI (jeden záznam na osobu: „datum:počet“). */
function assistant_asked_today(array $u): int
{
    [$day, $n] = explode(':', setting('ai_ask_' . (int) $u['id']) . ':0');
    return $day === date('Y-m-d') ? (int) $n : 0;
}
/** Vyčerpal obyvatel dnešní otázky? Správců se netýká, ukázky také ne. */
function assistant_day_reached(?array $u = null): bool
{
    $u ??= user();
    return $u && !ai_demo() && ($u['role'] ?? '') !== 'admin' && assistant_asked_today($u) >= ASSISTANT_RESIDENT_DAILY;
}
function assistant_day_count(?array $u = null): void
{
    $u ??= user();
    if (!$u || ai_demo() || ($u['role'] ?? '') === 'admin') {
        return;
    }
    $v = date('Y-m-d') . ':' . (assistant_asked_today($u) + 1);
    q('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = ?', ['ai_ask_' . (int) $u['id'], $v, $v]);
    setting('__reset');
}
