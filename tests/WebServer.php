<?php
declare(strict_types=1);

namespace Tests;

/** Test stránek přes skutečný HTTP server nad dočasnou platformou: přihlášení a cookies pro každou adresu zvlášť. */
trait WebServer
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;
    private static bool $admin = false;
    /** @var array<string, array<string, string>> */
    private array $cookies = [];

    private static function serverStart(): void
    {
        self::$admin = (int) pq('SELECT COUNT(*) FROM super_admins')->fetchColumn() === 0;
        if (self::$admin) {   // bez účtu provozovatele web služby jen nabízí instalaci
            pq("INSERT INTO super_admins (email, name, password_hash, created_at) VALUES ('obory@example.cz', 'Zkouška', 'x', '2026-12-27 00:00:00')");
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $env = array_diff_key(getenv(), ['SVJ_TENANT' => 1]);
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, 'index.php'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, dirname(__DIR__), $env);
        for ($i = 0; $i < 100 && !($c = @fsockopen('127.0.0.1', self::$port)); $i++) {
            usleep(50000);
        }
    }
    private static function serverStop(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
        pq("DELETE FROM super_admins WHERE email = 'obory@example.cz'");
    }

    /** @return array{int, string, string} stav, přesměrování, tělo */
    private function request(string $host, string $path, ?array $post = null): array
    {
        $jar = $this->cookies[$host] ?? [];
        $head = "Host: $host\r\nX-Forwarded-Proto: https\r\nConnection: close\r\nUser-Agent: Mozilla/5.0 Chrome/140\r\nCookie: " . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar)) . "\r\n";
        if ($post !== null) {
            $head .= "Content-Type: application/x-www-form-urlencoded\r\nOrigin: https://$host\r\n";
        }
        $body = (string) file_get_contents('http://127.0.0.1:' . self::$port . $path, false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => $head,
            'content' => http_build_query($post ?? []), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]));
        $location = '';
        foreach ($http_response_header as $h) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
                $this->cookies[$host][$m[1]] = $m[2];
            } elseif (preg_match('/^Location: (.+)$/i', $h, $m)) {
                $location = trim($m[1]);
            }
        }
        return [(int) explode(' ', $http_response_header[0])[1], $location, $body];
    }

    private function csrf(string $html): string
    {
        $this->assertSame(1, preg_match('/name="_?csrf[^"]*" value="([^"]+)"/', $html, $m));
        return $m[1];
    }

    /** Otevře stránku s formulářem a odešle ho i s bezpečnostním klíčem. */
    private function submit(string $host, string $page, array $fields, ?string $action = null): array
    {
        $html = $this->request($host, $page)[2];
        preg_match('/name="(_?csrf[^"]*)"/', $html, $m);
        return $this->request($host, $action ?? $page, [$m[1] ?? '_csrf' => $this->csrf($html)] + $fields);
    }
}
