<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Ceny edic od 2027 (rozhodnutí 11/2026): Standard 990 Kč, Premium 1 990 Kč ročně (bez DPH). */
final class PricesTest extends TestCase
{
    public function testDefaultPrices(): void
    {
        $this->assertSame('990', PLATFORM_DEFAULTS['price_standard']);
        $this->assertSame('1990', PLATFORM_DEFAULTS['price_premium']);
        $this->assertSame(['300', '300', '300'], [PLATFORM_DEFAULTS['referral_welcome'], PLATFORM_DEFAULTS['referral_welcome_premium'], PLATFORM_DEFAULTS['referral_reward']]);
        $this->assertSame([300, 300], [PROMOTER_DISCOUNT, PROMOTER_DISCOUNT_PREMIUM]);
        $this->assertSame(['0', '15', '100'], [PLATFORM_DEFAULTS['lim_free_ai'], PLATFORM_DEFAULTS['lim_standard_ai'], PLATFORM_DEFAULTS['lim_premium_ai']]);
    }

    public function testFreshPlatformUsesNewPrices(): void
    {
        $old = [pset('price_standard'), pset('price_premium')];
        try {
            pq("DELETE FROM platform_settings WHERE key IN ('price_standard', 'price_premium')");
            pset('__reset');
            $this->assertSame(990, edition_price('standard'));
            $this->assertSame(1990, edition_price('premium'));
            $this->assertSame(0, edition_price('free'));
        } finally {
            pset_save('price_standard', $old[0]);
            pset_save('price_premium', $old[1]);
        }
    }

    public function testMigrationLowersOnlyOldDefaultPrices(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE platform_settings (key TEXT PRIMARY KEY, value TEXT)');
        $pdo->exec("INSERT INTO platform_settings VALUES ('price_standard', '2990'), ('price_premium', '5990')");
        platform_prices_2026_11($pdo);
        $this->assertSame(['price_premium' => '4490', 'price_standard' => '1990'], $pdo->query('SELECT key, value FROM platform_settings ORDER BY key')->fetchAll(PDO::FETCH_KEY_PAIR));

        // Vlastní ceny provozovatele zůstanou.
        $pdo->exec("UPDATE platform_settings SET value = '2490' WHERE key = 'price_standard'");
        $pdo->exec("UPDATE platform_settings SET value = '6990' WHERE key = 'price_premium'");
        platform_prices_2026_11($pdo);
        $this->assertSame(['price_premium' => '6990', 'price_standard' => '2490'], $pdo->query('SELECT key, value FROM platform_settings ORDER BY key')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Stejná sleva v obou edicích se nerozepisuje („300 Kč na Standard nebo 300 Kč na Premium“ → „300 Kč“). */
    public function testWelcomeTextCollapsesEqualDiscounts(): void
    {
        $this->assertSame('300' . "\u{a0}" . 'Kč', welcome_text(300, 300));
        $this->assertSame('500' . "\u{a0}" . 'Kč na Standard nebo 1' . "\u{a0}" . '000' . "\u{a0}" . 'Kč na Premium', welcome_text(500, 1000));
        $this->assertSame('', welcome_text(0, 0));
    }

    /** Od 12/2026 převod obsahu za Vás zdarma v každé edici (ne výhoda Premium, ne placená služba); Premium má neomezená hlasování. */
    public function testPremiumMigrationFreeAndUnlimitedPolls(): void
    {
        $future = date('Y-m-d', strtotime('+100 day'));
        foreach ([['plan' => 'premium', 'paid_until' => $future], ['plan' => 'standard', 'paid_until' => $future], ['plan' => '', 'paid_until' => ''], null] as $t) {
            $this->assertSame(0, migration_price($t));
        }
        $root = dirname(__DIR__, 2);
        $this->assertStringNotContainsString('Převod obsahu za Vás zdarma', (string) file_get_contents($root . '/app/views/platform/_editions.php'));
        $this->assertStringNotContainsString('převod obsahu za Vás zdarma', (string) file_get_contents($root . '/app/views/platform/landing.php'));
        $this->assertStringNotContainsString('převod obsahu ze staršího webu', pset('terms'), 'v podmínkách už není jako placená služba');
        $this->assertSame('0', PLATFORM_DEFAULTS['lim_premium_polls'], '0 = neomezeně');
    }
}
