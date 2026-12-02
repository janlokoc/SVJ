<?php
declare(strict_types=1);

/*
 * Podklady k tisku na shromáždění (/admin/terminy/{id}/podklady): jeden dokument se vším, co je potřeba mít na místě
 * na papíře – prezenční listina k podpisům, hlasovací karty jednotek (vlastník je zvedá při hlasování; na kartě je
 * jednotka, vlastník a váha hlasu), sčítací archy k jednotlivým návrhům, hlasovací lístky pro písemné hlasování,
 * prázdné plné moci a program. Každá část začíná na nové stránce; co tisknout, si správce vybere.
 */
const MEETING_PACK_PARTS = [
    'listina' => ['Prezenční listina k podpisům', true],
    'karty' => ['Hlasovací karty jednotek (2 na stránku, rozstřihnout)', true],
    'archy' => ['Sčítací archy k návrhům (pro skrutátory)', true],
    'listky' => ['Hlasovací lístky jednotek (písemné hlasování, 2 na stránku, rozstřihnout)', false],
    'plne-moci' => ['Prázdné plné moci', true],
    'program' => ['Program shromáždění (k vyvěšení a rozdání)', true],
];

/** Nejvýš tolik návrhů se vejde na hlasovací lístek o velikosti půl A4; při více návrzích je lístek na celou stránku. */
const MEETING_PACK_HALF_MAX = 8;

/** Vybrané části z dotazu; bez výběru výchozí sada. */
function meeting_pack_parts(array $query): array
{
    if (!isset($query['cast'])) {
        return array_keys(array_filter(MEETING_PACK_PARTS, fn($p) => $p[1]));
    }
    return array_values(array_intersect(array_keys(MEETING_PACK_PARTS), array_map('strval', (array) $query['cast'])));
}

/**
 * Návrhy k hlasování pro archy a lístky: založené v Prezenci na místě; když žádné nejsou, hlasované body programu.
 * Vrací [[text, většina (popis)], …].
 */
function meeting_pack_motions(array $ev): array
{
    $out = [];
    foreach (all('SELECT title, majority FROM meeting_motions WHERE event_id = ? ORDER BY sort, id', [(int) $ev['id']]) as $m) {
        $out[] = [$m['title'], MAJORITY[$m['majority']][0] ?? ''];
    }
    if (!$out) {
        foreach (program_points((string) ($ev['program'] ?? '')) as [$t, $vote]) {
            if ($vote) {
                $out[] = [$t, ''];
            }
        }
    }
    return $out;
}
