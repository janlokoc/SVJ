# Čtení skenů v prohlížeči

Soubory jsou beze změny z npm (jen přejmenované a bez odkazu na mapu zdrojů). Načítá je `assets/skeny.js`, nic se nestahuje z cizích serverů.

| Soubor | Balíček | Verze | Licence |
|---|---|---|---|
| tesseract.js, tesseract-worker.js | tesseract.js (dist/tesseract.min.js, dist/worker.min.js) | 7.0.0 | Apache 2.0 |
| tesseract-core.js | tesseract.js-core (tesseract-core-simd-lstm.wasm.js) | 7.0.0 | Apache 2.0 |
| ces.traineddata.gz | @tesseract.js-data/ces (4.0.0_best_int) | 1.0.0 | Apache 2.0 (data Tesseract), balíček MIT |
| pdfjs.js, pdfjs-worker.js | pdfjs-dist (legacy/build/*.min.mjs) | 4.10.38 | Apache 2.0 |

Přípona `.js` u pdfjs je schválně: část hostingů neposílá `.mjs` jako JavaScript a prohlížeč by modul odmítl.
Při aktualizaci nahradit všechny soubory jednoho balíčku najednou a pustit `OVERIT_ONLY=hledani-ve-skenech node tools/napoveda/overit.js`.
