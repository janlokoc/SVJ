<?php /* Veřejná dokumentace API pro dodavatele (web služby /api). */
$contact = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : ''; ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>API pro dodavatele</h1>
  <p class="lead">Plňte web domu daty přímo ze svého programu: <strong>odečty měřidel</strong> (odečtové firmy), <strong>předpisy záloh, pohledávky a platby</strong> (účetní programy a správcovské firmy), <strong>aktuality</strong> a přehled <strong>závad</strong>. Vlastníci pak vše vidí na webu svého domu a v telefonu.</p>
  <p><a class="btn" href="<?= url('/api/openapi.json') ?>">Popis OpenAPI 3.1 (JSON)</a><?php if ($contact !== ''): ?> <span class="muted">Dotazy: <?= e($contact) ?></span><?php endif ?></p>
</section>
<section class="wrap lp-section narrow api-docs">
  <h2>Jak získat přístup</h2>
  <ol>
    <li>Výbor (správce webu) domu v <strong>Administrace → API a napojení</strong> vytvoří klíč a zaškrtne, co smíte (např. jen odečty). Volitelně omezí příjem na Vaše IP adresy.</li>
    <li>Klíč (<code>swk_…</code>) Vám předá bezpečně a adresu webu domu zvlášť. Klíč jde kdykoli zrušit.</li>
    <li>Každý požadavek posílejte s hlavičkou <code>Authorization: Bearer swk_…</code> na <code>https://&lt;dům&gt;.spolecnyweb.cz/api/v1/…</code>.</li>
  </ol>
  <p class="hint">API, MCP a webhooky jsou součástí edice Premium. Převod obsahu ze starého webu dočasným klíčem funguje ve všech edicích.</p>
  <p>Aplikace, kterou používá přímo člen výboru (typicky AI asistent), klíč nepotřebuje: přihlásí se přes <a href="#oauth">OAuth</a> a správce webu jí na webu domu povolí, co smí.</p>

  <h2>Oprávnění klíče</h2>
  <ul><?php foreach (API_SCOPES as $k => $label): ?><li><code><?= e($k) ?></code> – <?= e($label) ?></li><?php endforeach ?></ul>

  <h2>Odečty měřidel</h2>
  <p><code>POST /api/v1/meter-readings</code> (oprávnění <code>meters:write</code>). Přijímá tři tvary:</p>
  <pre class="code-sample">[{"unit": "A/2", "meter_no": "TV-123456", "kind": "tv", "amount": 41.27, "date": "2027-01-31"}]</pre>
  <ul>
    <li><strong>JSON</strong> výše; <code>kind</code>: <?= e(implode(', ', array_map(fn($k, $l) => "$k ($l)", array_keys(READING_KINDS), READING_KINDS))) ?>. Jednotku lze vynechat, pokud web zná číslo měřidla.</li>
    <li><strong>CSV</strong> se záhlavím (jednotka, číslo měřidla, druh, stav, datum odečtu), <code>Content-Type: text/csv</code>.</li>
    <li><strong>Tvar služby DOMUS AMR</strong> (<code>{generated, provider, readings: [{radioSN, meterSN, houseID, sensor, data: [{value, unit, date, type, medium}]}]}</code>) – stejná data, jaká posíláte do DOMUSu, přijmeme beze změny. Měřidla se párují podle <code>meterSN</code>.</li>
  </ul>
  <p>Podezřelé hodnoty (pokles stavu, nezvyklý skok, přepis staršího nebo ručního odečtu) se neuloží, ale čekají na schválení výborem – v odpovědi je jejich počet v <code>held</code>.</p>

  <h2>Konto bytu z účetnictví</h2>
  <p><code>PUT /api/v1/ledger/receivables</code> a <code>PUT /api/v1/ledger/payments</code> (oprávnění <code>ledger:write</code>). Doklady se párují k jednotkám podle variabilního symbolu; stejný <code>ext_id</code> se přepíše (pošlete znovu, když přijde úhrada).</p>
  <pre class="code-sample">[{"ext_id": "PH26101", "vs": "4812", "date": "2026-11-01", "due": "2026-11-15",
  "text": "Předpis záloh 11/2026", "amount": 3450, "paid": 1000,
  "items": [{"text": "Fond oprav", "amount": 1500}, {"text": "Teplo", "amount": 1450}, {"text": "Studená voda", "amount": 500}]}]</pre>
  <p>Účetní s programem <strong>POHODA</strong> mohou poslat přímo XML export (ostatní pohledávky a banka): <code>POST /api/v1/ledger/import/pohoda</code>. Stav kont: <code>GET /api/v1/ledger/balances</code> (<code>ledger:read</code>).</p>

  <h2>Další adresy</h2>
  <ul>
    <li><code>GET /api/v1/units</code> – jednotky (označení, podíl, plocha, VS), bez osobních údajů.</li>
    <li><code>GET /api/v1/tickets?status=open</code> – závady a požadavky (bez jmen obyvatel).</li>
    <li><code>POST /api/v1/posts</code> – aktualita <code>{"title", "body", "visibility": "public"|"residents"}</code>, obyvatelé dostanou upozornění. S hlavičkou <code>Idempotency-Key</code> se při opakovaném odeslání (po výpadku spojení) nezveřejní podruhé.</li>
  </ul>

  <h2 id="cteni">Čtení obsahu domu</h2>
  <ul>
    <li><code>GET /api/v1/posts?since=2026-01-01</code>, <code>/events?from=…</code>, <code>/contacts</code> (<code>content:read</code>) – aktuality, termíny a kontakty.</li>
    <li><code>GET /api/v1/documents?category=zapisy&amp;q=fond+oprav</code> a <code>GET /api/v1/documents/{id}</code> (<code>content:read</code>) – dokumenty domu a text jednoho dokumentu. Dokumenty jednotlivých jednotek se nevracejí.</li>
    <li><code>GET /api/v1/maintenance</code> (<code>maintenance:read</code>) – revize a kontroly s příštím termínem.</li>
    <li><code>GET /api/v1/polls</code> (<code>polls:read</code>) – hlasování a výsledky po bodech (součty; kdo jak hlasoval, se nevrací).</li>
    <li><code>GET /api/v1/tasks?status=open</code> (<code>tasks:read</code>) – úkoly a usnesení výboru.</li>
    <li><code>GET /api/v1/meter-consumption?months=12</code> (<code>meters:read</code>) – měsíční spotřeby podle jednotek, bez jmen.</li>
  </ul>
  <p>Seznamy vracejí <code>total</code>; s <code>?limit=50&amp;offset=100</code> dostanete stránku (limit 1–500). Čtení nese hlavičku <code>ETag</code> – pošlete ji příště v <code>If-None-Match</code> a při nezměněných datech přijde <code>304</code> bez těla.</p>

  <h2 id="prevod">Převod obsahu ze starého webu</h2>
  <p>Obsah starého webu (nebo exportu z jiného portálu) převedete sami – skriptem nebo s pomocí AI asistenta přes MCP. Každý záznam může mít <code>ext_id</code> (označení v původním systému): opakované odeslání ho jen přepíše, nic se nezdvojí. Obyvatelům při převodu nic nechodí – žádná upozornění ani pozvánky.</p>
  <ul>
    <li><code>PUT /api/v1/units</code> (<code>units:write</code>) – jednotky <code>{"entrance": "A", "number": "12", "floor": "3", "share": "652/100000", "area": 54.3}</code>; párují se podle vchodu a čísla.</li>
    <li><code>POST /api/v1/people</code> (<code>people:write</code>) – účty obyvatel <code>{"name", "email", "phone", "kind": "owner"|"tenant", "units": ["A/12"]}</code>. Pozvánky se neposílají, pošle je výbor. Nájemník jen k jednotce s vlastníkem.</li>
    <li><code>POST /api/v1/documents</code> (<code>documents:write</code>) – jeden soubor: <code>multipart/form-data</code> s polem <code>file</code>, nebo JSON <code>{"filename", "content_base64"}</code>; dále <code>title</code>, <code>category</code> (<?= e(implode(', ', array_keys(CATEGORIES))) ?>), <code>date</code>, <code>unit</code>, <code>ext_id</code>. Dokument nahraný přes API je vždy jen pro přihlášené; zveřejnit ho může výbor v administraci.</li>
    <li><code>PUT /api/v1/events</code> (<code>events:write</code>) – termíny <code>{"ext_id", "title", "date", "time", "place", "note"}</code>.</li>
    <li><code>PUT /api/v1/contacts</code> (<code>contacts:write</code>) – kontakty <code>{"ext_id", "group": "vybor"|"sprava"|"havarie", "role", "name", "phone", "email"}</code>.</li>
    <li><code>PUT /api/v1/maintenance</code> (<code>maintenance:write</code>) – revize a kontroly do Hlídání revizí <code>{"ext_id", "title", "contractor", "last_date", "interval_months", "next_date"}</code>; příští termín se dopočítá z posledního a intervalu.</li>
    <li><code>POST /api/v1/cost-documents</code> (<code>costs:write</code>) – opis faktur a smluv do Hlídače přeplatků <code>{"documents": [{"kind", "supplier", "number", "date", "period_from", "period_to", "service", "net", "gross", "price_period", "lifts"}]}</code>; výbor ho na webu zkontroluje a uloží.</li>
    <li><code>PUT /api/v1/posts</code> (<code>posts:write</code>) – starší aktuality s datem <code>{"ext_id", "title", "body", "published_at", "visibility"}</code>, bez upozornění.</li>
  </ul>
  <pre class="code-sample">curl -H "Authorization: Bearer swk_…" -F file=@stanovy.pdf -F title="Stanovy SVJ" \
     -F category=zakladni -F visibility=residents -F ext_id=old-17 \
     https://&lt;dům&gt;.spolecnyweb.cz/api/v1/documents</pre>

  <h2>Odpovědi a limity</h2>
  <ul>
    <li>JSON v UTF-8. Chyba: <code>{"ok": false, "error": "čitelný popis", "code": "strojový kód"}</code> s kódem 400 <code>invalid_request</code> (špatná data), 401 <code>unauthorized</code> (klíč nebo token), 402 <code>plan_required</code> (funkce není v edici domu), 403 <code>forbidden</code> (oprávnění nebo IP), 404 <code>not_found</code>, 413 <code>payload_too_large</code> (nad 5 MB; dokument podle limitu serveru a úložiště edice), 429 <code>rate_limited</code>.</li>
    <li>Nejvýše <?= API_RATE_LIMIT ?> volání za minutu na jeden klíč – stav je v hlavičkách <code>RateLimit-Limit</code>, <code>RateLimit-Remaining</code> a <code>RateLimit-Reset</code>; po překročení 429 s <code>Retry-After</code>.</li>
    <li>Nejvýše 5 000 řádků v jednom požadavku. Po 10 neplatných pokusech za hodinu z jedné adresy blokace na hodinu.</li>
    <li>Každá odpověď má <code>X-Request-Id</code> – uveďte ho, když se budete na něco ptát. Volat lze i z prohlížeče (CORS); přístup dává jen hlavička <code>Authorization</code>.</li>
    <li>Každé volání vidí výbor v administraci (kdy, odkud, výsledek).</li>
  </ul>

  <h2 id="mcp">MCP pro AI asistenty</h2>
  <p>Na adrese <code>https://&lt;dům&gt;.spolecnyweb.cz/mcp</code> běží server Model Context Protocol (Streamable HTTP, verze protokolu <?= e(implode(', ', API_MCP_VERSIONS)) ?>). Asistentovi (Claude, ChatGPT a další s vlastním konektorem MCP) stačí tato adresa: sám pošle člena výboru na web domu, ten se přihlásí a zaškrtne, co asistent smí.</p>
  <ul>
    <li><strong>Nástroje</strong> – přehled domu, jednotky, závady, nedoplatky, aktuality, termíny, dokumenty a jejich text, kontakty, revize, hlasování, úkoly, spotřeby; na pokyn zveřejnění aktuality a převod obsahu starého webu. Každý nástroj má popisek, zda jen čte, zapisuje, nebo oslovuje obyvatele (<code>annotations</code>), a vrací i strukturovaný výsledek (<code>structuredContent</code>).</li>
    <li><strong>Zdroje</strong> – dokumenty domu jako text (<code>svj://dokument/{id}</code>), s oprávněním <code>content:read</code>.</li>
    <li><strong>Zadání</strong> (prompts) – hotová zadání pro výbor: podklady pro schůzi, co hlídat v nejbližších týdnech, otázka nad dokumenty domu, oznámení obyvatelům, převod starého webu.</li>
  </ul>
  <p>Vždy jen v rozsahu povolených oprávnění a bez osobních údajů obyvatel. Místo přihlášení lze použít i klíč od výboru v hlavičce <code>Authorization</code>; klientům, které hlavičku neumějí, lze dát adresu <code>…/mcp/swk_…</code>.</p>

  <h2 id="oauth">Přihlášení aplikace (OAuth 2.1)</h2>
  <p>Web každého domu je sám autorizačním serverem. Postup odpovídá specifikaci autorizace MCP:</p>
  <ol>
    <li>Volání bez přihlášení vrátí <code>401</code> s hlavičkou <code>WWW-Authenticate: Bearer resource_metadata="…/.well-known/oauth-protected-resource"</code> (RFC 9728). Metadata autorizačního serveru jsou na <code>/.well-known/oauth-authorization-server</code> (RFC 8414).</li>
    <li>Aplikace se zaregistruje sama: <code>POST /oauth/register</code> (RFC 7591), veřejný klient bez tajemství. Návratová adresa: <code>https://</code>, <code>http://localhost</code> (libovolný port), nebo vlastní schéma aplikace.</li>
    <li><code>GET /oauth/authorize</code> s PKCE (<code>code_challenge_method=S256</code>, povinné). Správce domu se přihlásí a vybere oprávnění; může povolit méně, než aplikace žádá – skutečný rozsah je v odpovědi <code>scope</code>.</li>
    <li><code>POST /oauth/token</code> vymění kód za přístupový token (platí <?= (int) (OAUTH_ACCESS_TTL / 60) ?> minut) a obnovovací token (<?= OAUTH_REFRESH_DAYS ?> dní; při každém použití se vymění). <code>POST /oauth/revoke</code> připojení zruší (RFC 7009).</li>
  </ol>
  <p>Přístupový token se posílá stejně jako klíč, v hlavičce <code>Authorization: Bearer</code>, a platí pro MCP i REST API tohoto domu. Připojení platí, dokud je člověk, který ho povolil, správcem webu; výbor ho vidí a může zrušit v Administrace → API a napojení.</p>
  <h2 id="osobni">Osobní přístup obyvatele</h2>
  <p>Obyvatel si může připojit vlastního AI asistenta ke svým údajům. Přihlásí se stejnou cestou (OAuth 2.1) jako výbor, ale dostane jen oprávnění <code>me:read</code>: nástroj MCP <code>my_home</code> a adresa <code>GET /api/v1/me</code> vracejí jeho jednotky se zálohou, stavem plateb, posledními odečty a posledním vyúčtováním – totéž, co vidí na stránce Můj byt. Údaje ostatních jednotek ani zápis nedostane. Klíč API toto oprávnění mít nemůže. Výbor může osobní přístup vypnout v Administrace → API a napojení; připojení obyvatel pak přestanou platit.</p>
  <h2 id="webhooky">Webhooky</h2>
  <p>Web domu umí sám zavolat Vaši adresu, když se něco stane. Správce webu ji přidá v Administrace → API a napojení → Webhooky a vybere události. Adresa musí být <code>https://</code> na veřejném serveru (výchozí port), přesměrování se nenásledují.</p>
  <ul><?php foreach (HOOK_EVENTS as $ev => $label): ?><li><code><?= e($ev) ?></code> – <?= e($label) ?></li><?php endforeach ?><li><code>ping</code> – zkušební zpráva, kterou správce pošle tlačítkem</li></ul>
  <p>Zpráva je <code>POST</code> s tělem JSON. Je záměrně stručná a bez osobních údajů; podrobnosti si přečtěte přes API se svým klíčem.</p>
  <pre><code>{"id": "evt_3f9c…", "event": "ticket.created", "created_at": "2026-12-13T10:15:00+01:00",
 "house": {"name": "SVJ Zahradní 12", "url": "https://zahradni12.spolecnyweb.cz/"},
 "data": {"id": 41, "subject": "Nesvítí světlo ve 3. patře", "location": "vchod A", "status": "new", "due": "", "created_at": "2026-12-13 10:14:52"}}</code></pre>
  <p><strong>Ověření podpisu.</strong> Každá zpráva má hlavičky <code>X-SpolecnyWeb-Event</code>, <code>X-SpolecnyWeb-Delivery</code> (číslo doručení), <code>X-SpolecnyWeb-Timestamp</code> (unixový čas) a <code>X-SpolecnyWeb-Signature</code>. Podpis je <code>sha256=</code> a HMAC-SHA256 z řetězce <code>&lt;čas&gt;.&lt;tělo&gt;</code> s tajemstvím <code>whsec_…</code>, které správce uvidí při založení webhooku. Zprávu s neplatným podpisem nebo časem starším než 5 minut odmítněte.</p>
  <pre><code>expected = "sha256=" + hmac_sha256(secret, timestamp + "." + raw_body)</code></pre>
  <p><strong>Doručení.</strong> Odpovězte stavem 2xx do <?= HOOK_TIMEOUT ?> sekund; delší práci si zařaďte do fronty. Jinou odpověď web bere jako neúspěch a zprávu pošle znovu za 1 minutu, 5 minut, 30 minut, 2 hodiny a 12 hodin. Stejná zpráva tak může přijít víckrát – rozlišujte podle <code>id</code>. Po <?= HOOK_DISABLE_AFTER ?> neúspěších v řadě se webhook vypne a správci domu přijde e-mail. Zprávy odcházejí do několika vteřin po změně v administraci, jinak při nejbližším běhu plánovače (obvykle do půl hodiny); pořadí není zaručené.</p>
</section>
