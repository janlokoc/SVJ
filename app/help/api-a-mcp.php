<p>Web domu má dvě různá rozhraní a stránka <strong>API a napojení</strong> je nahoře ukazuje vedle sebe:</p>
<ul>
  <li><strong>MCP – pro AI asistenta.</strong> Pro Claude, ChatGPT nebo Copilot, které používá výbor. Asistent se připojí přihlášením správce, <strong>bez klíče</strong>, a pak odpovídá nad daty domu.</li>
  <li><strong>API – pro dodavatele a programy.</strong> Pro odečtovou firmu, účetní program nebo vlastní skript. Každý dostane <strong>vlastní klíč</strong>, který smí jen to, co mu zaškrtnete.</li>
</ul>
<?= help_fig('api-0-prehled.jpg', 'Nahoře na stránce API a napojení: vlevo MCP s adresou pro AI asistenta, vpravo API s adresou pro dodavatele.') ?>
<p>Obsah starého webu si přes ně můžete převést sami – skriptem nebo s pomocí AI asistenta, bez objednávky převodu. Převod ze starého webu funguje ve všech edicích (i ve Zdarma); trvalé napojení dodavatelů přes API a AI asistentů přes MCP je v edicích Standard a Premium. Kdo si převod netroufne, tomu ho uděláme za 900 Kč bez DPH (zálohovou fakturou předem).</p>

<h2>MCP: připojení AI asistenta – bez klíče</h2>
<p>Asistentovi stačí dát adresu MCP serveru domu. Klíč se nikam nekopíruje: asistent Vás pošle na web domu, tam se přihlásíte a sami zaškrtnete, co smí. Přihlášení běží přes moderní standard OAuth 2.1 (s ochranou PKCE) – stejný princip jako „Přihlásit se účtem Google“: asistent nikdy nevidí Vaše heslo, dostane jen časově omezený přístup, který jde kdykoli zrušit.</p>
<ol>
  <li>V administraci otevřete <strong>API a napojení</strong> a v části <em>MCP – pro AI asistenta</em> zkopírujte adresu (končí <code>/mcp</code>).</li>
  <li>V asistentovi přidejte vlastní konektor (MCP server) a vložte adresu. Asistent otevře stránku Vašeho webu domu.</li>
  <li>Přihlaste se jako správce webu. Ukáže se stránka <em>Připojit aplikaci k webu domu?</em> s názvem aplikace a adresou, kam se přístup předá.</li>
  <li>Zkontrolujte oprávnění. <strong>Čtení je předvybrané</strong> (závady, termíny, dokumenty domu, revize, úkoly…), <strong>zápis nezaškrtnutý</strong> – zaškrtněte ho jen tehdy, když má asistent na web opravdu zapisovat (např. zveřejnit aktualitu).</li>
  <li>Klikněte na <em>Povolit připojení</em>. Prohlížeč Vás vrátí do asistenta.</li>
</ol>
<?= help_fig('api-3-souhlas.jpg', 'Souhlas s připojením: název aplikace, kam se přístup předá a co smí. Zápis je nezaškrtnutý.') ?>
<p>U aplikace, kterou web nezná, uvidíte varování s adresou, kam by se přístup předal – pokračujte jen tehdy, když jste připojení sami právě spustili. Připojit aplikaci může jen správce webu; připojení platí, dokud jím jste.</p>
<p>Připojené aplikace vidíte v <strong>API a napojení</strong> v části <em>Připojené aplikace (MCP)</em>: kdo je povolil, co smějí a kdy byly naposledy použity. Tlačítkem <em>Odpojit</em> přístup okamžitě končí.</p>
<?= help_fig('api-4-pripojene.jpg', 'Připojené aplikace v API a napojení; tlačítko Odpojit ukončí přístup okamžitě.') ?>
<p>Asistent pak umí odpovídat nad daty domu – např. „co nás čeká v příštích týdnech“ nebo „co říkají stanovy o svolání shromáždění“. Hotová zadání najdete v API a napojení a asistent je nabízí i sám. Osobní údaje obyvatel a dokumenty jednotlivých jednotek asistent nedostane.</p>

<h2>API: klíč pro dodavatele</h2>
<ol>
  <li>V administraci otevřete <strong>API a napojení</strong> (Nastavení → Převod a napojení).</li>
  <li>V části <em>Vytvořit klíč (API)</em> napište, pro koho je (např. „Převod starého webu“), a zaškrtněte jen to, co má smět – třeba <code>documents:write</code>, <code>events:write</code>, <code>contacts:write</code> a <code>posts:write</code> pro převod obsahu.</li>
  <li>Klikněte na <em>Vytvořit klíč</em>. Klíč (začíná <code>swk_</code>) se ukáže <strong>jen jednou</strong> – zkopírujte si ho. Na webu je uložený jen jeho otisk.</li>
</ol>
<?= help_fig('api-1-klic.jpg', 'Nově vytvořený klíč se ukáže jen jednou, nahoře na stránce.') ?>
<p>Klíč předejte bezpečně (ne ve stejné zprávě jako adresu webu). Když už ho nepotřebujete, klikněte u něj na <em>Zrušit</em> – přestane platit okamžitě. Každé volání uvidíte v části <em>Poslední volání (API i MCP)</em>; po 10 neplatných pokusech za hodinu web adresu zablokuje a pošle správcům e-mail.</p>

<h2>Převod obsahu ze starého webu</h2>
<p>Pro převod je v administraci samostatná stránka <strong>Převod ze starého webu</strong> (Nastavení → Převod a napojení): jedním tlačítkem vytvoří klíč s oprávněními jen pro převod, nabídne vzorová zadání pro asistenta – přes MCP, nebo přes API, když máte MCP zakázané. Adresu starého webu vyplníte do pole nad zadáními a web ji do zadání sám doplní. Po převodu klíč zrušíte.</p>
<p>Jednotky, účty obyvatel, dokumenty, termíny, kontakty i starší aktuality jde nahrát přes API. Každý záznam může nést označení z původního systému (<code>ext_id</code>) – když převod pustíte znovu, záznamy se jen přepíšou, nic se nezdvojí. <strong>Obyvatelům se při převodu nic neposílá</strong> a <strong>dokumenty jsou jen pro přihlášené</strong> – které chcete ukázat všem, zveřejníte v Dokumentech jedním kliknutím ve sloupci Viditelnost: aktuality se zapíšou s původním datem bez upozornění a účty vzniknou bez pozvánek – pozvánky pošlete sami, až bude web připravený.</p>
<ul>
  <li><strong>S AI asistentem:</strong> v asistentovi přidejte vlastní MCP server s adresou <code>https://&lt;adresa webu&gt;/mcp</code> a klíčem (v hlavičce <code>Authorization: Bearer swk_…</code>, nebo jako adresu <code>…/mcp/swk_…</code>). Pak mu dejte exportovaná data a napište, ať je převede. Asistent vidí jen nástroje, na které má klíč oprávnění.</li>
  <li><strong>Skriptem:</strong> adresy a formáty jsou v technické dokumentaci (odkaz <em>Dokumentace</em> v API a napojení), včetně popisu OpenAPI.</li>
</ul>
<p class="hint">Kde přesně se v konkrétním asistentovi (Claude, ChatGPT, Copilot) konektor přidává, jsme <strong>neověřovali</strong> – jsou to cizí aplikace a jejich nastavení se mění; zda vlastní konektory dovoluje Váš tarif asistenta, najdete v jeho nápovědě. Ověřovací běh se chová jako asistent: posílá na web stejné požadavky (MCP a přihlášení OAuth) a souhlas správce dává ve skutečném prohlížeči.</p>
<?= help_fig('api-2-volani.jpg', 'Poslední volání: převod termínů, dokumentu a kontaktů přes API a MCP.') ?>

<h2>Odečty a účetnictví</h2>
<p>Pro odečtovou firmu je samostatný návod <a href="<?= url(($public ?? false) ? '/napoveda/odecty-api' : '/admin/napoveda/odecty-api') ?>">Dálkové odečty</a>, pro konto bytu z účetnictví <a href="<?= url(($public ?? false) ? '/napoveda/pohoda-konto' : '/admin/napoveda/pohoda-konto') ?>">Konto bytu z POHODY</a>.</p>
