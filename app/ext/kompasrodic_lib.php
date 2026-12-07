<?php
declare(strict_types=1);

// Kompas – rodina: k profilům dětí se může přihlašovat víc rodičů (každý svým e-mailem a heslem). Rodina = účet, který
// ji založil (kompas_accounts.family_id = NULL); pozvaný rodič má family_id = číslo tohoto účtu. Data dětí patří rodině.

const KOMPAS_MAX_PARENTS = 4;          // zakladatel + 3 pozvaní (rodiče, nevlastní rodiče, prarodiče)
const KOMPAS_PARENT_INVITE_TTL = 7 * 86400;
const KOMPAS_PARENT_INVITES_DAY = 5;   // nejvýš odeslaných pozvánek na rodinu za 24 hodin (počítají se i zrušené a nahrazené)

function kompas_family_schema(): void
{
    static $for = '';
    if ($for === kompas_file()) {
        return;
    }
    $for = kompas_file();
    $cols = array_column(kq('PRAGMA table_info(kompas_accounts)')->fetchAll(), 'name');
    if (!in_array('family_id', $cols, true)) {
        kompas_pdo()->exec('ALTER TABLE kompas_accounts ADD COLUMN family_id INTEGER REFERENCES kompas_accounts(id) ON DELETE CASCADE');
    }
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_parent_invites (token_hash TEXT PRIMARY KEY, family_id INTEGER NOT NULL REFERENCES kompas_accounts(id) ON DELETE CASCADE,
        email TEXT NOT NULL, invited_by INTEGER, created_at TEXT NOT NULL, expires INTEGER NOT NULL)');
    // Záznam odeslaných pozvánek (jen čas): brzdí rozesílání e-mailů z Kompasu, zrušením pozvánky se nemaže.
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_parent_invite_log (id INTEGER PRIMARY KEY, family_id INTEGER NOT NULL REFERENCES kompas_accounts(id) ON DELETE CASCADE,
        at INTEGER NOT NULL)');
}
/** Číslo rodiny, ke které účet patří (data dětí). */
function kompas_family_id(int $account): int
{
    kompas_family_schema();
    $f = kq('SELECT family_id FROM kompas_accounts WHERE id = ?', [$account])->fetchColumn();
    return $f ? (int) $f : $account;
}
/** Rodiče rodiny: zakladatel první, pak pozvaní podle data. */
function kompas_parents(int $family): array
{
    kompas_family_schema();
    return array_map(fn($r) => ['id' => (int) $r['id'], 'email' => $r['email'], 'owner' => (int) $r['id'] === $family, 'last_login' => $r['last_login']],
        kq('SELECT id, email, last_login FROM kompas_accounts WHERE id = ? OR family_id = ? ORDER BY family_id IS NOT NULL, created_at, id', [$family, $family])->fetchAll());
}
/** Čekající pozvánky rodiny (platné). */
function kompas_parent_invites(int $family, ?int $now = null): array
{
    kompas_family_schema();
    kq('DELETE FROM kompas_parent_invites WHERE expires < ?', [$now ?? time()]);
    return kq('SELECT email, created_at, expires FROM kompas_parent_invites WHERE family_id = ? ORDER BY created_at', [$family])->fetchAll();
}
/** Pozve dalšího rodiče. Vrací [kód do odkazu, ''] nebo [null, chyba]. Nová pozvánka na stejný e-mail nahradí starou. */
function kompas_parent_invite(int $family, int $inviter, string $email, ?int $now = null): array
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        return [null, 'Zadejte platný e-mail druhého rodiče.'];
    }
    $parents = kompas_parents($family);
    if (in_array($email, array_column($parents, 'email'), true)) {
        return [null, 'Tento rodič už k profilům přístup má.'];
    }
    $other = array_filter(kompas_parent_invites($family, $now), fn($i) => $i['email'] !== $email);
    if (count($parents) + count($other) >= KOMPAS_MAX_PARENTS) {
        return [null, 'K profilům dětí může mít přístup nejvýše ' . KOMPAS_MAX_PARENTS . ' rodičů (včetně čekajících pozvánek).'];
    }
    $t = $now ?? time();
    kq('DELETE FROM kompas_parent_invite_log WHERE at <= ?', [$t - 86400]);
    if ((int) kq('SELECT COUNT(*) FROM kompas_parent_invite_log WHERE family_id = ? AND at > ?', [$family, $t - 86400])->fetchColumn() >= KOMPAS_PARENT_INVITES_DAY) {
        return [null, 'Za posledních 24 hodin odešlo z Vaší rodiny už ' . KOMPAS_PARENT_INVITES_DAY . ' pozvánek. Další pošlete nejdřív zítra.'];
    }
    kq('INSERT INTO kompas_parent_invite_log (family_id, at) VALUES (?,?)', [$family, $t]);
    $token = bin2hex(random_bytes(32));
    kq('DELETE FROM kompas_parent_invites WHERE family_id = ? AND email = ?', [$family, $email]);
    kq('INSERT INTO kompas_parent_invites (token_hash, family_id, email, invited_by, created_at, expires) VALUES (?,?,?,?,?,?)',
        [hash('sha256', $token), $family, $email, $inviter, date('Y-m-d H:i:s', $now ?? time()), ($now ?? time()) + KOMPAS_PARENT_INVITE_TTL]);
    return [$token, ''];
}
function kompas_parent_invite_cancel(int $family, string $email): void
{
    kompas_family_schema();
    kq('DELETE FROM kompas_parent_invites WHERE family_id = ? AND email = ?', [$family, mb_strtolower(trim($email))]);
}
/** Platná pozvánka podle kódu z odkazu: ['family', 'email', 'existing' => id účtu s tímto e-mailem, nebo null]. */
function kompas_parent_invite_find(string $token, ?int $now = null): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return null;
    }
    kompas_family_schema();
    $r = kq('SELECT family_id, email, expires FROM kompas_parent_invites WHERE token_hash = ?', [hash('sha256', $token)])->fetch();
    if (!$r || (int) $r['expires'] < ($now ?? time()) || !kompas_account((int) $r['family_id'])) {
        return null;
    }
    $ex = kq('SELECT id FROM kompas_accounts WHERE email = ?', [$r['email']])->fetchColumn();
    return ['family' => (int) $r['family_id'], 'email' => $r['email'], 'existing' => $ex ? (int) $ex : null];
}
/** Pozvaný rodič si založí účet. Vrací [id, []] nebo [null, chyby]. */
function kompas_parent_join_new(string $token, string $pass, string $pass2): array
{
    $inv = kompas_parent_invite_find($token);
    if (!$inv) {
        return [null, ['Pozvánka už neplatí. Požádejte o novou.']];
    }
    [$id, $errors] = kompas_register($inv['email'], $pass, $pass2);
    if (!$id) {
        return [null, $errors];
    }
    kq('UPDATE kompas_accounts SET family_id = ? WHERE id = ?', [$inv['family'], $id]);
    kq('DELETE FROM kompas_parent_invites WHERE token_hash = ?', [hash('sha256', $token)]);
    return [$id, []];
}
/**
 * Pozvaný rodič už v Kompasu účet má: připojí ho heslem. Jde to jen u účtu bez vlastních profilů dětí a bez dalších rodičů
 * (spojovat dvě rodiny s daty neumíme). Vrací [id, ''] nebo [null, chyba].
 */
function kompas_parent_join_existing(string $token, string $pass): array
{
    $inv = kompas_parent_invite_find($token);
    if (!$inv || !$inv['existing']) {
        return [null, 'Pozvánka už neplatí. Požádejte o novou.'];
    }
    $id = kompas_login($inv['email'], $pass);
    if ($id !== $inv['existing']) {
        return [null, 'Heslo nesouhlasí.'];
    }
    if ($id === $inv['family'] || kompas_family_id($id) === $inv['family']) {
        return [$id, ''];   // už je připojený
    }
    if (kompas_family_id($id) !== $id || kq('SELECT 1 FROM kompas_accounts WHERE family_id = ?', [$id])->fetchColumn() || kompas_children($id)) {
        return [null, 'Váš účet už má vlastní profily dětí nebo další rodiče, a tak ho nejde připojit. Smažte v něm profily (v části Profily a účet), nebo požádejte o pozvánku na jiný e-mail.'];
    }
    kq('UPDATE kompas_accounts SET family_id = ? WHERE id = ?', [$inv['family'], $id]);
    kq('DELETE FROM kompas_parent_invites WHERE token_hash = ?', [hash('sha256', $token)]);
    return [$id, ''];
}
/** Zakladatel odebere pozvaného rodiče (jeho přihlášení zanikne, data dětí zůstanou). */
function kompas_parent_remove(int $family, int $actor, int $parent): bool
{
    kompas_family_schema();
    if ($actor !== $family || $parent === $family) {
        return false;
    }
    return kq('DELETE FROM kompas_accounts WHERE id = ? AND family_id = ?', [$parent, $family])->rowCount() > 0;
}
/**
 * Smazání vlastního účtu. Pozvaný rodič smaže jen své přihlášení. Zakladatel, se kterým rodinu sdílí další rodič,
 * rodinu předá (profily dětí zůstanou druhému rodiči); bez dalších rodičů se smaže vše. Vrací 'odchod' | 'predano' | 'smazano'.
 */
function kompas_account_remove(int $account): string
{
    $family = kompas_family_id($account);
    if ($family !== $account) {
        kompas_account_delete($account);
        return 'odchod';
    }
    $next = kq('SELECT id FROM kompas_accounts WHERE family_id = ? ORDER BY created_at, id LIMIT 1', [$account])->fetchColumn();
    if (!$next) {
        kompas_account_delete($account);
        return 'smazano';
    }
    $next = (int) $next;
    $pdo = kompas_pdo();
    $pdo->beginTransaction();
    kq('UPDATE kompas_accounts SET family_id = NULL WHERE id = ?', [$next]);
    kq('UPDATE kompas_accounts SET family_id = ? WHERE family_id = ?', [$next, $account]);
    kq('UPDATE kompas_children SET account_id = ? WHERE account_id = ?', [$next, $account]);
    kq('UPDATE kompas_parent_invites SET family_id = ? WHERE family_id = ?', [$next, $account]);
    kq('UPDATE kompas_parent_invite_log SET family_id = ? WHERE family_id = ?', [$next, $account]);
    if (function_exists('kompas_pk_schema')) {
        kompas_pk_schema();
        kq('UPDATE kompas_remember SET account_id = ? WHERE account_id = ? AND child_id IS NOT NULL', [$next, $account]);   // zařízení dětí zůstanou přihlášená
    }
    kq('DELETE FROM kompas_accounts WHERE id = ?', [$account]);
    $pdo->commit();
    return 'predano';
}
