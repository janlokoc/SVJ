<p>Na web domu se můžete kromě e-mailu a hesla přihlásit i účtem <strong>Google</strong>. Heslo k němu web nikdy nevidí: přihlášení proběhne na stránce Googlu a web se dozví jen to, kdo jste.</p>

<h2>Přihlášení jedním kliknutím</h2>
<ol>
  <li>Na stránce <strong>Přihlášení</strong> klepněte pod formulářem na <strong>Přihlásit přes Google</strong>.</li>
  <li>Na stránce Googlu vyberte svůj účet a potvrďte.</li>
  <li>Vrátíte se na web domu už přihlášení. Máte-li zapnuté <strong>dvoufázové ověření</strong>, web se ještě zeptá na kód z aplikace v telefonu – stejně jako po zadání hesla.</li>
</ol>
<?= help_fig('sso-1-prihlaseni.jpg', 'Přihlášení: tlačítko Google pod formulářem.') ?>
<p class="callout"><strong>Účet tím nevznikne.</strong> Přihlásit se tak může jen ten, komu už výbor účet založil (pozvánkou nebo odkazem pro přiřazení k jednotce) a kdo pozvánku přijal. Web Vás pozná podle e-mailu, který Google potvrdil jako ověřený – musí to být stejný e-mail, na který máte účet zde.</p>

<h2>Jiný e-mail u Googlu: propojte si účet</h2>
<p>Používáte u Googlu jiný e-mail, než na který Vám výbor účet založil? Pak si účet jednou propojte:</p>
<ol>
  <li>Přihlaste se na web domu jako obvykle (e-mailem a heslem).</li>
  <li>Otevřete <strong>Můj účet</strong> a v části <strong>Přihlášení přes další účty</strong> klepněte u účtu Google na <strong>Propojit účet</strong>.</li>
  <li>Přihlaste se u Googlu. Po návratu uvidíte <span class="status status-done">Propojeno</span>.</li>
</ol>
<?= help_fig('sso-2-ucet.jpg', 'Můj účet: propojený účet Google.') ?>
<p>Od té doby Vás web pozná podle stálého identifikátoru, který mu Google posílá – e-mail už nehraje roli. Propojení zrušíte tamtéž tlačítkem <strong>Zrušit propojení</strong>; heslo ani dvoufázové ověření se tím nemění.</p>

<?php if (isset(sso_configured()['facebook'])): ?>
<h2>Přihlášení přes Facebook</h2>
<p>Facebookem se přihlásíte, až si ho jednou propojíte. Facebook totiž webu nepotvrdí, že e-mail patří opravdu Vám, a podle e-mailu Vás proto web nepozná.</p>
<ol>
  <li>Přihlaste se e-mailem a heslem a otevřete <strong>Můj účet → Přihlášení přes další účty</strong>.</li>
  <li>U Facebooku klepněte na <strong>Propojit účet</strong> a přihlaste se na stránce Facebooku.</li>
  <li>Příště stačí na přihlašovací stránce klepnout na <strong>Facebook</strong>.</li>
</ol>
<p>Web si uloží jen identifikátor Vašeho účtu na Facebooku a e-mail. Na Vaši zeď nic nepíše a přátele ani fotky nevidí.</p>
<?php endif ?>

<h2>Dobré vědět</h2>
<ul>
  <li><strong>Nepovedlo se?</strong> Web napíše proč: např. že s tímto e-mailem tu účet není, že Google e-mail nepotvrdil, nebo že účet ještě čeká na přijetí pozvánky.</li>
  <li><strong>Dokončení přihlášení platí 2 minuty</strong> a jen v prohlížeči, ve kterém jste začali. Odkaz z cizího zařízení nikoho nepřihlásí.</li>
  <li><strong>Záznamy:</strong> přihlášení i propojení vidí správci webu v Záznamech (kdo a kdy).</li>
  <li><strong>Co se ukládá:</strong> u propojeného účtu jen identifikátor uživatele u Googlu a e-mail, který Google poslal. Nic dalšího (kontakty, fotky…) web nežádá.</li>
</ul>

<h2>Pro výbor a správce webu</h2>
<p>Ve webu domu nic nastavovat nemusíte. Uživatele dál zakládáte jako dosud (pozvánkou); kdo účet nemá, přes Google se nedostane.</p>
<p class="hint">Stránka Googlu s výběrem účtu je cizí web, její vzhled ani přesné texty tento návod neověřuje a mohou se měnit. Celé přihlášení u Googlu ověřovací běh nezkouší (nemá tam účet): vyhledání účtu podle ověřeného e-mailu, dotaz na kód dvoufázového ověření a dokončení propojení ověřují jen automatické testy webu se vzorovými odpověďmi Googlu.</p>
