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

    /** Od 12/2026 je převod za Vás zdarma v každé edici: věta „Netroufáte si?“ nenabízí cenu ani Premium. */
    public function testOfferNoteByEdition(): void
    {
        $base = ['slug' => 'dum', 'billing' => 1, 'demo' => 0, 'founding' => '', 'paid_until' => '', 'plan' => '', 'trial_ends' => '', 'trial_plan' => '', 'trial_used' => ''];
        foreach ([$base, ['plan' => 'premium', 'paid_until' => date('Y-m-d', strtotime('+200 day'))] + $base, ['trial_ends' => date('Y-m-d', strtotime('+30 day')), 'trial_plan' => 'premium'] + $base] as $t) {
            $note = migration_offer_note($t);
            $this->assertStringContainsString('Převod za Vás uděláme zdarma, v kterékoli edici.', $note);
            $this->assertStringNotContainsString('Kč', $note);
            $this->assertStringNotContainsString('Premium', $note);
        }
    }
}
