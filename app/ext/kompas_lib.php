<?php
declare(strict_types=1);

/*
 * Kompas – vedlejší projekt na webu služby: trénink na přijímačky (úlohy ve stylu jednotné přijímací zkoušky),
 * vyhodnocení a trend. Přístup jen přes odkaz s kódem (registrace), nikde na webu na něj nevede odkaz, nejde do vyhledávačů.
 * Rodič se zaregistruje e-mailem a heslem a založí dítěti profil (jen křestní jméno nebo přezdívka – žádné další údaje).
 * Vlastní databáze storage/kompas.sqlite (oddělená od domů i od platformy; je součástí zálohy storage/).
 * Adresy: app/ext/site_kompas.php, konzole: app/ext/console_kompas.php, úlohy: app/ext/kompas_ulohy.php.
 */

const KOMPAS_MODES = [
    'rozcvicka' => ['Rozcvička', 'Čtyři úlohy z matematiky a čtyři z češtiny, s nápovědou.'],
    'm' => ['Matematika', 'Deset úloh z matematiky, s nápovědou.'],
    'cj' => ['Čeština', 'Deset úloh z češtiny, s nápovědou.'],
    'chyby' => ['Oprava chyb', 'Úlohy, které se naposledy nepovedly.'],
    'test' => ['Mini test', 'Deset úloh z matematiky a deset z češtiny bez nápovědy, vyhodnocení až na konci.'],
];
const KOMPAS_REASONS = [
    'zadani' => 'Špatně jsem si přečetl zadání',
    'neznalost' => 'Nevěděl jsem, jak na to',
    'pocty' => 'Chyba ve výpočtu nebo v pravidle',
    'spech' => 'Spěchal jsem',
    'tip' => 'Tipoval jsem',
];
const KOMPAS_SUBJECTS = ['M' => 'Matematika', 'CJ' => 'Čeština'];
const KOMPAS_MAX_CHILDREN = 6;
const KOMPAS_RESET_TTL = 3600;
/** Strop počtu záznamů (brzda proti zahlcení databáze; běžná rodina se k nim nepřiblíží). Kola a testy na nečisto za 24 hodin, ostatní celkem. */
const KOMPAS_LIMITS = ['runs_day' => 150, 'attempts_day' => 20, 'tests' => 200, 'schools' => 40, 'official' => 100, 'passkeys' => 10];
/** Nejdelší trvání přihlášení v relaci (od přihlášení); pak se obnoví jen ze zapamatovaného zařízení (cookie „zůstat přihlášen“). */
const KOMPAS_SESSION_MAX = 30 * 86400;
/**
 * Zástupný otisk hesla: u neexistujícího e-mailu se heslo ověří proti němu, aby odpověď trvala stejně jako u existujícího účtu.
 * Stejná náročnost jako nová hesla (PHP 8.4 má výchozí náročnost bcryptu 12, starší verze 10).
 */
function kompas_dummy_hash(): string
{
    return (defined('PASSWORD_BCRYPT_DEFAULT_COST') ? PASSWORD_BCRYPT_DEFAULT_COST : 10) >= 12
        ? '$2y$12$pMwibvwQ2cTYZRxT4r69LOi2/Cll67gNfPbgMDHLpTf8MZK8OL8Su'
        : '$2y$10$C4BMy03hcMtK9CFCRzNKyeUqonqPkCEfqd5lrmYk44KRgSrNXtm5y';
}

function kompas_file(): string
{
    return ROOT_STORAGE . '/kompas.sqlite';
}
function kompas_pdo(): PDO
{
    static $pdo = null, $for = '';
    if ($pdo === null || $for !== kompas_file()) {
        $for = kompas_file();
        $pdo = new PDO('sqlite:' . $for, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_accounts (id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, pass_hash TEXT NOT NULL, created_at TEXT NOT NULL, last_login TEXT,
            reset_hash TEXT, reset_at INTEGER, login_gen INTEGER NOT NULL DEFAULT 0)');
        if (!in_array('login_gen', array_column($pdo->query('PRAGMA table_info(kompas_accounts)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE kompas_accounts ADD COLUMN login_gen INTEGER NOT NULL DEFAULT 0');   // generace přihlášení (od 12/2026)
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_children (id INTEGER PRIMARY KEY, account_id INTEGER NOT NULL REFERENCES kompas_accounts(id) ON DELETE CASCADE, name TEXT NOT NULL,
            target INTEGER NOT NULL DEFAULT 70, created_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_runs (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE, mode TEXT NOT NULL,
            queue TEXT NOT NULL, pos INTEGER NOT NULL DEFAULT 0, score INTEGER NOT NULL DEFAULT 0, started_at TEXT NOT NULL, finished_at TEXT)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_answers (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE, run_id INTEGER,
            qid TEXT NOT NULL, subject TEXT NOT NULL, topic TEXT NOT NULL, ok INTEGER NOT NULL, hinted INTEGER NOT NULL DEFAULT 0, choice INTEGER, reason TEXT NOT NULL DEFAULT \'\',
            mode TEXT NOT NULL, at TEXT NOT NULL, given TEXT)');
        if (!in_array('given', array_column($pdo->query('PRAGMA table_info(kompas_answers)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE kompas_answers ADD COLUMN given TEXT');   // napsaná odpověď u otevřených úloh (od 12/2026)
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS answers_child ON kompas_answers (child_id, at)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_tests (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE, date TEXT NOT NULL,
            m INTEGER, cj INTEGER, note TEXT NOT NULL DEFAULT \'\')');
        $pdo->exec('CREATE TABLE IF NOT EXISTS kompas_schools (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE, name TEXT NOT NULL,
            limit_pts INTEGER NOT NULL, year INTEGER NOT NULL)');
    }
    return $pdo;
}
function kq(string $sql, array $args = []): PDOStatement
{
    $st = kompas_pdo()->prepare($sql);
    $st->execute($args);
    return $st;
}

/** Ke kterému poli formuláře chyba patří (email, heslo, heslo2; '' = k formuláři jako celku) – chyba se ukáže přímo u pole. */
function kompas_error_field(string $msg): string
{
    return match (true) {
        str_contains($msg, 'neshodují') => 'heslo2',
        str_contains($msg, 'e-mail') || str_contains($msg, 'Účet s') => 'email',
        str_contains(mb_strtolower($msg), 'heslo') => 'heslo',
        default => '',
    };
}
/** Chyby formuláře rozdělené k polím: [pole => text], pod klíčem '' ty, které k žádnému poli nepatří. */
function kompas_errors_by_field(array $errors): array
{
    $out = [];
    foreach ($errors as $e) {
        $f = kompas_error_field((string) $e);
        $out[$f] = isset($out[$f]) ? $out[$f] . ' ' . $e : (string) $e;
    }
    return $out;
}
/** Atributy pole s chybou a text chyby pod ním: [atributy do <input>, HTML s chybou]. */
function kompas_field_error(array $byField, string $field): array
{
    if (!isset($byField[$field])) {
        return ['', ''];
    }
    return [' aria-invalid="true" aria-describedby="err-' . e($field) . '" autofocus', '<small class="k-err" id="err-' . e($field) . '">' . e($byField[$field]) . '</small>'];
}

// ---------- Přístup jen přes odkaz ----------

/** Kód z odkazu pro registraci ('' = Kompas je vypnutý a všechny jeho adresy odpovídají 404). */
function kompas_code(): string
{
    return function_exists('pset') ? pset('kompas_code') : '';
}
function kompas_enabled(): bool
{
    return kompas_code() !== '';
}
/** Nový kód (starý odkaz přestane platit; už založené účty fungují dál). */
function kompas_code_new(): string
{
    $code = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    pset_save('kompas_code', $code);
    return $code;
}
function kompas_code_ok(string $given): bool
{
    return kompas_enabled() && hash_equals(kompas_code(), $given);
}

// ---------- Účty rodičů ----------

/** Založí účet. Vrací [id, []] nebo [null, chyby]. */
function kompas_register(string $email, string $pass, string $pass2): array
{
    $email = mb_strtolower(trim($email));
    $errors = [];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors[] = 'Zadejte platný e-mail.';
    }
    if ($pass !== $pass2) {
        $errors[] = 'Hesla se neshodují.';
    } elseif ($p = password_problem($pass, $email)) {
        $errors[] = $p;
    }
    if (!$errors && kq('SELECT 1 FROM kompas_accounts WHERE email = ?', [$email])->fetchColumn()) {
        $errors[] = 'Účet s tímto e-mailem už existuje – přihlaste se, nebo si nechte poslat odkaz na nové heslo.';
    }
    if ($errors) {
        return [null, $errors];
    }
    // Generace přihlášení začíná náhodně: účet založený pod číslem smazaného účtu (i ve stejné vteřině) nepřevezme jeho relace.
    kq('INSERT INTO kompas_accounts (email, pass_hash, created_at, login_gen) VALUES (?,?,?,?)', [$email, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), random_int(1, 2 ** 40)]);
    return [(int) kompas_pdo()->lastInsertId(), []];
}
/** Přihlášení: id účtu, nebo null. */
function kompas_login(string $email, string $pass): ?int
{
    $a = kq('SELECT id, pass_hash FROM kompas_accounts WHERE email = ?', [mb_strtolower(trim($email))])->fetch();
    $ok = password_verify($pass, $a ? (string) $a['pass_hash'] : kompas_dummy_hash());   // i bez účtu: stejně dlouhá odpověď
    if (!$a || !$ok) {
        return null;
    }
    kq('UPDATE kompas_accounts SET last_login = ? WHERE id = ?', [date('Y-m-d H:i:s'), $a['id']]);
    return (int) $a['id'];
}
function kompas_account(int $id): ?array
{
    return kq('SELECT id, email, created_at, last_login FROM kompas_accounts WHERE id = ?', [$id])->fetch() ?: null;
}

// ---------- Přihlášení v relaci ----------

/**
 * Otisk přihlášení účtu: číslo, datum založení a generace přihlášení. Změní se, když se zvýší generace (nové heslo) nebo když
 * číslo smazaného účtu dostane nový účet – relace s otiskem starého přestane platit. '' = účet neexistuje.
 */
function kompas_session_mark(int $account): string
{
    $a = kq('SELECT id, created_at, login_gen FROM kompas_accounts WHERE id = ?', [$account])->fetch();
    return $a ? hash('sha256', 'kompas-relace|' . $a['id'] . '|' . $a['created_at'] . '|' . $a['login_gen']) : '';
}
/** Zapíše přihlášení do relace (každý způsob přihlášení: heslo, otisk, zapamatované zařízení, odkaz dítěte, pozvánka). */
function kompas_session_login(int $account, ?int $now = null): void
{
    $_SESSION['kompas_uid'] = $account;
    $_SESSION['kompas_mark'] = kompas_session_mark($account);
    $_SESSION['kompas_since'] = $now ?? time();
}
/** Platí přihlášení v relaci? Účet existuje, otisk sedí (heslo se nezměnilo, číslo účtu nepřevzal jiný) a od přihlášení neuběhlo víc než 30 dní. */
function kompas_session_valid(?int $now = null): bool
{
    $id = (int) ($_SESSION['kompas_uid'] ?? 0);
    if ($id <= 0 || ($now ?? time()) - (int) ($_SESSION['kompas_since'] ?? 0) > KOMPAS_SESSION_MAX) {
        return false;
    }
    $mark = kompas_session_mark($id);
    return $mark !== '' && hash_equals($mark, (string) ($_SESSION['kompas_mark'] ?? ''));
}
/** Odhlásí relaci z Kompasu (ostatní části relace nechá). */
function kompas_session_logout(): void
{
    unset($_SESSION['kompas_uid'], $_SESSION['kompas_mark'], $_SESSION['kompas_since'], $_SESSION['kompas_child'], $_SESSION['kompas_kid'],
        $_SESSION['kompas_kid_mark'], $_SESSION['kompas_hint']);
}
/** Zapomenuté heslo: uloží otisk jednorázového kódu a vrátí kód do odkazu (null = takový účet není; navenek se to neprozrazuje). */
function kompas_reset_request(string $email, ?int $now = null): ?string
{
    $a = kq('SELECT id FROM kompas_accounts WHERE email = ?', [mb_strtolower(trim($email))])->fetch();
    if (!$a) {
        return null;
    }
    $token = bin2hex(random_bytes(24));
    kq('UPDATE kompas_accounts SET reset_hash = ?, reset_at = ? WHERE id = ?', [hash('sha256', $token), $now ?? time(), $a['id']]);
    return $token;
}
/** Účet, ke kterému platný kód patří (platí hodinu), nebo null. */
function kompas_reset_account(string $token, ?int $now = null): ?int
{
    if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
        return null;
    }
    $a = kq('SELECT id, reset_at FROM kompas_accounts WHERE reset_hash = ?', [hash('sha256', $token)])->fetch();
    return $a && (int) $a['reset_at'] >= ($now ?? time()) - KOMPAS_RESET_TTL ? (int) $a['id'] : null;
}
/** Nastaví nové heslo podle kódu z e-mailu. Vrací chybu, nebo null. */
function kompas_reset_apply(string $token, string $pass, string $pass2, ?int $now = null): ?string
{
    $id = kompas_reset_account($token, $now);
    if (!$id) {
        return 'Odkaz už neplatí. Nechte si poslat nový.';
    }
    if ($pass !== $pass2) {
        return 'Hesla se neshodují.';
    }
    if ($p = password_problem($pass, (string) kompas_account($id)['email'])) {
        return $p;
    }
    // Nové heslo odhlásí všechna ostatní zařízení: vyšší generace zneplatní otevřené relace (i dětské – odkaz pro dítě platí dál),
    // smažou se zapamatovaná zařízení i otisky prstu / obličeje (útočník si mohl přidat vlastní).
    kq('UPDATE kompas_accounts SET pass_hash = ?, reset_hash = NULL, reset_at = NULL, login_gen = login_gen + 1 WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
    kompas_remember_forget_all($id);
    kompas_pk_delete_all($id);
    return null;
}
/** Smaže účet se vším (profily dětí, odpovědi, testy, školy). */
function kompas_account_delete(int $id): void
{
    kq('DELETE FROM kompas_accounts WHERE id = ?', [$id]);
}

// ---------- Profily dětí ----------

function kompas_children(int $account): array
{
    return kq('SELECT * FROM kompas_children WHERE account_id = ? ORDER BY id', [$account])->fetchAll();
}
function kompas_child(int $account, int $id): ?array
{
    return kq('SELECT * FROM kompas_children WHERE id = ? AND account_id = ?', [$id, $account])->fetch() ?: null;
}
/** Přidá profil. Vrací [id, null] nebo [null, chyba]. Jen jméno nebo přezdívka a cíl bodů. */
function kompas_child_add(int $account, string $name, int $target = 70): array
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '' || mb_strlen($name) > 30) {
        return [null, 'Zadejte jméno nebo přezdívku (nejvýše 30 znaků).'];
    }
    if ($target < 1 || $target > 100) {
        return [null, 'Cíl zadejte v bodech od 1 do 100.'];
    }
    if (count(kompas_children($account)) >= KOMPAS_MAX_CHILDREN) {
        return [null, 'K jednomu účtu lze založit nejvýše ' . KOMPAS_MAX_CHILDREN . ' profilů.'];
    }
    kq('INSERT INTO kompas_children (account_id, name, target, created_at) VALUES (?,?,?,?)', [$account, $name, $target, date('Y-m-d H:i:s')]);
    return [(int) kompas_pdo()->lastInsertId(), null];
}
function kompas_child_update(int $account, int $id, string $name, int $target): ?string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '' || mb_strlen($name) > 30 || $target < 1 || $target > 100) {
        return 'Zadejte jméno (nejvýše 30 znaků) a cíl od 1 do 100 bodů.';
    }
    kq('UPDATE kompas_children SET name = ?, target = ? WHERE id = ? AND account_id = ?', [$name, $target, $id, $account]);
    return null;
}
function kompas_child_delete(int $account, int $id): void
{
    kq('DELETE FROM kompas_children WHERE id = ? AND account_id = ?', [$id, $account]);
}

// ---------- Trénink ----------

function kompas_bank(): array
{
    require_once __DIR__ . '/kompas_ulohy.php';
    return kompas_questions();
}
/**
 * Vybere úlohy pro kolo. Přednost mají úlohy, které dítě ještě nevidělo, pak ty, které vidělo nejméněkrát.
 * $shuffle je pro testy (jinak náhodné pořadí). Vrací seznam id (prázdný = není z čeho vybírat).
 */
function kompas_pick(int $child, string $mode, ?callable $shuffle = null): array
{
    $bank = kompas_bank();
    $shuffle ??= function (array $a): array {
        shuffle($a);
        return $a;
    };
    $seen = [];
    foreach (kq('SELECT qid, COUNT(*) AS n FROM kompas_answers WHERE child_id = ? GROUP BY qid', [$child]) as $r) {
        $seen[$r['qid']] = (int) $r['n'];
    }
    $take = function (string $subject, int $n) use ($bank, $seen, $shuffle): array {
        $ids = $shuffle(array_keys(array_filter($bank, fn($q) => $q['s'] === $subject)));
        usort($ids, fn($a, $b) => ($seen[$a] ?? 0) <=> ($seen[$b] ?? 0));   // stabilní: mezi stejně viděnými zůstává zamíchané pořadí
        return array_slice($ids, 0, $n);
    };
    $ids = match ($mode) {
        'rozcvicka' => [...$take('M', 4), ...$take('CJ', 4)],
        'm' => $take('M', 10),
        'cj' => $take('CJ', 10),
        'test' => [...$take('M', 10), ...$take('CJ', 10)],
        'chyby' => array_slice($shuffle(kompas_wrong_ids($child)), 0, 10),
        default => [],
    };
    return $mode === 'rozcvicka' ? $shuffle($ids) : $ids;
}
/** Úlohy, u kterých byla poslední odpověď dítěte špatně (a úloha v bance stále je). */
function kompas_wrong_ids(int $child): array
{
    $bank = kompas_bank();
    $last = [];
    foreach (kq('SELECT qid, ok FROM kompas_answers WHERE child_id = ? ORDER BY id', [$child]) as $r) {
        $last[$r['qid']] = (int) $r['ok'];
    }
    return array_values(array_filter(array_keys($last), fn($id) => !$last[$id] && isset($bank[$id])));
}
/** Kolik řádků tabulky patří dítěti (volitelně od času $since ve sloupci $col). Pro stropy KOMPAS_LIMITS. */
function kompas_count(string $table, int $child, ?string $col = null, string|int|null $since = null): int
{
    $sql = 'SELECT COUNT(*) FROM ' . $table . ' WHERE child_id = ?' . ($col !== null ? ' AND ' . $col . ' > ?' : '');
    return (int) kq($sql, $col !== null ? [$child, $since] : [$child])->fetchColumn();
}
/** Dnes už bylo spuštěno tolik kol, že další počká do zítřka (KOMPAS_LIMITS). */
function kompas_runs_exhausted(int $child, ?int $now = null): bool
{
    return kompas_count('kompas_runs', $child, 'started_at', date('Y-m-d H:i:s', ($now ?? time()) - 86400)) >= KOMPAS_LIMITS['runs_day'];
}
/** Začne kolo. Vrací id kola, nebo null (není z čeho vybírat – typicky žádné chyby k opravě – nebo je vyčerpaný denní strop kol). */
function kompas_run_start(int $child, string $mode, ?callable $shuffle = null): ?int
{
    if (kompas_runs_exhausted($child)) {
        return null;
    }
    if (!isset(KOMPAS_MODES[$mode]) || !($ids = kompas_pick($child, $mode, $shuffle))) {
        return null;
    }
    kq('INSERT INTO kompas_runs (child_id, mode, queue, started_at) VALUES (?,?,?,?)', [$child, $mode, json_encode($ids), date('Y-m-d H:i:s')]);
    return (int) kompas_pdo()->lastInsertId();
}
function kompas_run(int $child, int $id): ?array
{
    $r = kq('SELECT * FROM kompas_runs WHERE id = ? AND child_id = ?', [$id, $child])->fetch();
    if (!$r) {
        return null;
    }
    $r['queue'] = (array) json_decode((string) $r['queue'], true);
    $r['pos'] = (int) $r['pos'];
    $r['score'] = (int) $r['score'];
    return $r;
}
/** Úloha, která je v kole na řadě (null = kolo skončilo). */
function kompas_run_question(array $run): ?array
{
    $id = $run['queue'][$run['pos']] ?? null;
    return $id !== null ? (kompas_bank()[$id] ?? null) : null;
}
/** Pořadí možností pro zobrazení: zamíchané, ale pro danou úlohu v daném kole pořád stejné (i po obnovení stránky). */
function kompas_choice_order(int $runId, int $pos): array
{
    $o = [0, 1, 2, 3];
    usort($o, fn($a, $b) => strcmp(md5("$runId:$pos:$a"), md5("$runId:$pos:$b")));
    return $o;
}
/** Otevřená úloha (dítě odpověď napíše, jako u přijímaček) – má 'o' => ['accept' => [...], 'numeric' => bool, 'unit' => '…']. */
function kompas_is_open(array $q): bool
{
    return isset($q['o']);
}
/** Správná odpověď k zobrazení. */
function kompas_right_text(array $q): string
{
    if (kompas_is_open($q)) {
        $u = (string) ($q['o']['unit'] ?? '');
        return $q['o']['accept'][0] . ($u !== '' ? ' ' . $u : '');
    }
    return $q['a'][$q['c']];
}
/** Odpověď dítěte k zobrazení (z řádku kompas_answers). */
function kompas_given_text(array $q, array $answer): string
{
    if (kompas_is_open($q)) {
        $g = (string) ($answer['given'] ?? '');
        return $g === '' ? '(bez odpovědi)' : $g;
    }
    return $q['a'][(int) $answer['choice']] ?? '';
}
/** Správný vstup pro úlohu (pro testy a ukázky): index možnosti, nebo napsaný text. */
function kompas_right_input(array $q): int|string
{
    return kompas_is_open($q) ? (string) $q['o']['accept'][0] : $q['c'];
}
/**
 * Zapíše odpověď na úlohu, která je na řadě, a posune kolo. $answer = index možnosti v bance (0–3),
 * u otevřené úlohy napsaný text (vyhodnotí kompas_open_ok – desetinná čárka i tečka, jednotku smí dítě připsat).
 * Vrací ['id' => id odpovědi, 'ok' => bool, 'q' => úloha, 'done' => kolo skončilo], nebo null (kolo už skončilo / neplatná odpověď).
 */
function kompas_answer(array $run, int|string $answer, bool $hinted = false, ?string $at = null): ?array
{
    $q = kompas_run_question($run);
    if (!$q || $run['finished_at'] !== null) {
        return null;
    }
    $choice = $given = null;
    if (kompas_is_open($q)) {
        $given = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $answer)), 0, 60);
        if ($given === '') {
            return null;
        }
        $ok = kompas_open_ok($q['o'], $given);
    } else {
        if (!is_int($answer) && !ctype_digit($answer)) {
            return null;
        }
        $choice = (int) $answer;
        if ($choice < 0 || $choice > 3) {
            return null;
        }
        $ok = $choice === $q['c'];
    }
    $at ??= date('Y-m-d H:i:s');
    $done = $run['pos'] + 1 >= count($run['queue']);
    // Souběh (dvojí odeslání, dvě okna): kolo se posune jen z pozice, na které odpověď vznikla; jinak se odpověď nezapíše.
    $pdo = kompas_pdo();
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        $moved = kq('UPDATE kompas_runs SET pos = pos + 1, score = score + ?, finished_at = ? WHERE id = ? AND pos = ? AND finished_at IS NULL',
            [(int) $ok, $done ? $at : null, $run['id'], $run['pos']])->rowCount();
        if ($moved === 0) {
            $own && $pdo->rollBack();
            return null;
        }
        kq('INSERT INTO kompas_answers (child_id, run_id, qid, subject, topic, ok, hinted, choice, given, mode, at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$run['child_id'], $run['id'], $q['id'], $q['s'], $q['t'], (int) $ok, (int) ($hinted && $run['mode'] !== 'test'), $choice, $given, $run['mode'], $at]);
        $aid = (int) $pdo->lastInsertId();
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
    return ['id' => $aid, 'ok' => $ok, 'q' => $q, 'done' => $done];
}
/** Důvod chyby k odpovědi dítěte (jen ke špatné odpovědi). */
function kompas_reason(int $child, int $answerId, string $reason): void
{
    if (isset(KOMPAS_REASONS[$reason])) {
        kq('UPDATE kompas_answers SET reason = ? WHERE id = ? AND child_id = ? AND ok = 0', [$reason, $answerId, $child]);
    }
}
/** Odpovědi jednoho kola s úlohami (pro vyhodnocení na konci). */
function kompas_run_answers(array $run): array
{
    $bank = kompas_bank();
    $out = [];
    foreach (kq('SELECT * FROM kompas_answers WHERE run_id = ? AND child_id = ? ORDER BY id', [$run['id'], $run['child_id']]) as $a) {
        if (isset($bank[$a['qid']])) {
            $out[] = $a + ['q' => $bank[$a['qid']]];
        }
    }
    return $out;
}

// ---------- Vyhodnocení a trend ----------

function kompas_pct(int $ok, int $n): ?int
{
    return $n > 0 ? (int) round($ok * 100 / $n) : null;
}
/**
 * Trend z posloupnosti 0/1 (od nejstarší): úspěšnost posledních pěti proti pěti předchozím.
 * 'up' / 'down' při rozdílu aspoň 20 procentních bodů, 'flat' jinak, '' když je odpovědí méně než šest.
 */
function kompas_trend(array $oks): string
{
    if (count($oks) < 6) {
        return '';
    }
    $last = array_slice($oks, -5);
    $prev = array_slice($oks, -10, -5);
    $d = array_sum($last) / count($last) - array_sum($prev) / count($prev);
    return $d >= 0.2 ? 'up' : ($d <= -0.2 ? 'down' : 'flat');
}
/** Kolik dní po sobě dítě trénovalo (počítá se i série, která skončila včera). $days = seznam dat 'Y-m-d'. */
function kompas_streak(array $days, ?string $today = null): int
{
    $have = array_flip($days);
    $d = new DateTimeImmutable($today ?? date('Y-m-d'));
    if (!isset($have[$d->format('Y-m-d')])) {
        $d = $d->modify('-1 day');
    }
    $n = 0;
    while (isset($have[$d->format('Y-m-d')])) {
        $n++;
        $d = $d->modify('-1 day');
    }
    return $n;
}
/**
 * Souhrn tréninku dítěte: celkem, po předmětech, po tématech (od nejslabšího), důvody chyb, série dní,
 * týdenní úspěšnost za posledních $weeks týdnů a doporučení, co procvičit.
 */
function kompas_stats(int $child, ?string $today = null, int $weeks = 8): array
{
    $today ??= date('Y-m-d');
    $rows = kq('SELECT subject, topic, ok, hinted, reason, at FROM kompas_answers WHERE child_id = ? ORDER BY id', [$child])->fetchAll();
    $subjects = array_fill_keys(array_keys(KOMPAS_SUBJECTS), ['n' => 0, 'ok' => 0, 'hinted' => 0]);
    $topics = $reasons = $days = [];
    $monday = (new DateTimeImmutable($today))->modify('monday this week');
    $weekly = [];
    for ($i = $weeks - 1; $i >= 0; $i--) {
        $weekly[$monday->modify("-$i week")->format('Y-m-d')] = array_fill_keys(array_keys(KOMPAS_SUBJECTS), ['n' => 0, 'ok' => 0]);
    }
    $last7 = ['n' => 0, 'ok' => 0];
    $from7 = (new DateTimeImmutable($today))->modify('-6 day')->format('Y-m-d');
    foreach ($rows as $r) {
        $s = isset($subjects[$r['subject']]) ? $r['subject'] : 'M';
        $ok = (int) $r['ok'];
        $subjects[$s]['n']++;
        $subjects[$s]['ok'] += $ok;
        $subjects[$s]['hinted'] += (int) $r['hinted'];
        $key = $s . '|' . $r['topic'];
        $topics[$key] ??= ['subject' => $s, 'topic' => $r['topic'], 'n' => 0, 'ok' => 0, 'seq' => []];
        $topics[$key]['n']++;
        $topics[$key]['ok'] += $ok;
        $topics[$key]['seq'][] = $ok;
        if (!$ok && $r['reason'] !== '') {
            $reasons[$r['reason']] = ($reasons[$r['reason']] ?? 0) + 1;
        }
        $day = substr((string) $r['at'], 0, 10);
        $days[$day] = true;
        if ($day >= $from7 && $day <= $today) {
            $last7['n']++;
            $last7['ok'] += $ok;
        }
        $wk = (new DateTimeImmutable($day))->modify('monday this week')->format('Y-m-d');
        if (isset($weekly[$wk])) {
            $weekly[$wk][$s]['n']++;
            $weekly[$wk][$s]['ok'] += $ok;
        }
    }
    foreach ($topics as &$t) {
        $t['pct'] = kompas_pct($t['ok'], $t['n']);
        $t['trend'] = kompas_trend($t['seq']);
        unset($t['seq']);
    }
    unset($t);
    $topics = array_values($topics);
    usort($topics, fn($a, $b) => [$a['pct'], -$a['n']] <=> [$b['pct'], -$b['n']]);
    // Doporučení: nejslabší témata s aspoň třemi odpověďmi a úspěšností pod 70 %.
    $weak = array_slice(array_values(array_filter($topics, fn($t) => $t['n'] >= 3 && $t['pct'] < 70)), 0, 3);
    arsort($reasons);
    $n = count($rows);
    $ok = array_sum(array_map(fn($r) => (int) $r['ok'], $rows));
    return ['n' => $n, 'ok' => $ok, 'pct' => kompas_pct($ok, $n), 'subjects' => $subjects, 'topics' => $topics, 'weak' => $weak, 'reasons' => $reasons,
        'streak' => kompas_streak(array_keys($days), $today), 'days' => count($days), 'last7' => $last7 + ['pct' => kompas_pct($last7['ok'], $last7['n'])], 'weekly' => $weekly];
}

// ---------- Výsledky celých testů (psaných na papíře) ----------

/** Uloží výsledek celého testu: body z matematiky a z češtiny (každý 0–50, aspoň jeden). Vrací chybu, nebo null. */
function kompas_test_add(int $child, string $date, string $m, string $cj, string $note = '', ?string $today = null): ?string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date || $date > ($today ?? date('Y-m-d')) || $date < '2020-01-01') {
        return 'Zadejte datum testu (ne v budoucnosti).';
    }
    $vals = [];
    foreach (['m' => $m, 'cj' => $cj] as $k => $v) {
        $v = trim($v);
        if ($v === '') {
            $vals[$k] = null;
        } elseif (!ctype_digit($v) || (int) $v > 50) {
            return 'Body zadejte jako celé číslo od 0 do 50 za každý předmět.';
        } else {
            $vals[$k] = (int) $v;
        }
    }
    if ($vals['m'] === null && $vals['cj'] === null) {
        return 'Vyplňte body aspoň z jednoho předmětu.';
    }
    if (kompas_count('kompas_tests', $child) >= KOMPAS_LIMITS['tests']) {
        return 'Zapsaných testů je už ' . KOMPAS_LIMITS['tests'] . '. Starší smažte, ať je místo pro nové.';
    }
    kq('INSERT INTO kompas_tests (child_id, date, m, cj, note) VALUES (?,?,?,?,?)', [$child, $date, $vals['m'], $vals['cj'], mb_substr(trim($note), 0, 80)]);
    return null;
}
function kompas_tests(int $child): array
{
    $rows = kq('SELECT * FROM kompas_tests WHERE child_id = ? ORDER BY date, id', [$child])->fetchAll();
    foreach ($rows as &$r) {
        $r['m'] = $r['m'] === null ? null : (int) $r['m'];
        $r['cj'] = $r['cj'] === null ? null : (int) $r['cj'];
        $r['total'] = $r['m'] !== null && $r['cj'] !== null ? $r['m'] + $r['cj'] : null;
    }
    return $rows;
}
function kompas_test_delete(int $child, int $id): void
{
    kq('DELETE FROM kompas_tests WHERE id = ? AND child_id = ?', [$id, $child]);
}
/**
 * Trend celých testů (jen ty s body z obou předmětů): poslední výsledek, změna proti předchozímu a proti prvnímu,
 * nejlepší výsledek, průměrná změna mezi testy a kolik bodů chybí k cíli. null = žádný úplný test.
 */
function kompas_tests_trend(array $tests, int $target): ?array
{
    $full = array_values(array_filter($tests, fn($t) => $t['total'] !== null));
    if (!$full) {
        return null;
    }
    $totals = array_column($full, 'total');
    $n = count($totals);
    $last = $totals[$n - 1];
    return ['count' => $n, 'last' => $last, 'last_date' => $full[$n - 1]['date'], 'prev_diff' => $n > 1 ? $last - $totals[$n - 2] : null,
        'first_diff' => $n > 1 ? $last - $totals[0] : null, 'best' => max($totals), 'avg_step' => $n > 1 ? round(($last - $totals[0]) / ($n - 1), 1) : null,
        'to_target' => max(0, $target - $last)];
}

// ---------- Školy (loňské bodové hranice) ----------

function kompas_school_add(int $child, string $name, string $limit, string $year): ?string
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 80 || !ctype_digit($limit) || (int) $limit > 100 || !ctype_digit($year) || (int) $year < 2015 || (int) $year > (int) date('Y') + 1) {
        return 'Zadejte název školy, hranici 0–100 bodů a rok, ke kterému hranice patří.';
    }
    if (kompas_count('kompas_schools', $child) >= KOMPAS_LIMITS['schools']) {
        return 'Škol je v seznamu už ' . KOMPAS_LIMITS['schools'] . '. Některou smažte, ať je místo pro novou.';
    }
    kq('INSERT INTO kompas_schools (child_id, name, limit_pts, year) VALUES (?,?,?,?)', [$child, $name, (int) $limit, (int) $year]);
    return null;
}
function kompas_schools(int $child): array
{
    return kq('SELECT * FROM kompas_schools WHERE child_id = ? ORDER BY limit_pts DESC, id', [$child])->fetchAll();
}
function kompas_school_delete(int $child, int $id): void
{
    kq('DELETE FROM kompas_schools WHERE id = ? AND child_id = ?', [$id, $child]);
}

// ---------- Export ----------

/** Všechna data účtu (pro stažení rodičem): profily, odpovědi, testy, školy. Bez hesla. */
function kompas_export(int $account, ?int $me = null): array
{
    kompas_exam_schema();
    $me ??= $account;
    $out = ['ucet' => kompas_account($me), 'rodice' => array_column(kompas_parents($account), 'email'),
        'zarizeni_s_otiskem' => array_map(fn($k) => ['nazev' => $k['name'], 'pridano' => $k['created_at'], 'naposledy' => $k['last_used']], kompas_pk_list($me)), 'profily' => []];
    foreach (kompas_children($account) as $c) {
        $out['profily'][] = ['jmeno' => $c['name'], 'cil' => (int) $c['target'],
            'odpovedi' => kq('SELECT qid, subject, topic, ok, hinted, given, reason, mode, at FROM kompas_answers WHERE child_id = ? ORDER BY id', [$c['id']])->fetchAll(),
            'testy' => kq('SELECT date, m, cj, note FROM kompas_tests WHERE child_id = ? ORDER BY date, id', [$c['id']])->fetchAll(),
            'skoly' => kq('SELECT name, limit_pts, year FROM kompas_schools WHERE child_id = ? ORDER BY id', [$c['id']])->fetchAll(),
            'cvicne_testy' => kq('SELECT exam_id, subject, started_at, submitted_at, late, score, answers, self FROM kompas_attempts WHERE child_id = ? ORDER BY id', [$c['id']])->fetchAll(),
            'oficialni_testy' => kq('SELECT ref, subject, date, points, score FROM kompas_official WHERE child_id = ? ORDER BY id', [$c['id']])->fetchAll()];
    }
    return $out;
}
/** Souhrn pro konzoli provozovatele – jen počty, žádná jména ani e-maily. */
function kompas_counts(): array
{
    $one = fn(string $sql) => (int) kq($sql)->fetchColumn();
    return ['accounts' => $one('SELECT COUNT(*) FROM kompas_accounts'), 'children' => $one('SELECT COUNT(*) FROM kompas_children'), 'answers' => $one('SELECT COUNT(*) FROM kompas_answers'),
        'tests' => $one('SELECT COUNT(*) FROM kompas_tests'), 'last' => (string) kq('SELECT MAX(at) FROM kompas_answers')->fetchColumn()];
}

// ---------- Grafy (SVG bez vložených stylů – barvy v assets/kompas.css) ----------

/**
 * Týdenní úspěšnost po předmětech. $weekly = z kompas_stats() (pondělí týdne → předmět → [n, ok]).
 * Dvě řady (matematika, čeština), osa 0–100 %, popisek přímo u konce každé čáry; '' když není co kreslit.
 */
function kompas_chart_weekly(array $weekly): string
{
    $W = 640;
    $H = 240;
    $L = 44;
    $R = 60;
    $T = 14;
    $B = 34;
    $keys = array_keys($weekly);
    $n = count($keys);
    $has = false;
    $x = fn(int $i): float => $L + ($n > 1 ? $i * ($W - $L - $R) / ($n - 1) : 0);
    $y = fn(float $pct): float => $T + (100 - $pct) * ($H - $T - $B) / 100;
    $svg = '<svg class="kc" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Týdenní úspěšnost v procentech po předmětech">';
    foreach ([0, 50, 100] as $g) {
        $svg .= '<line class="kc-grid" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($y($g), 1) . '" y2="' . round($y($g), 1) . '"/>'
            . '<text class="kc-axis" x="' . ($L - 8) . '" y="' . round($y($g) + 4, 1) . '" text-anchor="end">' . $g . ' %</text>';
    }
    foreach ($keys as $i => $k) {
        if ($n <= 8 || $i % 2 === 0) {
            $svg .= '<text class="kc-axis" x="' . round($x($i), 1) . '" y="' . ($H - 10) . '" text-anchor="middle">' . (int) substr($k, 8, 2) . '. ' . (int) substr($k, 5, 2) . '.</text>';
        }
    }
    $ends = [];
    foreach (array_keys(KOMPAS_SUBJECTS) as $si => $s) {
        $pts = [];
        foreach ($keys as $i => $k) {
            $c = $weekly[$k][$s] ?? ['n' => 0, 'ok' => 0];
            if ($c['n'] > 0) {
                $pts[] = [$x($i), $y($c['ok'] * 100 / $c['n']), kompas_pct($c['ok'], $c['n']), $c['n'], $k];
            }
        }
        if (!$pts) {
            continue;
        }
        $has = true;
        $cls = 'kc-s' . ($si + 1);
        if (count($pts) > 1) {
            $svg .= '<polyline class="kc-line ' . $cls . '" points="' . implode(' ', array_map(fn($p) => round($p[0], 1) . ',' . round($p[1], 1), $pts)) . '"/>';
        }
        foreach ($pts as $p) {
            $svg .= '<circle class="kc-dot ' . $cls . '" cx="' . round($p[0], 1) . '" cy="' . round($p[1], 1) . '" r="4.5"><title>' . e(KOMPAS_SUBJECTS[$s] . ', týden od ' . cz_date($p[4]) . ': ' . $p[2] . ' % (' . $p[3] . ' úloh)') . '</title></circle>';
        }
        $end = end($pts);
        $ends[] = [$end[0], $end[1], $s === 'M' ? 'M' : 'ČJ', $end[2]];
    }
    // Popisky u konců čar; když jsou blízko sebe, rozestoupí se.
    if (count($ends) === 2 && abs($ends[0][1] - $ends[1][1]) < 14) {
        $hi = $ends[0][1] <= $ends[1][1] ? 0 : 1;
        $mid = ($ends[0][1] + $ends[1][1]) / 2;
        $ends[$hi][1] = $mid - 7;
        $ends[1 - $hi][1] = $mid + 7;
    }
    foreach ($ends as $e2) {
        $svg .= '<text class="kc-label" x="' . round($e2[0] + 9, 1) . '" y="' . round($e2[1] + 4, 1) . '">' . $e2[2] . ' ' . $e2[3] . ' %</text>';
    }
    return $has ? $svg . '</svg>' : '';
}
/** Body z celých testů v čase (součet M + ČJ, 0–100) s vodorovnou čarou cíle; '' když není žádný úplný test. */
function kompas_chart_tests(array $tests, int $target): string
{
    $full = array_values(array_filter($tests, fn($t) => $t['total'] !== null));
    if (!$full) {
        return '';
    }
    $W = 640;
    $H = 240;
    $L = 44;
    $R = 60;
    $T = 14;
    $B = 34;
    $n = count($full);
    $x = fn(int $i): float => $n > 1 ? $L + $i * ($W - $L - $R) / ($n - 1) : ($L + $W - $R) / 2;
    $y = fn(float $v): float => $T + (100 - $v) * ($H - $T - $B) / 100;
    $svg = '<svg class="kc" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Body z celých testů v čase, cíl ' . $target . ' bodů">';
    foreach ([0, 50, 100] as $g) {
        $svg .= '<line class="kc-grid" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($y($g), 1) . '" y2="' . round($y($g), 1) . '"/>'
            . '<text class="kc-axis" x="' . ($L - 8) . '" y="' . round($y($g) + 4, 1) . '" text-anchor="end">' . $g . '</text>';
    }
    $svg .= '<line class="kc-target" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($y($target), 1) . '" y2="' . round($y($target), 1) . '"/>'
        . '<text class="kc-axis" x="' . ($W - $R + 6) . '" y="' . round($y($target) + 4, 1) . '">cíl ' . $target . '</text>';
    $pts = [];
    foreach ($full as $i => $t) {
        $pts[] = round($x($i), 1) . ',' . round($y($t['total']), 1);
        $step = (int) ceil($n / 6);
        if ($i % $step === 0 || $i === $n - 1) {
            $svg .= '<text class="kc-axis" x="' . round($x($i), 1) . '" y="' . ($H - 10) . '" text-anchor="middle">' . (int) substr($t['date'], 8, 2) . '. ' . (int) substr($t['date'], 5, 2) . '.</text>';
        }
    }
    if ($n > 1) {
        $svg .= '<polyline class="kc-line kc-s1" points="' . implode(' ', $pts) . '"/>';
    }
    foreach ($full as $i => $t) {
        $svg .= '<circle class="kc-dot kc-s1" cx="' . round($x($i), 1) . '" cy="' . round($y($t['total']), 1) . '" r="4.5"><title>' . e(cz_date($t['date']) . ': ' . $t['total'] . ' bodů (M ' . $t['m'] . ', ČJ ' . $t['cj'] . ')') . '</title></circle>';
    }
    $lastT = $full[$n - 1];
    $ly = $y($lastT['total']);
    if (abs($ly - $y($target)) < 14) {   // popisek poslední hodnoty nesmí splynout s popiskem cíle
        $ly = $y($target) + ($lastT['total'] >= $target ? -14 : 14);
    }
    $svg .= '<text class="kc-label" x="' . round($x($n - 1) + 9, 1) . '" y="' . round($ly + 4, 1) . '">' . $lastT['total'] . '</text>';
    return $svg . '</svg>';
}
