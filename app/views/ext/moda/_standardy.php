<?php /* Oddíl na /bezpecnost: standardy, které web opravdu používá. $s (moda_security_facts()).
Každý řádek musí mít oporu v kódu (hlídá BezpecnostStandardyTest) nebo v denním skenu webu. Verzi TLS neuvádět, dokud ji něco pravidelně neměří. */
$std = [
    ['Šifrované spojení', 'HTTPS (TLS) a HSTS', 'Na adresách pod ' . platform_domain() . ' se nešifrovaná adresa sama přepne na šifrovanou a prohlížeč si to na rok zapamatuje. Vlastní doména domu potřebuje svůj certifikát.'],
    ['Hesla', 'bcrypt', 'Ukládáme jen jejich otisk, ze kterého heslo nejde přečíst. Heslo má nejméně 10 znaků, snadno uhodnutelná web odmítne.'],
    ['Dvoufázové ověření', 'TOTP (RFC 6238)', 'Šestimístný kód z běžné ověřovací aplikace v telefonu. Každý kód platí jen jednou.'],
    ['Otisk prstu nebo obličej', 'WebAuthn (passkey)', 'Otisk ani obličej neopustí Vaše zařízení. Web dostane jen podpis, který jinde nefunguje.'],
];
if ($s['sso']) {
    $std[] = ['Přihlášení přes ' . e(implode(', ', $s['sso'])), 'OAuth 2.0 a OpenID Connect', 'Heslo k tomuto účtu nikdy nevidíme. Přihlásí se jen ten, kdo už na webu domu účet má.' . ($s['sso_beta'] ? ' Zatím ve zkušebním provozu v edici Premium.' : '')];
}
$std[] = ['Napojené aplikace a AI asistenti', 'OAuth 2 s PKCE', 'Správce webu vybere, co aplikace smí, a může ji kdykoli odpojit. Heslo jí nedává, přístup se obnovuje každou hodinu.'];
if ($s['kopie'] || $s['backup']) {
    $std[] = ['Zálohy mimo hosting', 'age (X25519 a ChaCha20-Poly1305)', 'Zašifrované veřejným klíčem, otevře je jen soukromý klíč provozovatele.'];
}
$std[] = ['Upozornění v prohlížeči', 'Web Push (RFC 8291)', 'Obsah putuje zašifrovaný a přečte ho až Váš prohlížeč. Služba, která upozornění doručuje, ho nevidí.'];
$std[] = ['Ochrana v prohlížeči', 'CSP, SameSite a tokeny proti CSRF', 'Prohlížeč nespustí cizí skripty, web nejde vložit do cizí stránky a cizí stránka za Vás neodešle formulář.'];
?>
<section class="lpx-section" id="standardy">
  <div class="wrap">
    <h2>Standardy, které používáme</h2>
    <p>Nevymýšlíme vlastní šifry. Stavíme na otevřených standardech, které si může každý odborník prověřit.</p>
    <dl class="std-list">
      <?php foreach ($std as [$what, $name, $why]): ?><div><dt><?= $what ?> <span><?= e($name) ?></span></dt><dd><?= e($why) ?></dd></div>
      <?php endforeach ?>
    </dl>
  </div>
</section>
