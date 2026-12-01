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
        $this->assertStringContainsString("if (\$host === 'www.' . platform_domain() && (\$_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {", $idx);
        $this->assertStringContainsString("header('Location: https://' . platform_domain() . (\$_SERVER['REQUEST_URI'] ?? '/'), true, 301);", $idx);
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

    public function testOperatorTasksForVisibility(): void
    {
        $items = operator_todo();
        foreach (['google-search', 'seznam-webmaster', 'propagace'] as $k) {
            $this->assertArrayHasKey($k, $items);
            $this->assertTrue($items[$k]['manual'], $k);
        }
        $this->assertStringContainsString('sitemap.xml', implode(' ', $items['google-search']['steps']));
    }
}
