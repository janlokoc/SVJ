import WebKit

/// Skripty vložené do stránek webu. Zprávy z webu do aplikace jdou jen z odděleného světa, kam skripty stránky nevidí.
enum Skripty {
    @MainActor static let svet = WKContentWorld.world(name: "SpolecnyWeb")
    static let zprava = "svj"

    /// Začátek dokumentu, svět stránky: web se chová jako aplikace z plochy; tisk předá aplikaci. Přihlášení otiskem prstu (passkey)
    /// WebView bez propojení domény s aplikací neumí, web ho proto nemá nabízet.
    static let zacatek = """
    (() => {
      const dej = (o, k, v) => { try { Object.defineProperty(o, k, { value: v, configurable: true, enumerable: true }); } catch (e) { /* zůstane původní */ } };
      dej(navigator, 'standalone', true);
      dej(navigator, 'credentials', undefined);
      if (window.PublicKeyCredential) dej(window.PublicKeyCredential, 'isConditionalMediationAvailable', undefined);
      window.print = () => { document.dispatchEvent(new Event('svj-tisk')); };
    })();
    """

    /// Konec dokumentu, oddělený svět.
    static let konec = """
    (() => {
      if (window.svjPosli) return;
      const posli = (o) => window.webkit.messageHandlers.svj.postMessage(o);
      const vse = (s) => [...document.querySelectorAll(s)];

      // Token formuláře: přepínač upozornění ho má v data-csrf, jinak kterýkoli formulář na stránce.
      const csrf = () => {
        const p = vse('[data-push-switch], [data-push]').find((x) => x.dataset.csrf);
        if (p) return p.dataset.csrf;
        const i = vse('input[name=_csrf]').find((x) => x.value);
        return i ? i.value : '';
      };
      window.svjPosli = async (adresa, pole) => {
        const f = new FormData();
        f.append('_csrf', csrf()); f.append('ajax', '1');
        Object.entries(pole).forEach(([k, v]) => f.append(k, v));
        const konec = new AbortController(), t = setTimeout(() => konec.abort(), 5000);
        try {
          const r = await fetch(adresa, { method: 'POST', body: f, credentials: 'same-origin', redirect: 'manual', signal: konec.signal });
          if (!r.ok) return r.status || 0;
          const d = await r.json().catch(() => null);
          return d && d.ok === true ? 200 : 0;
        } catch (e) { return 0; } finally { clearTimeout(t); }
      };

      // Stav upozornění v ovládání, které už web má (Nastavení na telefonu a Můj účet).
      window.svjStav = (stav) => {
        const text = { zapnuto: 'Zprávy z domu přijdou na displej', vypnuto: 'Zprávy z domu přijdou na displej',
          zakaz: 'Zakázaná v Nastavení zařízení, klepnutím je otevřete', chyba: 'Nepodařilo se, zkuste to prosím znovu' }[stav];
        vse('[data-push-switch]').forEach((s) => {
          s.setAttribute('aria-checked', String(stav === 'zapnuto')); s.removeAttribute('aria-busy');
          const t = s.querySelectorAll('[data-push-text]');
          t.forEach((x, i) => { x.hidden = i > 0; if (i === 0) x.textContent = text; });
        });
        vse('[data-push]').forEach((b) => {
          const v = { zapnuto: 'Na tomto zařízení jsou upozornění zapnutá.', vypnuto: 'Na tomto zařízení jsou upozornění vypnutá.',
            zakaz: 'Upozornění jsou zakázaná v Nastavení zařízení. Tlačítkem je otevřete a povolíte.', chyba: 'Upozornění se nepodařilo zapnout. Zkuste to prosím znovu.' }[stav];
          const s = b.querySelector('.push-state'), on = b.querySelector('[data-push-on]'), off = b.querySelector('[data-push-off]'), h = b.querySelector('.push-ios');
          if (s) s.textContent = v;
          if (on) { on.hidden = stav === 'zapnuto'; on.disabled = false; }
          if (off) off.hidden = stav !== 'zapnuto';
          if (h) h.hidden = true;
        });
      };
      window.addEventListener('click', (e) => {
        const p = e.target.closest && e.target.closest('[data-push-switch], [data-push-on], [data-push-off]');
        if (!p) return;
        e.preventDefault(); e.stopImmediatePropagation();
        posli({ typ: 'prepinac', zapnout: p.matches('[data-push-switch]') ? p.getAttribute('aria-checked') !== 'true' : p.matches('[data-push-on]') });
      }, true);

      // Odhlášení: nejdřív se z webu odebere tento telefon, pak teprve skončí přihlášení.
      let odhlasuji = false;
      window.addEventListener('submit', async (e) => {
        const z = window.svjZapsano, f = e.target;
        if (!z || !/\\/odhlaseni$/.test(f.getAttribute('action') || '')) return;
        e.preventDefault();
        if (odhlasuji) return;
        odhlasuji = true;
        await window.svjPosli(z.adresa, z.pole);
        posli({ typ: 'odhlaseno' });
        window.svjZapsano = null;
        HTMLFormElement.prototype.submit.call(f);
      }, true);

      document.addEventListener('svj-tisk', () => posli({ typ: 'tisk' }));

      // „Změnit dům“ v Nastavení na telefonu, na širokém displeji a na webu služby v patičce.
      const nabidka = () => {
        const klik = (b) => b.addEventListener('click', () => { vse('.app-sheet:popover-open').forEach((s) => s.hidePopover()); posli({ typ: 'nabidka' }); });
        const seznam = document.querySelector('#app-nastaveni .app-list');
        if (seznam && !seznam.querySelector('[data-svj-dum]')) {
          const b = document.createElement('button'), i = document.createElement('span'), t = document.createElement('span'), n = document.createElement('strong'), m = document.createElement('small');
          b.type = 'button'; b.className = 'app-row'; b.dataset.svjDum = '';
          i.className = 'app-ico'; t.className = 'app-text'; n.textContent = 'Změnit dům'; m.textContent = 'Otevřít v aplikaci web jiného domu';
          const ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg'), d = document.createElementNS(ns, 'path');
          s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', '24'); s.setAttribute('height', '24'); s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor');
          s.setAttribute('stroke-width', '1.8'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true');
          d.setAttribute('d', 'M4 8h13l-3.500-3.500M20 16H7l3.500 3.500'); s.append(d);
          i.append(s); t.append(n, m); b.append(i, t); klik(b); seznam.append(b);
        }
        const pata = document.querySelector('footer');
        if (pata && (!seznam || window.innerWidth > 1000) && !pata.querySelector('[data-svj-dum]')) {
          const p = document.createElement('p'), b = document.createElement('button');
          p.className = 'wrap'; b.type = 'button'; b.className = 'btn btn-small btn-ghost'; b.dataset.svjDum = ''; b.textContent = 'Změnit dům v aplikaci';
          klik(b); p.append(b); pata.append(p);
        }
      };

      const stranka = () => {
        if (!document.body) return;
        nabidka();
        const d = document.body.dataset;
        posli({ typ: 'stranka', ceka: d.ceka === undefined ? null : Number(d.ceka) || 0, ucet: Number(d.uid) || 0, upozorneni: !!document.querySelector('[data-push-switch], [data-push]') });
      };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', stranka); else stranka();
      window.addEventListener('pageshow', (e) => { if (e.persisted) stranka(); });
    })();
    """

    @MainActor static func konfigurace(_ prijemce: WKScriptMessageHandler) -> WKWebViewConfiguration {
        let k = WKWebViewConfiguration()
        k.websiteDataStore = .default()
        k.applicationNameForUserAgent = Nastaveni.userAgent
        k.allowsInlineMediaPlayback = true
        k.userContentController.addUserScript(WKUserScript(source: zacatek, injectionTime: .atDocumentStart, forMainFrameOnly: true, in: .page))
        k.userContentController.addUserScript(WKUserScript(source: konec, injectionTime: .atDocumentEnd, forMainFrameOnly: true, in: svet))
        k.userContentController.add(SlabyPrijemce(prijemce), contentWorld: svet, name: zprava)
        return k
    }
}

/// WKUserContentController si příjemce drží silně; přes tuto obálku se obrazovka po zavření uvolní.
final class SlabyPrijemce: NSObject, WKScriptMessageHandler {
    private weak var cil: WKScriptMessageHandler?
    init(_ cil: WKScriptMessageHandler) { self.cil = cil }
    func userContentController(_ c: WKUserContentController, didReceive message: WKScriptMessage) {
        cil?.userContentController(c, didReceive: message)
    }
}
