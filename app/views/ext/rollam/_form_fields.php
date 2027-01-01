<?php
/* Modul B: volba ověření hlasu ve formuláři hlasování. $poll z admin/poll_form.php. */
$rollamCur = isset($_POST['verify']) && isset(ROLLAM_VERIFY[$_POST['verify']]) ? (string) $_POST['verify'] : ($poll['id'] ? rollam_method((int) $poll['id']) : 'email');
$rollamAvail = rollam_methods_available();
if (!isset($rollamAvail[$rollamCur])) {
    $rollamAvail[$rollamCur] = ROLLAM_VERIFY[$rollamCur] . ' – teď nedostupné';
}
$rollamSt = rollam_statutes((int) $poll['id']);
$rollamRef = isset($_POST['rollam_statutes_ref']) ? (string) $_POST['rollam_statutes_ref'] : ($rollamSt['ref'] ?: ($poll['id'] ? '' : rollam_last_statutes_ref()));
$rollamOk = ($GLOBALS['METHOD'] ?? 'GET') === 'POST' ? isset($_POST['rollam_statutes']) : $rollamSt['at'] !== '';
?>
<div class="rollam-web">
<label class="check"><input type="checkbox" name="rollam_statutes" value="1"<?= $rollamOk ? ' checked' : '' ?>> <span>Naše stanovy hlasování přes web dovolují <small>Povinné. Když to ve stanovách nemáte, hlasování přes web vypněte a sbírejte podepsané lístky, web je vytiskne.</small></span></label>
<label>Článek stanov, který to dovoluje <input type="text" name="rollam_statutes_ref" value="<?= e($rollamRef) ?>" maxlength="200" placeholder="např. čl. 9 odst. 3"></label>
<p class="callout"><strong>Hlas přes web může soud neuznat, i když ho stanovy dovolují.</strong> Zákon chce mimo zasedání vlastnoruční podpis na lístku (§ 1212 občanského zákoníku). U úvěru, změny stanov a volby výboru proto sbírejte podepsané lístky.</p>
<label>Ověření hlasu při hlasování přes web
  <select name="verify"><?php foreach ($rollamAvail as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === $rollamCur ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
<p class="hint">S ověřením se hlas uloží, až ho vlastník potvrdí jednorázovým kódem (platí 10 minut) nebo přes Bank iD. Každý hlas se zapisuje do protokolu s časem, adresou a způsobem ověření.
  <?= function_exists('help_link') ? help_link('hlasovani-per-rollam', 'Hlasování mimo zasedání – co požaduje zákon') : '' ?></p>
<?php if (isset($rollamAvail['bankid']) && function_exists('bankid_poll_warning') && ($rollamBw = bankid_poll_warning())): ?><p class="hint<?= $rollamCur === 'bankid' ? ' callout' : '' ?>"><strong><?= $rollamCur === 'bankid' ? 'Pozor:' : 'Bank iD:' ?></strong> <?= e($rollamBw) ?> <?= credit_topup_link() ?></p><?php endif ?>
</div>
<?php foreach (rollam_warnings($poll) as $rollamW): ?><p class="hint"><strong>Pozor:</strong> <?= e($rollamW) ?></p><?php endforeach ?>
