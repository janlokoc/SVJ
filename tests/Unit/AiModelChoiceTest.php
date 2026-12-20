<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Model AI si volí výbor domu; účtuje se z kreditu podle ceny zvoleného modelu s přirážkou – provozovatel neprodělá. */
final class AiModelChoiceTest extends TestCase
{
    public function testModelsAndPrices(): void
    {
        $this->assertSame(['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'], array_keys(AI_MODELS));
        foreach (AI_MODELS as $id => [$name, $short, $in, $out, $cmp]) {
            $this->assertSame([$in, $out], ai_model_prices($id), $id . ': výchozí ceny, dokud je provozovatel nezmění');
            foreach (['use', 'czech', 'speed'] as $k) {
                $this->assertNotSame('', $cmp[$k], "$id: srovnání pro výbor ($k)");
            }
        }
        // Ceny podle ceníku Anthropic 11/2026 při 23 Kč/$: Opus $4/$20, Sonnet $2/$10, Haiku $0,10/$0,50 za milion tokenů.
        $this->assertSame([92.0, 460.0], [AI_MODELS['claude-opus-5-5'][2], AI_MODELS['claude-opus-5-5'][3]]);
        $this->assertSame([46.0, 230.0], [AI_MODELS['claude-sonnet-5-5'][2], AI_MODELS['claude-sonnet-5-5'][3]]);
        $this->assertSame([2.3, 11.5], [AI_MODELS['claude-haiku-5-5'][2], AI_MODELS['claude-haiku-5-5'][3]]);
        $this->assertLessThan(ai_model_use_czk('claude-sonnet-5-5'), ai_model_use_czk('claude-haiku-5-5'));
        $this->assertLessThan(ai_model_use_czk('claude-opus-5-5'), ai_model_use_czk('claude-sonnet-5-5'));
        $this->assertStringContainsString('Úsporný asi', ai_price_examples());
    }

    public function testChargeAlwaysCoversCostWithMargin(): void
    {
        // Každé placené použití: strženo ≥ náklad × přirážka (na haléře nahoru), aspoň 1 haléř – nikdy ztráta.
        $markup = max(1.0, (float) str_replace(',', '.', pset('ai_markup') ?: '3'));
        foreach ([0.0, 0.0001, 0.0391, 0.3, 1.564, 7.25, 40.0] as $cost) {
            $h = ai_charge_h($cost);
            $this->assertGreaterThanOrEqual($cost * $markup * 100 - 1e-6, $h, "cena $cost Kč");
            $this->assertGreaterThanOrEqual(1, $h);
            $this->assertGreaterThan($cost * 100 - 1e-6, $h, 'víc než náklad');
        }
        $this->assertSame(0, ai_settings()['limit'], 'AI není v ceně žádné edice – vše z kreditu');
    }

    public function testHouseChoiceOnSettingsScreen(): void
    {
        $this->loginAs('admin');
        q("DELETE FROM settings WHERE `key` = 'ai_model'");
        q("INSERT INTO settings (`key`, value) VALUES ('ai_model', 'claude-haiku-5-5')");
        setting('__reset');
        try {
            $this->assertSame('claude-haiku-5-5', ai_tenant_model());
            $this->assertSame('claude-haiku-5-5', ai_settings()['model']);
            $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/settings.php');
            foreach (['name="ai_model"', 'Na co se hodí', 'Čeština', 'Rychlost', 'Běžné použití', 'zvolte Vyvážený'] as $needle) {
                $this->assertStringContainsString($needle, $view);
            }
            $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/house_settings_lib.php');
            $this->assertStringContainsString('isset(AI_MODELS[$p(\'ai_model\')])', $routes, 'uloží se jen model z nabídky');
        } finally {
            q("DELETE FROM settings WHERE `key` = 'ai_model'");
            setting('__reset');
        }
    }

    public function testConsolePricesPerModel(): void
    {
        foreach (['ai_price_in_sonnet', 'ai_price_out_sonnet', 'ai_price_in_haiku', 'ai_price_out_haiku', 'ai_price_in', 'ai_price_out'] as $k) {
            $this->assertArrayHasKey($k, PLATFORM_DEFAULTS);
        }
        $orig = pset('ai_price_in_haiku');
        try {
            pset_save('ai_price_in_haiku', '5,5');
            $this->assertSame([5.5, 11.5], ai_model_prices('claude-haiku-5-5'), 'cenu modelu lze v konzoli změnit');
        } finally {
            pset_save('ai_price_in_haiku', $orig !== '' ? $orig : '2.3');
        }
        $this->assertSame(ai_model_prices('claude-opus-5-5'), ai_model_prices('claude-neznamy'), 'neznámý model = ceny nejdražšího');
    }

    public function testLogShowsHaler(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/ai_log.php');
        $this->assertStringContainsString("'credits_h'", $view);
        $r = ['paid' => 'credits_h', 'credits' => 15];
        $this->assertSame('0,15', number_format((int) $r['credits'] / 100, 2, ',', ''));
    }

    /** Nejnižší cena za použití: u nejlevnějšího modelu by trojnásobek nákladu dělal pár haléřů. Nastavuje se v konzoli. */
    public function testMinimumChargePerUse(): void
    {
        $orig = pset('ai_min_charge');
        try {
            pset_save('ai_min_charge', '');
            $this->assertSame(20, ai_min_charge_h(), 'výchozí 0,20 Kč');
            $this->assertSame(20, ai_charge_h(0.0092), 'Úsporný: 0,0092 × 3 = 3 haléře → minimum 20');
            $this->assertSame(470, ai_charge_h(1.564), 'dražší použití minimum neovlivní');
            $this->assertEqualsWithDelta(0.20, ai_model_use_czk('claude-haiku-5-5'), 0.0001, 'orientační cena ukazuje minimum');
            $this->assertStringContainsString("nejméně 0,20\u{a0}Kč za jedno použití", ai_price_examples());
            pset_save('ai_min_charge', '0');
            $this->assertSame(1, ai_charge_h(0.0), 'bez minima aspoň 1 haléř');
            $this->assertStringNotContainsString('nejméně', ai_price_examples());
            pset_save('ai_min_charge', '0,5');
            $this->assertSame(50, ai_charge_h(0.01));
        } finally {
            pset_save('ai_min_charge', $orig);
        }
        $this->assertStringContainsString('name="ai_min_charge"', file_get_contents(__DIR__ . '/../../app/views/platform/pricing_settings.php'));
        $this->assertStringContainsString("\$in['ai_min_charge']", file_get_contents(__DIR__ . '/../../app/console_settings_lib.php'));
    }

    /** Haiku 5.5: zadání nad 100 000 tokenů účtuje výrobce 5× (vstup i výstup) – náklad se tak musí počítat, jinak by šel na úkor služby. */
    public function testLongPromptCostsMoreOnHaiku(): void
    {
        $this->assertSame(1.0, ai_long_prompt_factor('claude-haiku-5-5', 100000));
        $this->assertSame(5.0, ai_long_prompt_factor('claude-haiku-5-5', 100001));
        $this->assertSame(1.0, ai_long_prompt_factor('claude-sonnet-5-5', 500000));
        $this->assertSame(1.0, ai_long_prompt_factor('claude-opus-5-5', 500000));
        $short = ai_cost_czk(100000, 1000, 'claude-haiku-5-5');
        $long = ai_cost_czk(200000, 1000, 'claude-haiku-5-5');
        $this->assertEqualsWithDelta((200000 * 2.3 + 1000 * 11.5) / 1000000 * 5, $long, 0.0001);
        $this->assertEqualsWithDelta((100000 * 2.3 + 1000 * 11.5) / 1000000, $short, 0.0001);
        $src = file_get_contents(__DIR__ . '/../../app/ai_lib.php');
        $this->assertStringContainsString('ai_long_prompt_factor($model, $prompt)', $src, 'i skutečná cena volání');
    }
}
