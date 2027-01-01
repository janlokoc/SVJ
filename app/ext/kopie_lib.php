<?php
declare(strict_types=1);

/*
 * Druhá kopie záloh mimo hosting (rozhodnutí provozovatele 30. 12. 2026): úložiště Cloudflare R2 omezené na Evropskou unii, zdarma do 10 GB.
 * Zálohu sestaví backup_build(), server ji zašifruje veřejným klíčem age (formát age-encryption.org/v1) a po částech odešle
 * přes rozhraní S3. Soukromý klíč má jen provozovatel: ani úložiště, ani tento server hotovou zálohu nepřečte. Rozšifrování: `age -d -i klíč`.
 *
 * Hosting utne požadavek asi po 20 s, proto jde práce po krocích (kopie_step): sestavit a zašifrovat, potom odesílat, dokud je čas.
 * Kroky spouští plánovač (/cron/<klíč>/kopie, workflow Denní úlohy webů); GitHub přitom žádná data nedostane.
 * V kopii jsou jen domy, kterým už platí oznámená nebo předem odsouhlasená změna smlouvy (dpaz_house_from(…, 'r2')), a ukázkové domy.
 *
 * Nastavení: storage/config.php → 'zaloha_r2' => ['account', 'bucket', 'key_id', 'secret', 'age' (veřejný klíč age1…)].
 */

const KOPIE_KEEP_DAYS = 30;
/** Do kolika bajtů se kopie musejí vejít (zdarma je 10 GB); nad to se mažou nejstarší. */
const KOPIE_MAX_BYTES = 9_000_000_000;
/** Velikost jedné části odesílání (S3 chce nejméně 5 MB a všechny stejné kromě poslední). */
const KOPIE_PART = 8 * 1024 * 1024;
const KOPIE_SECONDS = 10.0;
/** Po kolika hodinách bez nové kopie konzole upozorní. */
const KOPIE_LATE_HOURS = 50;

/** Nastavení úložiště, nebo null. */
function kopie_config(): ?array
{
    $c = (array) (app_config()['zaloha_r2'] ?? []);
    foreach (['account', 'bucket', 'key_id', 'secret', 'age'] as $k) {
        if (!is_string($c[$k] ?? null) || trim($c[$k]) === '') {
            return null;
        }
        $c[$k] = trim($c[$k]);
    }
    return preg_match('/^[0-9a-f]{32}$/', $c['account']) && preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', $c['bucket']) && age_recipient($c['age']) !== null ? $c : null;
}

// ---------- Šifrování age ----------

/** Veřejný klíč age1… (bech32) jako 32 bajtů, nebo null, když nesedí tvar či kontrolní součet. */
function age_recipient(string $s): ?string
{
    $s = strtolower($s);
    if (!preg_match('/^age1([qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58})$/', $s, $m)) {
        return null;
    }
    $data = array_map(fn($c) => (int) strpos('qpzry9x8gf2tvdw0s3jn54khce6mua7l', $c), str_split($m[1]));
    $chk = 1;
    foreach (array_merge([3, 3, 3, 0, ord('a') & 31, ord('g') & 31, ord('e') & 31], $data) as $v) {
        $top = $chk >> 25;
        $chk = (($chk & 0x1ffffff) << 5) ^ $v;
        foreach ([0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3] as $i => $g) {
            $chk ^= ($top >> $i) & 1 ? $g : 0;
        }
    }
    if ($chk !== 1) {
        return null;
    }
    $bits = implode('', array_map(fn($v) => str_pad(decbin($v), 5, '0', STR_PAD_LEFT), array_slice($data, 0, -6)));
    return implode('', array_map(fn($b) => chr((int) bindec($b)), str_split(substr($bits, 0, 256), 8)));
}
/** Zašifruje soubor $in do $out pro veřejný klíč age. */
function age_encrypt_file(string $in, string $out, string $recipient): void
{
    $pub = age_recipient($recipient);
    $r = @fopen($in, 'rb');
    $w = @fopen($out, 'wb');
    if ($pub === null || !$r || !$w) {
        throw new RuntimeException('Zálohu nejde zašifrovat.');
    }
    $b64 = fn(string $s) => rtrim(base64_encode($s), '=');
    $fileKey = random_bytes(16);
    $secret = random_bytes(32);
    $eph = sodium_crypto_scalarmult_base($secret);
    $wrap = hash_hkdf('sha256', sodium_crypto_scalarmult($secret, $pub), 32, 'age-encryption.org/v1/X25519', $eph . $pub);
    $head = "age-encryption.org/v1\n-> X25519 " . $b64($eph) . "\n" . $b64(sodium_crypto_aead_chacha20poly1305_ietf_encrypt($fileKey, '', str_repeat("\0", 12), $wrap)) . "\n---";
    $nonce = random_bytes(16);
    $key = hash_hkdf('sha256', $fileKey, 32, 'payload', $nonce);
    $ok = fwrite($w, $head . ' ' . $b64(hash_hmac('sha256', $head, hash_hkdf('sha256', $fileKey, 32, 'header'), true)) . "\n" . $nonce) !== false;
    $chunk = (string) stream_get_contents($r, 65536);
    for ($i = 0; $ok; $i++) {
        $next = (string) stream_get_contents($r, 65536);
        $data = sodium_crypto_aead_chacha20poly1305_ietf_encrypt($chunk, '', "\0\0\0" . pack('J', $i) . ($next === '' ? "\1" : "\0"), $key);
        $ok = fwrite($w, $data) === strlen($data);
        if ($next === '') {
            break;
        }
        $chunk = $next;
    }
    fclose($r);
    if (!fclose($w) || !$ok) {
        throw new RuntimeException('Zašifrovanou zálohu nejde uložit, nejspíš došlo místo.');
    }
}

// ---------- Úložiště (S3) ----------

/** Hlavičky podepsaného požadavku (AWS Signature v4). $query musí být seřazené pole. */
function kopie_sign(array $c, string $host, string $method, string $path, array $query, string $hash, string $time, string $region = 'auto'): array
{
    $day = substr($time, 0, 8);
    $canonical = "$method\n$path\n" . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . "\nhost:$host\nx-amz-content-sha256:$hash\nx-amz-date:$time\n\nhost;x-amz-content-sha256;x-amz-date\n$hash";
    $scope = "$day/$region/s3/aws4_request";
    $key = 'AWS4' . $c['secret'];
    foreach ([$day, $region, 's3', 'aws4_request'] as $part) {
        $key = hash_hmac('sha256', $part, $key, true);
    }
    $sig = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$time\n$scope\n" . hash('sha256', $canonical), $key);
    return ["x-amz-date: $time", "x-amz-content-sha256: $hash", "Authorization: AWS4-HMAC-SHA256 Credential={$c['key_id']}/$scope,SignedHeaders=host;x-amz-content-sha256;x-amz-date,Signature=$sig"];
}
/** Požadavek na úložiště; vrací [HTTP kód, tělo, ETag, délka]. V testech ho nahradí $GLOBALS['KOPIE_HTTP']. */
function kopie_http(array $c, string $method, string $name = '', array $query = [], string $body = ''): array
{
    if (isset($GLOBALS['KOPIE_HTTP'])) {
        return $GLOBALS['KOPIE_HTTP']($method, $name, $query, $body);
    }
    ksort($query);
    $host = $c['account'] . '.eu.r2.cloudflarestorage.com';   // adresa pro úložiště omezené na EU; jiná k němu nepustí
    $path = '/' . $c['bucket'] . ($name !== '' ? '/' . rawurlencode($name) : '');
    $etag = '';
    $ch = curl_init("https://$host$path" . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''));
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_HTTPHEADER => array_merge(kopie_sign($c, $host, $method, $path, $query, hash('sha256', $body), gmdate('Ymd\THis\Z')), ['Content-Type:', 'Expect:']),
        CURLOPT_HEADERFUNCTION => function ($ch, string $h) use (&$etag): int {
            if (stripos($h, 'etag:') === 0) {
                $etag = trim(substr($h, 5));
            }
            return strlen($h);
        }]);
    if ($method === 'PUT' || $method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $res = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $res, $etag, (int) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD_T)];
}
/** Požadavek, který musí projít; jinak výjimka se srozumitelným důvodem (bez klíčů a bez těla odpovědi). */
function kopie_call(array $c, string $method, string $name = '', array $query = [], string $body = ''): array
{
    $r = kopie_http($c, $method, $name, $query, $body);
    if ($r[0] < 200 || $r[0] > 299) {
        throw new RuntimeException(match (true) {
            $r[0] === 0 => 'Server se k úložišti nedostal. Hosting možná nedovolí spojení ven, nebo úložiště neodpovídá.',
            $r[0] === 403 || $r[0] === 401 => 'Úložiště odmítlo přístupové údaje. Zkontrolujte key_id, secret a oprávnění Object Read & Write.',
            $r[0] === 404 => 'Úložiště s tímto názvem neexistuje, nebo nemá nastavenou oblast EU.',
            default => 'Úložiště odpovědělo chybou ' . $r[0] . '.',
        });
    }
    return $r;
}
/** Uložené zálohy: [název => velikost], od nejstarší. */
function kopie_list(array $c): array
{
    $xml = @simplexml_load_string(kopie_call($c, 'GET', '', ['list-type' => '2', 'prefix' => 'zaloha-'])[1], SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false) {
        throw new RuntimeException('Seznam záloh z úložiště nejde přečíst.');
    }
    $out = [];
    foreach ($xml->Contents as $o) {
        if (preg_match('/^zaloha-\d{4}-\d\d-\d\d\.zip\.age$/', (string) $o->Key)) {
            $out[(string) $o->Key] = (int) (string) $o->Size;
        }
    }
    ksort($out);
    return $out;
}
/** Smaže kopie starší než KOPIE_KEEP_DAYS dní a nejstarší nad KOPIE_MAX_BYTES; poslední nechá vždy. Vrací, co zbylo. */
function kopie_prune(array $c, ?int $now = null): array
{
    $all = kopie_list($c);
    $limit = 'zaloha-' . date('Y-m-d', strtotime('-' . KOPIE_KEEP_DAYS . ' days', $now ?? time())) . '.zip.age';
    foreach (array_keys($all) as $name) {
        if (count($all) > 1 && ($name < $limit || array_sum($all) > KOPIE_MAX_BYTES)) {
            kopie_call($c, 'DELETE', $name);
            unset($all[$name]);
        }
    }
    return $all;
}

// ---------- Kroky ----------

function kopie_work_file(): string
{
    return rtrim(ROOT_STORAGE, '/') . '/tmp/kopie.json';
}
/** Domy, jejichž data do kopie nesmějí: změna smlouvy jim ještě neplatí. */
function kopie_excluded(): array
{
    return array_values(array_filter(pq('SELECT slug FROM tenants WHERE demo = 0 ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN), function ($slug) {
        $from = dpaz_house_from((string) $slug, 'r2');
        return $from === '' || $from > date('Y-m-d');
    }));
}
/**
 * Co se do kopie nedá: složky domů kromě těch, kterým změna platí (i zbytek po zrušeném webu, který v tabulce není),
 * a dokud některý dům chybí, také společná schránka došlých e-mailů. Dostane cestu od storage/.
 */
function kopie_leave(array $skip): callable
{
    $ok = array_diff(array_map(strval(...), pq('SELECT slug FROM tenants')->fetchAll(PDO::FETCH_COLUMN)), $skip);
    return fn(string $rel): bool => preg_match('~^tenants/([^/]+)/~', $rel, $m) ? !in_array($m[1], $ok, true) : ($skip && str_starts_with($rel, 'inbound/'));
}
/** Od kdy se kopie ukládají: den účinnosti oznámené změny, nebo první souhlas domu předem; '' = zatím nic. */
function kopie_from(): string
{
    $days = array_filter([dpaz_from('r2'), ...array_map(fn($s) => dpaz_agreed((string) $s, 'r2'), array_keys(dpaz_r2_agreed()))], fn($d) => $d !== '');
    return $days ? min($days) : '';
}
/** Může se kopie dělat? Úložiště je nastavené a změna smlouvy už aspoň jednomu domu platí. */
function kopie_on(): bool
{
    return kopie_config() !== null && kopie_from() !== '' && kopie_from() <= date('Y-m-d');
}
/** Poslední hotová kopie: ['at', 'bytes', 'count', 'total', 'excluded'], nebo null. */
function kopie_state(): ?array
{
    $s = json_decode(pset('kopie_state'), true);
    return is_array($s) && !empty($s['at']) ? $s : null;
}
/** Má konzole upozornit, že kopie nevznikají? Vrací důvod, nebo ''. */
function kopie_problem(): string
{
    if (!kopie_on()) {
        return '';
    }
    $last = max((int) (kopie_state()['at'] ?? 0), (int) strtotime(kopie_from()));
    return $last > time() - KOPIE_LATE_HOURS * 3600 ? '' : (pset('kopie_error') !== '' ? pset('kopie_error') : 'Plánovač kopii nespustil, nebo ji nestihl dokončit.');
}
/**
 * Jeden krok dnešní kopie. Vrací 'hotovo' (dnes už nic nezbývá), 'dál' (zavolat znovu), nebo 'vypnuto'.
 * Chybu uloží pro konzoli a vyhodí dál; rozdělané odesílání zůstane a příští krok v něm pokračuje.
 */
function kopie_step(float $seconds = KOPIE_SECONDS): string
{
    if (!kopie_on()) {
        return 'vypnuto';
    }
    $c = kopie_config();
    $dir = dirname(kopie_work_file());
    @mkdir($dir, 0775, true);
    $lock = fopen($dir . '/kopie.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return 'dál';
    }
    try {
        $name = 'zaloha-' . date('Y-m-d') . '.zip.age';
        $w = is_file(kopie_work_file()) ? json_decode((string) file_get_contents(kopie_work_file()), true) : null;
        if (!is_array($w) || $w['name'] !== $name || !is_file($w['file']) || filesize($w['file']) !== $w['size']) {
            kopie_cleanup($c, is_array($w) ? $w : null);
            if (date('Y-m-d', (int) (kopie_state()['at'] ?? 0)) === date('Y-m-d')) {
                return 'hotovo';
            }
            $skip = kopie_excluded();
            $zip = backup_build(kopie_leave($skip));
            $file = $dir . '/kopie-' . bin2hex(random_bytes(6)) . '.age';
            try {
                age_encrypt_file($zip, $file, $c['age']);
            } catch (Throwable $e) {
                @unlink($file);
                throw $e;
            } finally {
                @unlink($zip);
            }
            kopie_save(['name' => $name, 'file' => $file, 'size' => filesize($file), 'id' => '', 'parts' => [], 'excluded' => count($skip)]);
            return 'dál';
        }
        $end = microtime(true) + $seconds;
        if ($w['id'] === '') {
            $w['id'] = preg_match('~<UploadId>([^<]+)</UploadId>~', kopie_call($c, 'POST', $name, ['uploads' => ''])[1], $m) ? html_entity_decode($m[1]) : '';
            if ($w['id'] === '') {
                throw new RuntimeException('Úložiště nezačalo příjem zálohy.');
            }
            kopie_save($w);
        }
        $total = (int) ceil($w['size'] / KOPIE_PART);
        $f = fopen($w['file'], 'rb');
        while (count($w['parts']) < $total) {
            if (microtime(true) > $end) {
                fclose($f);
                return 'dál';
            }
            fseek($f, count($w['parts']) * KOPIE_PART);
            $w['parts'][] = kopie_call($c, 'PUT', $name, ['partNumber' => (string) (count($w['parts']) + 1), 'uploadId' => $w['id']], (string) stream_get_contents($f, KOPIE_PART))[2];
            kopie_save($w);
        }
        fclose($f);
        $xml = '';
        foreach ($w['parts'] as $i => $etag) {
            $xml .= '<Part><PartNumber>' . ($i + 1) . '</PartNumber><ETag>' . htmlspecialchars($etag, ENT_XML1 | ENT_NOQUOTES) . '</ETag></Part>';
        }
        $done = kopie_call($c, 'POST', $name, ['uploadId' => $w['id']], "<CompleteMultipartUpload>$xml</CompleteMultipartUpload>");
        // S3 může chybu dokončení poslat i s kódem 200; rozhoduje, zda soubor v úložišti opravdu je a má správnou velikost.
        if (str_contains($done[1], '<Error>') || (kopie_list($c)[$name] ?? 0) !== $w['size']) {
            kopie_cleanup($c, $w);
            throw new RuntimeException('Záloha v úložišti není celá, příště se odešle znovu.');
        }
        @unlink($w['file']);
        @unlink(kopie_work_file());
        $all = [$name => $w['size']];
        pset_save('kopie_state', (string) json_encode(['at' => time(), 'bytes' => $w['size'], 'count' => 1, 'total' => $w['size'], 'excluded' => $w['excluded']]));
        $all = kopie_prune($c);
        pset_save('kopie_state', (string) json_encode(['at' => time(), 'bytes' => $w['size'], 'count' => count($all), 'total' => array_sum($all), 'excluded' => $w['excluded']]));
        pset_save('kopie_error', '');
        return 'hotovo';
    } catch (Throwable $e) {
        pset_save('kopie_error', $e->getMessage());
        throw $e;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
function kopie_save(array $w): void
{
    file_put_contents(kopie_work_file(), json_encode($w), LOCK_EX);
}
/** Zahodí rozdělané odesílání (jiný den, chybějící soubor) i zbylé zašifrované soubory. */
function kopie_cleanup(array $c, ?array $w): void
{
    if (($w['id'] ?? '') !== '') {
        kopie_http($c, 'DELETE', $w['name'], ['uploadId' => $w['id']]);
    }
    foreach (glob(dirname(kopie_work_file()) . '/kopie-*.age') ?: [] as $f) {
        @unlink($f);
    }
    @unlink(kopie_work_file());
}
/** Vyzkouší úložiště na malém souboru bez osobních údajů: zašifrovat, uložit, najít, smazat. Vrací chybu, nebo null. */
function kopie_try(): ?string
{
    if (!($c = kopie_config())) {
        return 'V config.php chybí část zaloha_r2, nebo v ní některý údaj nemá správný tvar.';
    }
    $in = (string) tempnam(sys_get_temp_dir(), 'kopie');
    try {
        file_put_contents($in, "Zkouška úložiště záloh\n");
        age_encrypt_file($in, $in . '.age', $c['age']);
        $data = (string) file_get_contents($in . '.age');
        kopie_call($c, 'PUT', 'zkouska.txt.age', [], $data);
        $back = kopie_call($c, 'GET', 'zkouska.txt.age')[1];
        kopie_call($c, 'DELETE', 'zkouska.txt.age');
        kopie_list($c);
        return $back === $data ? null : 'Úložiště vrátilo jiný soubor, než jsme uložili.';
    } catch (Throwable $e) {
        return $e->getMessage();
    } finally {
        @unlink($in);
        @unlink($in . '.age');
    }
}
