<?php
declare(strict_types=1);

/*
 * Denní sken zranitelností: složí výsledek a pošle ho do konzole. Spouští workflow sken.yml:
 *   php tools/sken/sken.php <složka s kódem produkce> <semgrep.json> <audit.json>
 * Adresa příjmu je v proměnné CRON_URL (secret). Bez ní, nebo s --tisk, jen vypíše výsledek (pro vlastní počítač,
 * v Actions nepoužívat: výpisy jsou veřejné).
 */
require __DIR__ . '/sken_lib.php';

$print = in_array('--tisk', $argv, true);
[$root, $semgrep, $audit] = array_slice(array_values(array_filter($argv, fn($a) => $a !== '--tisk')), 1) + ['.', '', ''];
$json = fn(string $f): ?array => is_file($f) && is_array($d = json_decode((string) file_get_contents($f), true)) ? $d : null;

/** Jeden požadavek; přesměrování se nesleduje. */
$http = function (string $url, ?string $body = null, int $timeout = 30): array {
    $headers = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $timeout, CURLOPT_CERTINFO => true, CURLOPT_USERAGENT => 'spolecnyweb-sken/1.0 (bot)',
        CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers): int {
            if (str_starts_with($line, 'HTTP/')) {
                $headers = [];
            } elseif (count($p = explode(':', $line, 2)) === 2) {
                $headers[strtolower(trim($p[0]))][] = trim($p[1]);
            }
            return strlen($line);
        }] + ($body !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json']] : []));
    $text = curl_exec($ch);
    $until = strtotime((string) (curl_getinfo($ch, CURLINFO_CERTINFO)[0]['Expire date'] ?? ''));
    return ['code' => $text === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => $headers, 'cert_until' => $until ?: null, 'body' => (string) $text];
};
/** Čtení webu: šetrně (půl sekundy mezi požadavky), po výpadku jeden další pokus. */
$get = function (string $url) use ($http): array {
    usleep(500000);
    $r = $http($url);
    if ($r['code'] === 0 || $r['code'] >= 500) {
        sleep(10);
        $r = $http($url);
    }
    return $r;
};

$packages = sken_packages($root);
$osv = $packages ? json_decode($http('https://api.osv.dev/v1/querybatch', (string) json_encode(sken_osv_query($packages)))['body'], true) : null;
$parts = [
    'kod' => sken_code($json($semgrep), $root, require __DIR__ . '/posouzeno.php'),
    'knihovny' => sken_libraries($json($audit), $json($root . '/composer.lock'), $packages, is_array($osv) ? $osv : null),
    'web' => sken_web($get, 'spolecnyweb.cz', 'demo.spolecnyweb.cz'),
];
$url = rtrim((string) getenv('CRON_URL'), '/');
if ($print || $url === '') {
    echo $print ? json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n" : "Chybí secret CRON_URL, výsledek není kam poslat.\n";
    exit($print ? 0 : 1);
}
// Do veřejného výpisu jen rozsah a zda část proběhla celá, nikdy nálezy ani jejich počet.
echo implode("\n", array_map(fn($k, $p) => "$k: zkontrolováno {$p['checked']}, " . ($p['ok'] ? 'proběhlo celé' : 'NEPROBĚHLO CELÉ'), array_keys($parts), $parts)) . "\n";
$r = $http($url . '/sken', (string) json_encode(['parts' => $parts], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 60);
if ($r['code'] !== 200 && !is_file($root . '/app/ext/sken_lib.php')) {
    echo "Web v produkci příjem skenu ještě nemá (přijde s dalším nasazením).\n";
    exit(0);
}
if ($r['code'] !== 200) {
    echo 'Výsledek se nepodařilo uložit (HTTP ' . $r['code'] . ").\n";
    exit(1);
}
echo "Výsledek je v konzoli → Provoz → Sken zranitelností.\n";
exit(array_filter($parts, fn($p) => !$p['ok']) ? 1 : 0);
