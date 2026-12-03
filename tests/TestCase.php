<?php
declare(strict_types=1);

namespace Tests;

/** Společný základ: přístup k zachyceným e-mailům a úklid stavu mezi testy. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** Zachycené e-maily od začátku testu: [['to', 'subject', 'body'], …]. */
    protected function mails(): array
    {
        $f = getenv('SVJ_MAIL_CAPTURE');
        if (!is_file($f)) {
            return [];
        }
        return array_map(fn($l) => json_decode($l, true), array_slice(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), $this->mailStart));
    }
    private int $mailStart = 0;
    private ?int $aiLedgerFrom = null;
    private static ?int $aiProcessFrom = null;

    /**
     * AI se na platformě od 12/2026 platí jen z kreditu služeb: test, který volá pomocníka, si dobije kredit domu.
     * Pohyby kreditu z testu se v tearDown smažou, aby neovlivnily testy kreditu.
     */
    protected function aiCredit(int $kc = 1000): void
    {
        if (!function_exists('credit_add') || !defined('TENANT')) {
            return;
        }
        $this->aiLedgerFrom ??= (int) pq('SELECT COALESCE(MAX(id), 0) FROM credit_ledger')->fetchColumn();
        credit_add(TENANT, $kc * 100, 'fix', 'test AI');
    }
    /**
     * Totéž pro test v samostatném procesu (náhradní klient AI): dobije kredit a po skončení procesu pohyby smaže.
     * Volá se až po zápisu config.php – dřívější práce s databází by načetla konfiguraci bez klíče.
     */
    protected static function aiCreditForProcess(int $kc = 1000): void
    {
        if (!function_exists('credit_add') || !defined('TENANT')) {
            return;
        }
        self::$aiProcessFrom ??= (int) pq('SELECT COALESCE(MAX(id), 0) FROM credit_ledger')->fetchColumn();
        credit_add(TENANT, $kc * 100, 'fix', 'test AI');
    }
    /** Kolikrát se v tomto testu strhla AI z kreditu (od 12/2026 místo počítadla použití v ceně edice). */
    protected static function aiCharges(): int
    {
        return (int) pq("SELECT COUNT(*) FROM credit_ledger WHERE tenant = ? AND kind = 'ai' AND id > ?", [TENANT, self::$aiProcessFrom ?? 0])->fetchColumn();
    }
    /** Vyčerpá kredit domu (náhrada za dřívější „vyčerpaný měsíční limit AI“). */
    protected static function aiNoCredit(): void
    {
        if (($h = credit_balance_h(TENANT)) > 0) {
            credit_charge(TENANT, $h, 'fix', 'test AI');
        }
    }
    protected function tearDown(): void
    {
        $from = $this->aiLedgerFrom ?? self::$aiProcessFrom;
        if ($from !== null) {
            pq('DELETE FROM credit_ledger WHERE id > ?', [$from]);
            $this->aiLedgerFrom = self::$aiProcessFrom = null;
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        $f = getenv('SVJ_MAIL_CAPTURE');
        $this->mailStart = is_file($f) ? count(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : 0;
        $_SESSION = [];
        $_POST = $_GET = [];
        // Funkce v betě se zkoušejí bez přístupů k cizím službám; připravenost (beta_ready) má vlastní test.
        $GLOBALS['BETA_READY_ALL'] = true;
        user(true);   // přihlášení z předchozího testu nesmí přetrvat
        // Hodinový limit fronty e-mailů počítá odeslané zprávy všech testů dohromady; bez úklidu by podle pořadí testů
        // (--order-by=random) hromadné zprávy v pozdějších testech začaly čekat ve frontě.
        if (function_exists('mailq_pdo')) {
            mailq_pdo()->exec('DELETE FROM mailq WHERE sent_at IS NOT NULL');
        }
    }
    /** Přihlásí uživatele (bez hesla) jako v požadavku webu. */
    protected function loginAs(string $role = 'admin'): array
    {
        $u = one('SELECT * FROM users WHERE role = ? AND active = 1 ORDER BY id LIMIT 1', [$role]);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);   // jinak ho user() odhlásí
        user(true);
        return $u;
    }
}
