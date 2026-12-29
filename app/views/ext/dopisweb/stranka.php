<?php /** Stránka domu z QR kódu v dopise. @var array $l @var ?array $h @var string $state new|mine|taken @var ?array $site @var bool $open @var string $path @var ?array $demo */ ?>
<div class="wrap page narrow letter-page">
<?php if ($state === 'taken'): ?>
  <h1>Váš dům už web má</h1>
  <p class="lead"><?= e(posta_company($l['company'])) ?></p>
  <p><?= $site ? 'Web si z tohoto dopisu už někdo z domu založil a uložil si k němu přístup. Jste-li to Vy, přihlaste se. Jinak o přístup požádejte výbor.' : 'Pro tohle společenství už web existuje. O přístup požádejte výbor.' ?></p>
  <p><a class="btn btn-big" href="<?= $site ? e(tenant_url($site, '/prihlaseni')) : url('/prihlaseni') ?>">Přihlásit se</a></p>
<?php else: ?>
  <h1><?= e($h['name']) ?></h1>
  <p class="lead"><?= $state === 'mine' ? 'Web je založený, zatím ho vidíte jen Vy.' : 'Takhle bude vypadat web Vašeho domu.' ?></p>
  <div class="uv-try-preview">
    <div class="uv-win">
      <div class="uv-win-bar" aria-hidden="true"><i></i><i></i><i></i><span><?= e($site ? tenant_address($site['slug']) : tenant_address(prep_free_slug($h['name']))) ?></span></div>
      <div class="uv-try-site">
        <p class="uv-try-name"><?= e($h['name']) ?></p>
        <p class="uv-try-address"><?= e($h['address']) ?></p>
        <p class="uv-try-nav" aria-hidden="true"><span>Aktuality</span><span>Dokumenty</span><span>Odečty</span><span>Shromáždění</span><span>Kontakty</span></p>
        <?php if ($h['officers']): ?><div><p class="uv-try-label">Výbor podle veřejného rejstříku</p><ul class="uv-try-officers"><?php foreach (array_slice($h['officers'], 0, LANDING_PREVIEW_OFFICERS) as $o): ?><li><?= e($o['name']) ?> <small><?= e($o['function'] ?: $o['body']) ?></small></li><?php endforeach ?></ul></div><?php endif ?>
      </div>
    </div>
  </div>
  <?php if ($l['confirmed_at'] === ''): ?><p class="callout">Takhle stránku uvidí výbor. Web půjde založit, až dopis odejde.</p>
  <?php elseif (!$open && $state === 'new'): ?><p class="callout">Nové weby teď zakládáme jen po domluvě.<?= pset('contact_email') !== '' ? ' Napište nám na ' . e(pset('contact_email')) . '.' : '' ?></p>
  <?php else: ?>
  <form method="post" action="<?= url($path) ?>" class="letter-go"><?= csrf_field() ?>
    <button class="btn btn-big" type="submit"><?= $state === 'mine' ? 'Otevřít web domu' : 'Založit web zdarma' ?></button>
    <?php if ($state === 'new'): ?>
    <p class="hint">Bez e-mailu a hesla, nic se samo neobjedná. Založením souhlasíte za společenství s <a href="<?= url('/podminky') ?>" target="_blank" rel="noopener">obchodními podmínkami</a> a se <a href="<?= url('/zpracovani-udaju') ?>" target="_blank" rel="noopener">smlouvou o zpracování osobních údajů</a>.</p>
    <?php endif ?>
  </form>
  <?php endif ?>
  <p><strong>Jako poděkování <?= e(opinion_gift_text()) ?>.</strong> Začnou, jakmile si uložíte přístup.</p>
  <p>Máte už jiný web? Jeho obsah převedeme za Vás zdarma. Ušetříte hodinu naší práce za <?= money_czk(LETTER_MIGRATION_VALUE) . bez_dph() ?>.</p>
  <p class="muted">Není to Váš dům? <a href="<?= url('/registrace') ?>">Najít jiný</a><?php if ($demo && $state === 'new'): ?> · <a href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?></p>
<?php endif ?>
</div>
