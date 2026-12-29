<?php
// Zátěžový test: založí v prázdné složce platformu se zadaným počtem smyšlených domů. Nikdy se nepouští nad daty služby.
//   SVJ_STORAGE=/tmp/zatez-1000 php tools/zatez/zalozit.php 1000
// Tři vzorové domy (24, 60 a 120 jednotek) vzniknou stejně jako skutečný web, ostatní jsou jejich kopie s vlastními účty a údaji.
// Postup a měření: tools/zatez/README.md.
declare(strict_types=1);

const ZATEZ_HESLO = 'zkusebni-heslo-1';
const ZATEZ_KLIC = 'zatez-zkusebni-klic-0001';

$count = (int) ($argv[1] ?? 1000);
$store = rtrim((string) getenv('SVJ_STORAGE'), '/');
if ($store === '' || $count < 1 || $count > 5000) {
    fwrite(STDERR, "Použití: SVJ_STORAGE=/tmp/zatez php tools/zatez/zalozit.php <počet domů>\n");
    exit(1);
}
if (is_dir($store) && count((array) scandir($store)) > 2) {
    fwrite(STDERR, "Složka $store není prázdná – nic se nezakládá.\n");
    exit(1);
}
@mkdir($store, 0700, true);
file_put_contents($store . '/config.php', "<?php\nreturn " . var_export(['platform' => ['domain' => 'zatez.test'], 'ai' => ['api_key' => ''], 'cron_key' => ZATEZ_KLIC,
    'backup_key' => str_repeat('zatez-zaloha-', 3)], true) . ";\n");
putenv('SVJ_MAIL_CAPTURE=' . $store . '/mail.jsonl');
putenv('SVJ_TENANT=');
chdir(dirname(__DIR__, 2));
require 'app/lib.php';

$start = microtime(true);
mt_srand(12);
$hash = password_hash(ZATEZ_HESLO, PASSWORD_DEFAULT);
$now = date('Y-m-d H:i:s');
pset_save('mail_from', 'sluzba@example.cz');
pset_save('service_name', 'Zátěžový test');
pq('INSERT INTO super_admins (email, name, password_hash, created_at) VALUES (?,?,?,?)', ['spravce@example.cz', 'Zkušební správce', $hash, $now]);

$day = fn(int $n) => date('Y-m-d', time() + $n * 86400);
$rows = function (PDO $pdo, string $table, array $cols, array $data): void {
    $st = $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
    foreach ($data as $r) {
        $st->execute($r);
    }
};
$templates = [];
foreach ([24, 60, 120] as $units) {
    $slug = 'vzor-' . $units;
    tenant_create(['slug' => $slug, 'name' => 'Vzor ' . $units, 'title' => 'Vzor', 'seed' => 'demo']);
    $pdo = tenant_pdo($slug);
    $pdo->beginTransaction();
    $have = (int) $pdo->query('SELECT COUNT(*) FROM units')->fetchColumn();
    $rows($pdo, 'units', ['entrance', 'number', 'floor', 'share', 'owner_note'], array_map(fn($i) => ['C', (string) $i, (string) intdiv($i, 4), '100/10000', 'Vlastník ' . $i], range(1, $units - $have)));
    $first = (int) $pdo->query("SELECT MIN(id) FROM units WHERE entrance = 'C'")->fetchColumn();
    for ($i = 0; $i < intdiv($units - $have, 2); $i++) {
        $rows($pdo, 'users', ['name', 'email', 'password_hash', 'last_login_at'], [['Soused ' . $i, "soused$i@example.cz", $hash, $day(-$i % 60) . ' 18:00:00']]);
        $rows($pdo, 'user_units', ['user_id', 'unit_id'], [[(int) $pdo->lastInsertId(), $first + $i]]);
    }
    $rows($pdo, 'posts', ['title', 'body', 'visibility', 'published_at', 'created_at'], array_map(fn($i) => ['Aktualita ' . $i, str_repeat('Text aktuality pro sousedy. ', 20), $i % 2 ? 'public' : 'residents', $day(-7 * $i) . ' 10:00:00', $day(-7 * $i) . ' 10:00:00'], range(1, 60)));
    $rows($pdo, 'tickets', ['user_id', 'subject', 'body', 'status', 'created_at', 'updated_at'], array_map(fn($i) => [2, 'Závada ' . $i, 'Popis závady na společných částech.', $i < 6 ? 'new' : 'done', $day(-4 * $i) . ' 10:00:00', $day(-4 * $i) . ' 10:00:00'], range(1, 80)));
    $rows($pdo, 'documents', ['title', 'category', 'visibility', 'original_name', 'size', 'external_url', 'doc_date'], array_map(fn($i) => ['Dokument ' . $i, 'zapisy', 'residents', "dokument-$i.pdf", 250000, null, $day(-10 * $i)], range(1, 120)));
    $rows($pdo, 'audit_log', ['at', 'user_id', 'ip', 'action', 'detail', 'user_name'], array_map(fn($i) => [$day(-intdiv($i, 5)) . ' 12:00:00', 1, '192.0.2.1', 'Úprava', 'Zkušební záznam ' . $i, 'Výbor'], range(1, 1500)));
    $pdo->commit();
    $templates[] = $slug;
}

$streets = ['Zahradní', 'Lipová', 'Nádražní', 'Školní', 'Polní', 'Sadová', 'Lesní', 'Dlouhá', 'Krátká', 'Na Výsluní', 'U Parku', 'Jabloňová', 'Květná', 'Slunečná', 'Luční', 'Březová', 'Dubová', 'Javorová', 'Mlýnská', 'Horní'];
$cities = ['Brno', 'Praha', 'Ostrava', 'Plzeň', 'Olomouc', 'Liberec', 'Zlín', 'Jihlava'];
$ico = function (int $i): string {   // platné IČO se smyšleným číslem
    $d = str_pad((string) (9000000 + $i), 7, '0', STR_PAD_LEFT);
    $s = 0;
    for ($k = 0; $k < 7; $k++) {
        $s += (int) $d[$k] * (8 - $k);
    }
    return $d . ((11 - $s % 11) % 10);
};
$files = [];
foreach ($templates as $tpl) {
    tenant_pdo($tpl)->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    $files[$tpl] = glob(tenant_storage($tpl) . '/svj-*.sqlite')[0];
}
platform_db()->beginTransaction();

for ($i = 1; $i <= $count; $i++) {
    $slug = 'dum-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
    $tpl = $templates[[0, 0, 0, 0, 1, 1, 1, 1, 2, 2][$i % 10]];
    $name = 'SVJ ' . $streets[$i % 20] . ' ' . (1 + intdiv($i, 20)) . ', ' . $cities[$i % 8];
    $dir = tenant_storage($slug);
    mkdir($dir . '/uploads', 0775, true);
    foreach ([$dir, $dir . '/uploads'] as $d) {
        file_put_contents($d . '/index.html', '');
    }
    copy($files[$tpl], $file = $dir . '/svj-' . bin2hex(random_bytes(12)) . '.sqlite');
    foreach (glob(tenant_storage($tpl) . '/uploads/*.pdf') ?: [] as $f) {
        copy($f, $dir . '/uploads/' . basename($f));
    }
    // Vlastní připojení (ne tenant_pdo), ať jich nástroj nedrží tisíc otevřených.
    $p = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $p->exec('PRAGMA synchronous = OFF');
    $p->beginTransaction();
    $p->exec("UPDATE users SET email = replace(email, '@example.cz', '@$slug.example.cz')");
    $p->prepare("UPDATE users SET email = ?, password_hash = ? WHERE role = 'admin'")->execute(["vybor@$slug.example.cz", $hash]);
    $set = $p->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?,?)');
    foreach (['ico' => $ico($i), 'site_name' => $name, 'site_title' => $name, 'mail_from' => "vybor@$slug.example.cz", 'last_daily' => date('Y-m-d')] as $k => $v) {
        $set->execute([$k, $v]);
    }
    $p->commit();
    $p = null;
    // 5 % platí Premium, 15 % Standard, 5 % zkouší, 2 % po splatnosti, 3 % pozastavené, zbytek Zdarma.
    $r = $i % 100;
    [$plan, $paid, $trial] = $r < 5 ? ['premium', $day(20 + $i % 300), ''] : ($r < 20 ? ['standard', $day(20 + $i % 300), ''] : ($r < 25 ? ['', '', $day(5 + $i % 20)] : ($r < 27 ? ['standard', $day(-5), ''] : ['', '', ''])));
    pq('INSERT INTO tenants (slug, name, title, "full", address, created_at, billing, trial_ends, paid_until, plan, owner_name, owner_email, active) VALUES (?,?,?,?,?,?,1,?,?,?,?,?,?)',
        [$slug, $name, $name, $name, substr($name, 5), $day(-($i % 700)) . ' 10:00:00', $trial, $paid, $plan, 'Předseda ' . $i, "vybor@$slug.example.cz", $r >= 97 ? 0 : 1]);
    if ($paid !== '') {
        pq("INSERT INTO payments (tenant, vs, amount, months, status, created_at, paid_at, period_from, period_to) VALUES (?,?,?,12,?,?,?,?,?)",
            [$slug, (string) (2600000 + $i), $plan === 'premium' ? 4490 : 1990, $r % 10 === 3 ? 'claimed' : 'paid', $day(-60) . ' 10:00:00', $r % 10 === 3 ? null : $day(-55) . ' 10:00:00', $day(-55), $paid]);
    }
    if ($i % 25 === 0) {
        pq('INSERT INTO tenant_notices (tenant, tenant_name, at, kind, email, sent, subject) VALUES (?,?,?,?,?,1,?)', [$slug, $name, $day(-3) . ' 10:00:00', 'soon', "vybor@$slug.example.cz", 'Blíží se konec období']);
    }
}
foreach ($templates as $tpl) {
    pq('DELETE FROM tenants WHERE slug = ?', [$tpl]);
}
platform_db()->commit();
foreach ($templates as $tpl) {
    tenant_delete_storage($tpl);
}
pset_save('last_daily', date('Y-m-d'));
pset_save('cron_last', (string) time());
printf("Hotovo: %d domů za %.1f s ve složce %s\nSprávce konzole: spravce@example.cz, výbor: vybor@dum-0001.example.cz, soused: soused0@dum-0001.example.cz, heslo: %s\n", $count, microtime(true) - $start, $store, ZATEZ_HESLO);
