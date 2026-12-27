import WebKit

/// Skripty vložené do stránek webu. Zprávy do aplikace jdou z odděleného světa, kam skripty stránky nevidí.
enum Skripty {
    @MainActor static let svet = WKContentWorld.world(name: "SpolecnyWeb")
    static let zprava = "svj"
    /// Jediná zpráva, kterou smí poslat sama stránka: přepínač upozornění („zapnout“ / „vypnout“, assets/app.js).
    static let prepinac = "upozorneni"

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

      // Token formuláře má na stránce každý formulář (csrf_field() v app/lib.php); přihlášený vždy aspoň u odhlášení.
      const csrf = () => { const i = vse('input[name=_csrf]').find((x) => x.value); return i ? i.value : ''; };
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

      const stranka = () => {
        if (!document.body) return;
        const d = document.body.dataset;
        posli({ typ: 'stranka', ceka: d.ceka === undefined ? null : Number(d.ceka) || 0, ucet: Number(d.uid) || 0, upozorneni: !!document.querySelector('[data-push-obal], [data-push-obal-box]') });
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
        k.userContentController.add(SlabyPrijemce(prijemce), contentWorld: .page, name: prepinac)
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
