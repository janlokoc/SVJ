<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Převod ze starého webu: zadání bez hranatých závorek; adresu starého webu správce vyplní do pole a dosadí se. */
final class MigrationPromptTest extends TestCase
{
    public function testMigrationPromptsHaveNoPlaceholders(): void
    {
        $first = api_prompts_migration()[0][2];
        $this->assertStringContainsString(API_OLD_WEB, $first);
        foreach (api_prompts_migration() as [$title, , $text]) {
            $this->assertDoesNotMatchRegularExpression('/\[[A-ZÁČĎÉĚÍŇÓŘŠŤÚŮÝŽ ]{4,}/u', $text, $title);
            $this->assertDoesNotMatchRegularExpression('/\[[A-ZÁČĎÉĚÍŇÓŘŠŤÚŮÝŽ ]{4,}/u', api_prompt_rest($text), $title . ' (API)');
        }
        $this->assertStringContainsString(API_OLD_WEB, api_prompt_rest($first), 'adresu jde dosadit i do zadání pro API');
    }

    public function testPageHasOldWebFieldAndScript(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/ext/api/migration.php');
        $this->assertStringContainsString('data-old-web data-old-web-phrase="<?= e(API_OLD_WEB) ?>"', $v);
        $this->assertSame(3, substr_count($v, 'data-old-web-tpl='), 'text zadání a obě kopírovací tlačítka');
        $this->assertStringContainsString("querySelectorAll('[data-old-web]')", (string) file_get_contents($root . '/assets/app.js'));
    }

    /** Při zkoušce Premium věta „Netroufáte si?“ říká, že s objednaným Premium je převod zdarma; zaplacené Premium ho má zdarma. */
    public function testOfferNoteByEdition(): void
    {
        $price = pset_int('price_migration', 0, 1000000);
        $this->assertGreaterThan(0, $price);
        $base = ['slug' => 'dum', 'billing' => 1, 'demo' => 0, 'founding' => '', 'paid_until' => '', 'plan' => '', 'trial_ends' => '', 'trial_plan' => '', 'trial_used' => ''];
        $free = migration_offer_note($base);
        $this->assertStringContainsString(money_czk($price), $free);
        $this->assertStringContainsString('v edici Premium zdarma', $free);
        $trial = migration_offer_note(['trial_ends' => date('Y-m-d', strtotime('+30 day')), 'trial_plan' => 'premium', 'trial_used' => date('Y-m-d H:i:s')] + $base);
        $this->assertStringContainsString('Zkoušíte edici Premium – když si ji objednáte, převod Vám uděláme zdarma.', $trial);
        $paid = migration_offer_note(['plan' => 'premium', 'paid_until' => date('Y-m-d', strtotime('+200 day'))] + $base);
        $this->assertStringContainsString('V edici Premium Vám převod uděláme zdarma.', $paid);
        $this->assertStringNotContainsString(money_czk($price), $paid);
    }
}
