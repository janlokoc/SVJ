<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Obchodní podmínky říkají o AI totéž co ceník: není v ceně edice, platí se z kreditu služeb (dřív „nad rámec použití v ceně edice“). */
final class TermsAiTest extends TestCase
{
    public function testDefaultTermsMatchPriceList(): void
    {
        $this->assertStringContainsString(PLATFORM_TERMS_AI_NEW, PLATFORM_TERMS);
        $this->assertStringNotContainsString('v ceně edice', PLATFORM_TERMS);
        $this->assertStringContainsString('Použití AI není v ceně žádné edice', PLATFORM_TERMS);
        $this->assertStringContainsString('nejméně částkou za jedno použití uvedenou v ceníku', PLATFORM_TERMS);
        $this->assertStringNotContainsString('nad rámec použití v ceně edice', pset('terms'), 'uložené podmínky platformy jsou po převodu v novém znění');
    }

    public function testMigrationReplacesOnlyOriginalSentence(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE platform_settings (key TEXT PRIMARY KEY, value TEXT)');
        $ins = $pdo->prepare('INSERT INTO platform_settings (key, value) VALUES (?, ?)');
        $ins->execute(['terms', 'Úvod. ' . PLATFORM_TERMS_AI_OLD . ' Závěr.']);
        $ins->execute(['dpa', PLATFORM_TERMS_AI_OLD]);
        platform_terms_ai_2026_12($pdo);
        $get = fn(string $k) => $pdo->query("SELECT value FROM platform_settings WHERE key = '$k'")->fetchColumn();
        $this->assertSame('Úvod. ' . PLATFORM_TERMS_AI_NEW . ' Závěr.', $get('terms'));
        $this->assertSame(PLATFORM_TERMS_AI_OLD, $get('dpa'), 'jiné texty se nemění');
        // Zveřejněné starší znění odstavce (AI kredity jako doplněk na rok): doplní se věta o kreditu služeb, jen jednou.
        $pdo->exec("UPDATE platform_settings SET value = " . $pdo->quote('A. ' . PLATFORM_TERMS_AI_OLDER . ' B.') . " WHERE key = 'terms'");
        platform_terms_ai_2026_12($pdo);
        platform_terms_ai_2026_12($pdo);
        $this->assertSame('A. ' . PLATFORM_TERMS_AI_OLDER_NEW . ' ' . PLATFORM_TERMS_AI_NEW . ' B.', $get('terms'));
        $this->assertStringNotContainsString('nebo AI kredity', $get('terms'));
        $pdo->exec("UPDATE platform_settings SET value = 'Vlastní znění provozovatele o AI kreditech.' WHERE key = 'terms'");
        platform_terms_ai_2026_12($pdo);
        $this->assertSame('Vlastní znění provozovatele o AI kreditech.', $get('terms'), 'upravený text zůstává');
    }
}
