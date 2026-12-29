# Zátěžový test

Změří, jak se služba chová s mnoha domy. Pouští se jen na místním počítači nad smyšlenými domy, nikdy na hostingu.

```sh
SVJ_STORAGE=/tmp/zatez-1000 php tools/zatez/zalozit.php 1000     # prázdná složka, 1 000 domů
SVJ_STORAGE=/tmp/zatez-1000 PHP_FCGI_CHILDREN=12 php-cgi -b 127.0.0.1:9100   # 12 procesů jako na hostingu
```

Před `php-cgi` patří nginx na portu 8080, který posílá vše kromě `/assets/` na `index.php` a předá hlavičku `Host`
i `HTTPS=on`. Potom:

```sh
php tools/zatez/zmerit.php stranky                               # doba stránek webů i konzole
php tools/zatez/zmerit.php vstup                                 # přihlášení na webu služby
php tools/zatez/zmerit.php zatez http://127.0.0.1:8080 50 15     # 50 souběžných návštěv po 15 sekund
```

Tři ze sta domů jsou schválně pozastavené, jejich odpověď 503 je v pořádku.

## Výsledek 29. 12. 2026 (1 000 domů, 4 jádra, SQLite)

| Co | Před úpravami | Po úpravách |
|---|---|---|
| Stránka webu domu | 14–20 ms | beze změny |
| Konzole: Weby domů | 781 ms | 57–67 ms |
| Konzole: Přehled | 593 ms | 24–29 ms |
| Konzole: Prodej a kontakty | 516 ms | asi 21 ms |
| Konzole: Využití funkcí | 1 291 ms | asi 25 ms |
| Konzole: Nastavení služby | 643 ms | 537 ms |
| Přihlášení na webu služby | 0,8–1,07 s | asi 0,58 s |

Zátěž: 12 i 50 souběžných návštěv kolem 220 stránek za sekundu, 200 souběžných kolem 165, s nejdelším čekáním 15 s.
Hosting má pomalejší disk i procesor, tam platí jen poměry.
