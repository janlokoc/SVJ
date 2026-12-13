<?php
declare(strict_types=1);

// Webhooky (app/ext/webhook_lib.php): doručení po požadavku, který něco změnil, a adresa pro plánovač platformy.
// Správa je na stránce Administrace → API a napojení (app/ext/routes_api.php).

$hookAfter = function (float $budget): void {
    register_shutdown_function(function () use ($budget) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // další stránka téhož uživatele nečeká na doručení
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            function_exists('slow_log_bg') ? slow_log_bg('webhooky', fn() => hook_run($budget)) : hook_run($budget);
        } catch (Throwable $e) {
            error_log('SVJ web, webhooky: ' . $e->getMessage());
        }
    });
};
$hookLive = !support_mode() && empty($GLOBALS['DEMO']) && hook_any() && api_available();
// Po zápisu (formulář v administraci, hlášení závady, volání API): nové události odejdou hned, návštěvník na ně nečeká.
if ($hookLive && in_array($GLOBALS['METHOD'], ['POST', 'PUT', 'DELETE'], true) && !str_starts_with((string) $GLOBALS['PATH'], '/admin/api')) {
    $hookAfter(6.0);
}
// Plánovač platformy (hook_cron) otevírá tuto adresu u domů s webhooky; nejvýš jeden běh za 20 sekund, ať ji otevře kdokoli.
$route('GET', '/webhooky-beh', function () use ($hookLive, $hookAfter) {
    if ($hookLive && hook_run_due()) {
        $hookAfter(20.0);
    }
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    http_response_code(204);
    exit;
});
