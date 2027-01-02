<?php
declare(strict_types=1);

/*
 * Stránka, na které ještě nic není (rozhodnutí provozovatele 2. 1. 2027): místo prázdné tabulky řekne, co tu bude a k čemu to je,
 * ukáže náznak několika řádků s označením „Příklad“ a nabídne jediný první krok. Hledání, filtry, hlavičku tabulky a nulové součty
 * v tu chvíli šablona nevykresluje. Po prvním záznamu platí běžná stránka.
 * Jen pro seznam, který je prázdný celý; když nic neodpovídá hledání nebo filtru, zůstává krátká věta (třída empty).
 */

/** Smí člověk udělat první krok $href? Obyvatel a kontrolní komise ne, účetní jen na svých stránkách, po skončení zkoušky funkce nikdo. */
function empty_can_add(string $href): bool
{
    return $href !== '' && empty($GLOBALS['PLAN_READONLY']) && (is_admin() || (function_exists('is_accountant') && is_accountant() && accountant_link_ok(user(), url($href))));
}
/**
 * $o: icon, title, text, rows = stavy v příkladu (slova, která ponese skutečný seznam; názvy a čísla jsou jen čárky, aby si je nikdo nespletl se svými údaji),
 *     href + label = první krok; kdo přidávat nesmí, tlačítko nemá a dostane větu 'wait',
 *     plus = true: krok je i pod tlačítkem + na telefonu, kde se přidává jen tam (tlačítko se tam skryje a nahradí ho věta); false: krok vede na průvodce, tlačítko zůstává i na telefonu,
 *     can = smí krok udělat i obyvatel (vlastní inzerát, zpráva vlastníkovi bytu); jinak rozhoduje empty_can_add(),
 *     more = HTML odkazů na další cesty (vidí je i kontrolní komise), sbalené pod příkladem.
 */
function empty_state(array $o): string
{
    $o += ['icon' => 'doc', 'rows' => [], 'href' => '', 'label' => '', 'wait' => '', 'plus' => true, 'more' => '', 'can' => null];
    $can = $o['can'] ?? empty_can_add($o['href']);
    $html = '<section class="empty-state" aria-labelledby="empty-h"><span class="empty-ico">' . icon($o['icon']) . '</span><h2 id="empty-h">' . e($o['title']) . '</h2><p class="empty-text">' . e($o['text']) . '</p>';
    if ($can) {
        $html .= '<p class="' . ($o['plus'] ? 'empty-new' : 'empty-go') . '"><a class="btn" href="' . url($o['href']) . '">' . ($o['plus'] ? '+ ' : '') . e($o['label']) . '</a></p>';
        $html .= $o['plus'] ? '<p class="empty-plus">Začněte tlačítkem <span class="empty-plus-ico">' . icon('plus') . '<span class="sr-only">plus</span></span> dole.</p>' : '';
    } elseif ($o['wait'] !== '') {
        $html .= '<p class="empty-wait">' . e($o['wait']) . '</p>';
    }
    if ($o['rows']) {
        $html .= '<div class="empty-sample" aria-hidden="true"><p>Příklad</p>';
        foreach ($o['rows'] as $state) {
            $html .= '<div class="empty-row"><span class="empty-row-ico">' . icon($o['icon']) . '</span><i></i><span class="empty-row-state">' . e($state) . '</span><i></i></div>';
        }
        $html .= '</div>';
    }
    if (trim($o['more']) !== '') {
        $html .= '<details class="empty-more"><summary>Další možnosti</summary><p class="actions">' . $o['more'] . '</p></details>';
    }
    return $html . '</section>';
}

/** Evidence se společnou šablonou (admin/crud_list, crud_defs()): adresa => prázdný stav. 'first' = první krok, když jím není nový záznam. */
const EMPTY_CRUD = [
    'revize' => ['icon' => 'wrench', 'title' => 'Tady ohlídáte revize domu', 'text' => 'Výtah, plyn, elektřina i hasicí přístroje. Web připomene každý termín 30 dní předem.',
        'rows' => ['V pořádku', 'Blíží se', 'Po termínu'], 'first' => ['/admin/revize/katalog', 'Vybrat revize pro Váš dům']],
    'klice' => ['icon' => 'key', 'title' => 'Tady najdete, kdo má který klíč', 'text' => 'U každého klíče a čipu uvidíte, komu jste ho vydali a zda ho vrátil.', 'rows' => ['Vydáno', 'Vydáno', 'Vráceno'], 'label' => 'Zapsat první klíč'],
    'ukoly' => ['icon' => 'check', 'title' => 'Tady budou úkoly výboru', 'text' => 'Co se rozhodlo, kdo to zařídí a do kdy.', 'rows' => ['Do pátku', 'Po termínu', 'Hotovo'], 'label' => 'Zapsat první úkol'],
    'dodavatele' => ['icon' => 'phone', 'title' => 'Tady budou firmy, které pro dům pracují', 'text' => 'Telefon na výtaháře nebo instalatéra budete mít hned po ruce. Firmě pak můžete přidělit nahlášenou závadu.',
        'rows' => ['Výtahy', 'Instalatér', 'Úklid'], 'label' => 'Přidat prvního dodavatele'],
    'odecty' => ['icon' => 'drop', 'title' => 'Tady budou stavy měřidel', 'text' => 'Voda a teplo ze všech bytů na jednom místě. Stavy pošle odečtová firma, obyvatelé je zapíšou sami, nebo je doplníte Vy.',
        'rows' => ['Studená voda', 'Teplá voda', 'Teplo'], 'first' => ['/admin/odecty/dalkove', 'Nastavit příjem odečtů']],
];
/** Prázdný stav evidence $slug; evidence, která tu vlastní text nemá, dostane obecný z crud_defs(). */
function empty_crud(string $slug, array $def, string $more = ''): string
{
    $o = (EMPTY_CRUD[$slug] ?? []) + ['title' => 'Zatím tu nic není', 'text' => $def['lead'], 'wait' => 'Záznamy sem přidává výbor.'];
    [$href, $label] = $o['first'] ?? ["/admin/$slug/novy", $o['label'] ?? 'Přidat ' . $def['one']];
    if (isset($o['first']) && empty_can_add($href)) {   // ruční záznam: na počítači mezi dalšími možnostmi, na telefonu pod tlačítkem +
        $more = '<a class="btn btn-ghost empty-new" href="' . url("/admin/$slug/novy") . '">Přidat ' . e($def['one']) . ' ručně</a>' . $more;
    }
    return empty_state(['href' => $href, 'label' => $label, 'plus' => !isset($o['first']), 'more' => $more] + $o);
}
