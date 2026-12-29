<?php
// Zátěžový test: změří stránky a souběžnou zátěž nad smyšlenými domy ze zalozit.php. Jen pro místní server (viz README.md).
//   php tools/zatez/zmerit.php stranky|vstup|zatez [adresa=http://127.0.0.1:8080] [souběžně] [sekund]
declare(strict_types=1);

$mode = $argv[1] ?? 'stranky';
$base = rtrim($argv[2] ?? 'http://127.0.0.1:8080', '/');
$parallel = (int) ($argv[3] ?? 12);
$seconds = (int) ($argv[4] ?? 15);
const HLAVNI = 'zatez.test';
const HESLO = 'zkusebni-heslo-1';
if (!in_array(parse_url($base, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Zátěž se pouští jen na místní server, nikdy na hosting.\n");
    exit(1);
}
// Cookies relace mají příznak Secure a místní server běží po HTTP, proto si je drží skript sám: název => [cookie => hodnota].
$cookies = [];
$handle = function (string $host, string $path, string $jar = '', ?array $post = null) use ($base, &$cookies) {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: ' . $host], CURLOPT_TIMEOUT => 300, CURLOPT_PROXY => '', CURLOPT_USERAGENT => 'Mozilla/5.0 zatez',
        CURLOPT_ENCODING => '']);
    if ($jar !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($cookies[$jar] ?? []), $cookies[$jar] ?? [])));
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, string $line) use ($jar, &$cookies): int {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
                $cookies[$jar][$m[1]] = $m[2];
            }
            return strlen($line);
        });
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    return $ch;
};
$get = function (string $host, string $path, string $jar = '', ?array $post = null) use ($handle): array {
    $ch = $handle($host, $path, $jar, $post);
    $body = (string) curl_exec($ch);
    $r = ['code' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'ms' => curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, 'body' => $body, 'to' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
    return $r;
};
$login = function (string $host, string $page, string $action, string $email) use ($get): string {
    $jar = uniqid('relace');
    preg_match('/name="_csrf" value="([^"]+)"/', $get($host, $page, $jar)['body'], $m);
    $r = $get($host, $action, $jar, ['_csrf' => $m[1] ?? '', 'email' => $email, 'password' => HESLO]);
    if ($r['code'] !== 303 && $r['code'] !== 302) {
        fwrite(STDERR, "Přihlášení $email se nepovedlo (HTTP {$r['code']}).\n");
        exit(1);
    }
    return $jar;
};
$median = function (array $x): float { sort($x); return $x[intdiv(count($x), 2)]; };
$row = function (string $name, array $r, float $ms) {
    printf("%-34s HTTP %d  %8.0f ms  %7.0f kB\n", $name, $r['code'], $ms, strlen($r['body']) / 1024);
};

if ($mode === 'stranky') {
    $jar = $login(HLAVNI, '/sprava/', '/sprava/prihlaseni', 'spravce@example.cz');
    $paths = ['/sprava/prehled', '/sprava/'];
    preg_match_all('~href="(/sprava/[a-z-]+)"~', $get(HLAVNI, '/sprava/prehled', $jar)['body'], $m);
    $paths = array_unique(array_merge($paths, $m[1], ['/sprava/svj/dum-0005', '/provoz/shromazdeni', '/', '/registrace']));
    foreach ($paths as $p) {
        $t = [];
        for ($i = 0; $i < 3; $i++) {
            $t[] = ($r = $get(HLAVNI, $p, $jar))['ms'];
        }
        $row($p, $r, $median($t));
    }
    $house = $login('dum-0005.zatez.test', '/prihlaseni', '/prihlaseni', 'vybor@dum-0005.example.cz');
    foreach (['/', '/aktuality', '/dokumenty', '/zavady', '/admin', '/admin/uzivatele'] as $p) {
        $t = [];
        for ($i = 0; $i < 3; $i++) {
            $t[] = ($r = $get('dum-0005.zatez.test', $p, $house))['ms'];
        }
        $row('dům ' . $p, $r, $median($t));
    }
} elseif ($mode === 'vstup') {
    // Přihlášení na webu služby hledá e-mail ve všech domech: první, prostřední a poslední dům podle abecedy + neznámý e-mail.
    foreach (['dum-0001', 'dum-0500', 'dum-0950', 'dum-0996', 'nikdo'] as $slug) {
        $jar = uniqid('relace');
        preg_match('/name="_csrf" value="([^"]+)"/', $get(HLAVNI, '/prihlaseni', $jar)['body'], $m);
        $r = $get(HLAVNI, '/prihlaseni', $jar, ['_csrf' => $m[1] ?? '', 'email' => "vybor@$slug.example.cz", 'password' => HESLO]);
        $row('přihlášení ' . $slug, $r, $r['ms']);
        echo '   → ' . ($r['to'] !== '' ? parse_url($r['to'], PHP_URL_HOST) : trim(strip_tags(preg_match('~class="[^"]*(?:flash-error|errors?|form-error)[^"]*"[^>]*>(.*?)</~s', $r['body'], $e) ? $e[1] : '?'))) . "\n";
    }
} else {
    // Souběžní návštěvníci: náhodný dům, střídavě úvod, aktuality, dokumenty a přihlášený výbor.
    $houses = (int) (getenv('ZATEZ_DOMU') ?: 1000);
    $jars = [];
    for ($i = 1; $i <= 8; $i++) {
        $slug = 'dum-' . str_pad((string) (intdiv($houses, 9) * $i + 1), 4, '0', STR_PAD_LEFT);
        $jars[$slug] = $login("$slug.zatez.test", '/prihlaseni', '/prihlaseni', "vybor@$slug.example.cz");
    }
    $new = function () use ($handle, $houses, $jars) {
        if (random_int(1, 10) <= 4) {
            $slug = array_rand($jars);
            return $handle("$slug.zatez.test", ['/', '/admin', '/zavady', '/dokumenty'][random_int(0, 3)], $jars[$slug]);
        }
        return $handle('dum-' . str_pad((string) random_int(1, $houses), 4, '0', STR_PAD_LEFT) . '.zatez.test', ['/', '/aktuality', '/dokumenty', '/kontakty'][random_int(0, 3)]);
    };
    $mh = curl_multi_init();
    $times = $codes = [];
    for ($i = 0; $i < $parallel; $i++) {
        curl_multi_add_handle($mh, $new());
    }
    $start = microtime(true);
    do {
        curl_multi_exec($mh, $run);
        curl_multi_select($mh, 0.05);
        while ($info = curl_multi_info_read($mh)) {
            $code = curl_getinfo($info['handle'], CURLINFO_RESPONSE_CODE);
            $codes[$code] = ($codes[$code] ?? 0) + 1;
            $times[] = curl_getinfo($info['handle'], CURLINFO_TOTAL_TIME) * 1000;
            curl_multi_remove_handle($mh, $info['handle']);
            if (microtime(true) - $start < $seconds) {
                curl_multi_add_handle($mh, $new());
                $run = 1;
            }
        }
    } while ($run > 0);
    sort($times);
    $q = fn(float $p) => $times[(int) min(count($times) - 1, floor(count($times) * $p))];
    printf("%d souběžně: %.0f stránek/s · medián %.0f ms · 95 %% do %.0f ms · nejdelší %.0f ms · odpovědi %s\n", $parallel, count($times) / (microtime(true) - $start), $q(0.5), $q(0.95), end($times),
        json_encode($codes));
}
