<?php
declare(strict_types=1);

/*
 * Názory výborů z papírových dopisů (12/2026): dopis odkazuje na krátkou stránku /nazor se třemi otázkami.
 * Odpověď jde bez přihlášení a bez kontaktu; kontakt je jen pro poděkování (opinion_gift_text()) a jen s výslovným
 * souhlasem pro novinky. Odpovědi vidí provozovatel v konzoli → Obchod a peníze → Odpovědi na dopisy.
 */
const OPINION_QUESTIONS = ['time' => 'Co Vám ve výboru bere nejvíc času?', 'inform' => 'Jak dnes dáváte sousedům vědět, co se v domě děje?',
    'blocker' => 'Co by Vám bránilo web pro Váš dům zkusit?'];
const OPINION_MAX = 1500;
/** Nejvýš tolik odpovědí za den (ochrana proti zaplavení konzole a e-mailu). */
const OPINIONS_PER_DAY = 100;
/** Poděkování za odpověď (rozhodnutí provozovatele 29. 12. 2026): měsíce edice Premium a kredit na AI v Kč. Totéž stojí v papírovém dopise. */
const OPINION_GIFT_MONTHS = 3;
const OPINION_GIFT_CREDIT = 50;

/** „3 měsíce Premium zdarma a 50 Kč kreditu na AI“. */
function opinion_gift_text(): string
{
    return OPINION_GIFT_MONTHS . "\u{a0}" . (OPINION_GIFT_MONTHS < 5 ? 'měsíce' : 'měsíců') . ' Premium zdarma a ' . money_czk(OPINION_GIFT_CREDIT) . ' kreditu na AI';
}
/** Hodnota poděkování: poměrná část roční ceny z ceníku (bez přirážky za velikost domu, dolů na celé koruny) a kredit. */
function opinion_gift_value(): int
{
    return intdiv(edition_price('premium') * OPINION_GIFT_MONTHS, 12) + OPINION_GIFT_CREDIT;
}

function opinions_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS committee_opinions (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT NOT NULL, time TEXT NOT NULL DEFAULT '',
            inform TEXT NOT NULL DEFAULT '', blocker TEXT NOT NULL DEFAULT '', house TEXT NOT NULL DEFAULT '', contact TEXT NOT NULL DEFAULT '', news INTEGER NOT NULL DEFAULT 0)");
        $done = true;
    }
}

/** Uloží odpověď a dá vědět provozovateli e-mailem. Vrací chybovou hlášku, nebo '' po uložení. */
function opinion_save(array $in): string
{
    opinions_schema();
    $row = [];
    foreach (array_keys(OPINION_QUESTIONS) as $k) {
        $row[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, OPINION_MAX);
    }
    if (implode('', $row) === '') {
        return 'Napište prosím odpověď aspoň na jednu otázku.';
    }
    $raw = trim((string) ($in['contact'] ?? ''));
    $contact = $raw !== '' ? signup_contact_clean($raw) : '';
    if ($raw !== '' && $contact === '') {
        return 'Zkontrolujte prosím e-mail nebo telefon. Můžete ho i vynechat.';
    }
    $house = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($in['house'] ?? ''))), 0, 120);
    $news = !empty($in['news']) && filter_var($contact, FILTER_VALIDATE_EMAIL) ? 1 : 0;
    if (!empty($in['news']) && !$news) {
        return 'Pro zasílání novinek vyplňte prosím e-mail, nebo políčko odškrtněte.';
    }
    if ((int) pq('SELECT COUNT(*) FROM committee_opinions WHERE substr(created_at, 1, 10) = ?', [date('Y-m-d')])->fetchColumn() >= OPINIONS_PER_DAY) {
        return 'Formulář je teď přetížený. Napište nám prosím e-mailem' . (pset('contact_email') !== '' ? ' na ' . pset('contact_email') : '') . '.';
    }
    opinions_cleanup();
    pq('INSERT INTO committee_opinions (created_at, time, inform, blocker, house, contact, news) VALUES (?,?,?,?,?,?,?)',
        [date('Y-m-d H:i:s'), $row['time'], $row['inform'], $row['blocker'], $house, $contact, $news]);
    if (pset('contact_email') !== '') {
        $text = "Výbor odpověděl na dopis.\n";
        foreach (OPINION_QUESTIONS as $k => $q) {
            $text .= "\n" . $q . "\n" . ($row[$k] !== '' ? $row[$k] : '–') . "\n";
        }
        $text .= "\nDům: " . ($house !== '' ? $house : '–') . "\nKontakt: " . ($contact !== '' ? $contact : '–')
            . "\nNovinky e-mailem: " . ($news ? 'souhlasí' : 'ne') . "\n\nVšechny odpovědi jsou v konzoli → Obchod a peníze → Odpovědi na dopisy.";
        try {
            platform_mail(pset('contact_email'), 'Odpověď výboru na dopis' . ($house !== '' ? ': ' . $house : ''), $text, filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : null);
        } catch (Throwable $e) {
            error_log('SVJ web, e-mail o odpovědi na dopis: ' . $e->getMessage());
        }
    }
    return '';
}

/** Odpovědi se po 2 letech mažou (zásady ochrany údajů). */
function opinions_cleanup(?string $now = null): void
{
    pq('DELETE FROM committee_opinions WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime(($now ?? 'now') . ' -2 years'))]);
}

/** Všechny odpovědi pro konzoli, nejnovější první. */
function opinions_all(): array
{
    opinions_schema();
    opinions_cleanup();
    return pq('SELECT * FROM committee_opinions ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
}
function opinion_delete(int $id): bool
{
    opinions_schema();
    return pq('DELETE FROM committee_opinions WHERE id = ?', [$id])->rowCount() > 0;
}
