<?php
declare(strict_types=1);

/*
 * Revize domu pro vlastníky (12/2026, část návrhu 36): přihlášený obyvatel vidí, které revize dům hlídá,
 * kdy proběhly naposledy a kdy je další termín. Zapíná výbor (Administrace → Revize a údržba → Profil domu);
 * výchozí stav je vypnuto. Obyvatel nevidí dodavatele, poznámky, protokoly ani nálezy – jen název a data.
 */

const REVDOM_SOON_DAYS = 30;

$GLOBALS['EXT_RESIDENT_NAV']['/revize-domu'] = ['Revize domu', fn() => revdom_on()];

/** Vidí obyvatelé přehled revizí? (Zapnul výbor a dům má revize v edici.) */
function revdom_on(): bool
{
    return setting('revize_public', '0') === '1' && (!function_exists('plan_has') || plan_has('revize'));
}
function revdom_save(bool $on): void
{
    q("INSERT INTO settings (`key`, value) VALUES ('revize_public', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$on ? '1' : '0']);
    setting('__reset');
}
/** Řádky pro obyvatele: ['title', 'last', 'next', 'state'] – state: ok | soon | late | none (bez termínu). */
function revdom_rows(?string $today = null): array
{
    $today ??= date('Y-m-d');
    $soon = date('Y-m-d', strtotime($today . ' +' . REVDOM_SOON_DAYS . ' days'));
    $out = [];
    foreach (all('SELECT title, last_date, next_date FROM maintenance ORDER BY title') as $m) {
        $next = substr((string) $m['next_date'], 0, 10);
        $out[] = ['title' => (string) $m['title'], 'last' => substr((string) $m['last_date'], 0, 10), 'next' => $next,
            'state' => $next === '' ? 'none' : ($next < $today ? 'late' : ($next <= $soon ? 'soon' : 'ok'))];
    }
    return $out;
}
