<?php
// Unit testy běží nad dočasnou kopií platformy s jedním ukázkovým domem („dum“, edice Premium bez placení).
// Každé spuštění začíná s čistými daty; e-maily se zachytávají do souboru (viz TestCase::mails()).
declare(strict_types=1);

$root = dirname(__DIR__);
$store = sys_get_temp_dir() . '/svj-unit-' . bin2hex(random_bytes(4));
mkdir($store, 0700, true);
// SVJ_TEST_DB=mysql: databáze domů běží na MySQL/MariaDB jako v produkci (platforma zůstává v SQLite i tam).
// Připojení: SVJ_TEST_MYSQL_HOST/PORT/USER/PASSWORD. Každé spuštění (i každý test v samostatném procesu) má vlastní
// databáze s náhodnou předponou svjtest_…; na konci se smažou, zbytky přerušených běhů starší 2 hodin se smažou na začátku.
$testDb = null;
if (getenv('SVJ_TEST_DB') === 'mysql') {
    $testDb = ['driver' => 'mysql', 'host' => getenv('SVJ_TEST_MYSQL_HOST') ?: '127.0.0.1', 'port' => (int) (getenv('SVJ_TEST_MYSQL_PORT') ?: 3306),
        'name' => 'svjtest_' . bin2hex(random_bytes(4)) . '_{tenant}', 'user' => getenv('SVJ_TEST_MYSQL_USER') ?: 'root', 'password' => (string) getenv('SVJ_TEST_MYSQL_PASSWORD')];
    $testDbServer = static fn(): PDO => new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $testDb['host'], $testDb['port']), $testDb['user'], $testDb['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $testDbDrop = static function (PDO $server, string $like, bool $staleOnly) {
        $sql = "SELECT s.SCHEMA_NAME FROM information_schema.SCHEMATA s WHERE s.SCHEMA_NAME LIKE " . $server->quote($like);
        if ($staleOnly) {
            // jen databáze s tabulkami a bez čerstvé tabulky – právě zakládanou databázi souběžného běhu nechá být
            $sql .= ' AND EXISTS (SELECT 1 FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA = s.SCHEMA_NAME)'
                . ' AND NOT EXISTS (SELECT 1 FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA = s.SCHEMA_NAME AND t.CREATE_TIME > NOW() - INTERVAL 2 HOUR)';
        }
        foreach ($server->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $server->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '', $name) . '`');
        }
    };
    try {
        $testDbDrop($testDbServer(), 'svjtest\\_%', true);
    } catch (PDOException $e) {
        fwrite(STDERR, "MySQL pro testy není dostupná: " . $e->getMessage() . "\n");
        exit(1);
    }
    $testDbLike = str_replace(['_', '{tenant}'], ['\\_', '%'], $testDb['name']);
    register_shutdown_function(function () use ($testDbServer, $testDbDrop, $testDbLike) {
        try {
            $testDbDrop($testDbServer(), $testDbLike, false);
        } catch (Throwable $e) {
        }
    });
}
define('SVJ_TEST_CONFIG', ['platform' => ['domain' => 'test.invalid'], 'ai' => ['api_key' => '']] + ($testDb ? ['db' => $testDb] : []));
file_put_contents($store . '/config.php', "<?php\nreturn " . var_export(SVJ_TEST_CONFIG, true) . ";\n");
putenv('SVJ_STORAGE=' . $store);
putenv('SVJ_MAIL_CAPTURE=' . $store . '/mail.jsonl');
putenv('SVJ_TENANT=');
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/setup.php') . ' 2>&1', $out, $rc);
if ($rc !== 0) {
    fwrite(STDERR, "Příprava testů selhala:\n" . implode("\n", $out) . "\n");
    exit(1);
}
putenv('SVJ_TENANT=dum');
$_SERVER['HTTP_HOST'] = 'dum.test.invalid';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/vendor/autoload.php';
require $root . '/app/lib.php';
require_once $root . '/app/slowlog_lib.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/WebServer.php';
// Testy počítají s výchozím stavem beta programu „vypnuto“; každý test si funkce zapíná sám
// (migrace platformy v29 je na nové databázi přepne do bety – ta má vlastní test v BetaMarkersTest).
pq("DELETE FROM platform_settings WHERE key LIKE 'beta\\_%' ESCAPE '\\'");
pset('__reset');
register_shutdown_function(function () use ($store) {
    exec('rm -rf ' . escapeshellarg($store));
});
