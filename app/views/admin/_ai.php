<?php /* AI pomocník u textového pole: $aiTarget = selektor pole, $aiTasks = které úkoly nabídnout, $aiContext = volitelný kontext (např. text hlášení), $aiFields = [jméno pole => popisek] – hodnoty dalších polí formuláře se přidají ke kontextu */
// Kontrolní komise má administraci jen pro čtení – pomocník (ani dobití kreditu) se jí nenabízí.
$aiHelperOn = ai_available() && !is_audit();
if ($aiHelperOn && function_exists('ai_credits_mode') && ai_credits_mode() && !ai_has_budget()): ?>
<p class="ai-box ai-upsell"><span class="ai-label">AI pomocník</span> Tento text Vám může napsat nebo uhladit AI. <?php if (!credit_shown()): /* aplikace pro iPhone: bez ceny a dobití */ ?>Teď ji použít nejde, kredit služeb je vyčerpaný.</p><?php elseif (!ai_upsell_first()): /* podruhé na stránce už jen krátce */ ?>Stačí <a href="<?= url('/admin/kredit') ?>#dobit">dobít kredit služeb</a>.</p><?php else: ?>AI se platí z kreditu služeb, <?= ai_credit_empty_text() ?>. Krátký text stojí podle zvoleného modelu jen haléře až korunu<?= bez_dph() ?> (<?= e(ai_price_examples()) ?>).
  <a href="<?= url('/admin/kredit') ?>#dobit">Dobít kredit služeb</a></p><?php endif ?>
<?php elseif ($aiHelperOn): ?>
<div class="ai-box" data-ai-target="<?= e($aiTarget) ?>" data-ai-url="<?= url('/admin/ai') ?>" data-ai-context="<?= e($aiContext ?? '') ?>"<?= !empty($aiFields) ? ' data-ai-fields="' . e(json_encode($aiFields, JSON_UNESCAPED_UNICODE)) . '"' : '' ?><?= !empty($aiOutput) ? ' data-ai-output="' . e($aiOutput) . '"' : '' ?>>
  <span class="ai-label">AI pomocník</span>
  <?php foreach ($aiTasks as $aiTask): /* jen proměnné ai… – pomocník se vkládá do cizích stránek (stránka Úkoly má vlastní task) */ ?><button class="btn btn-small btn-ghost" type="button" data-ai-task="<?= e($aiTask) ?>"><?= e(AI_TASKS[$aiTask][0]) ?></button><?php endforeach ?>
  <button class="btn btn-small btn-ghost" type="button" data-ai-undo hidden>Vrátit původní text</button>
  <span class="ai-status" role="status"></span>
  <p class="hint">Text z pole se odešle ke zpracování službě Claude (Anthropic) a výsledek <?= !empty($aiOutput) ? 'se vloží do textu níže' : 'pole přepíše' ?>. Vždy ho před zveřejněním přečtěte; nevkládejte osobní údaje, které v textu být nemusí.</p>
</div>
<?php endif ?>
