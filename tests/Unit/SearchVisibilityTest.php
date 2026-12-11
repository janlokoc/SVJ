<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nalezitelnost: www → hlavní doména, ověření Seznam Webmaster, úkoly provozovatele pro vyhledávače a propagaci. */
final class SearchVisibilityTest extends TestCase
{
    public function testWwwRedirectAndSeznamMeta(): void
    {
        $root = dirname(__DIR__, 2);
        $idx = (string) file_get_contents($root . '/index.php');
        $this->assertStringContainsString("&& (\$host === 'www.' . platform_domain() || !\$isHttps)) {", $idx, 'www i http → https');
        $this->assertStringContainsString("\$underService = \$host === platform_domain() || str_ends_with(\$host, '.' . platform_domain());", $idx, 'vlastní domény domů ne');
        $this->assertStringContainsString("PHP_SAPI !== 'cli-server'", $idx, 'místní vývoj bez https');
        $this->assertArrayHasKey('seznam_verification', PLATFORM_DEFAULTS);
        $this->assertStringContainsString('name="seznam_verification"', (string) file_get_contents($root . '/app/views/platform/settings.php'));
        $old = pset('seznam_verification');
        try {
            pset_save('seznam_verification', 'abcDEF123456xyz');
            $this->assertStringContainsString('<meta name="seznam-wmt" content="abcDEF123456xyz">', platform_seo_head('/', 'T'));
            pset_save('seznam_verification', 'x"><script>');
            $this->assertStringNotContainsString('seznam-wmt', platform_seo_head('/', 'T'), 'neplatný kód se nevypíše');
        } finally {
            pset_save('seznam_verification', $old);
        }
    }

    public function testBingMeta(): void
    {
        $this->assertArrayHasKey('bing_verification', PLATFORM_DEFAULTS);
        $this->assertStringContainsString('name="bing_verification"', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/settings.php'));
        $old = pset('bing_verification');
        try {
            pset_save('bing_verification', '0123456789ABCDEF0123456789ABCDEF');
            $this->assertStringContainsString('<meta name="msvalidate.01" content="0123456789ABCDEF0123456789ABCDEF">', platform_seo_head('/', 'T'));
            pset_save('bing_verification', 'x"><script>');
            $this->assertStringNotContainsString('msvalidate', platform_seo_head('/', 'T'), 'neplatný kód se nevypíše');
        } finally {
            pset_save('bing_verification', $old);
        }
    }

    public function testOperatorTasksForVisibility(): void
    {
        $items = operator_todo();
        foreach (['google-search', 'seznam-webmaster', 'propagace'] as $k) {
            $this->assertArrayHasKey($k, $items);
            $this->assertTrue($items[$k]['manual'], $k);
        }
        $this->assertStringContainsString('sitemap.xml', implode(' ', $items['google-search']['steps']));
        $this->assertStringContainsString('https://reporter.seznam.cz/wm', implode(' ', $items['seznam-webmaster']['steps']), 'search.seznam.cz/webmaster neexistuje');
    }
}
