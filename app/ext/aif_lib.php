<?php
declare(strict_types=1);

/*
 * AI blok F – společné: jedno volání služby Claude s vlastním zadáním, malým limitem tokenů a nízkým úsilím.
 * Používá ho strojový překlad obsahu (app/ext/aipreklad_lib.php) a čtení nahraných dokumentů (app/ext/aidoc_lib.php).
 *
 * Šetření tokeny: volá se jen na akci uživatele (uložení, tlačítko), nikdy při zobrazení stránky; výsledky se ukládají
 * a podle otisku vstupu se znovu nepočítají. Každé volání projde měsíčním limitem webu (ai_quota_error / ai_count_use)
 * a hlavním vypínačem AI v domě (ai_available()).
 */

/**
 * Zavolá model ($attach = bloky obrázku / PDF před zadáním, např. sken faktury): vrací ['text' => …, 'truncated' => bool] nebo ['error' => srozumitelná věta]. Úspěšné volání
 * se započte do limitu webu a zapíší se spotřebované tokeny.
 */
function aif_call(string $system, string $prompt, int $maxTokens, string $what = 'AI zpracování dokumentu', array $attach = []): array
{
    if (isset($GLOBALS['AIF_FAKE']) && is_callable($GLOBALS['AIF_FAKE'])) {
        return ($GLOBALS['AIF_FAKE'])($system, $prompt, $maxTokens, $attach);   // jen unit testy: bez služby AI
    }
    if (!ai_available()) {
        return ['error' => 'AI není na tomto webu zapnutá.'];
    }
    if (aif_demo()) {
        return ['error' => 'V ukázkovém webu se služba AI nevolá.'];   // pojistka: funkce bloku F mají v ukázce vlastní připravený výsledek
    }
    if ($quota = ai_quota_error()) {
        return ['error' => $quota];
    }
    $cfg = ai_settings();
    try {
        $client = new \Anthropic\Client(apiKey: $cfg['key'], baseUrl: $cfg['base_url'] !== '' ? $cfg['base_url'] : null);
        $message = $client->beta->messages->create(...ai_fallback_args($cfg['model']), maxTokens: max(256, min(16000, $maxTokens)), messages: [['role' => 'user', 'content' => $attach ? [...$attach, ['type' => 'text', 'text' => $prompt]] : $prompt]], model: $cfg['model'],
            system: $system, outputConfig: ['effort' => 'low'], requestOptions: ai_request_options($cfg));
    } catch (Throwable $e) {
        error_log('SVJ web, AI blok F: ' . $e->getMessage());
        return ['error' => 'Služba AI teď neodpovídá. Zkuste to prosím za chvíli znovu.'];
    }
    if (($message->stopReason ?? '') === 'refusal') {
        return ['error' => 'Služba AI tento text zpracovat odmítla.'];
    }
    $text = '';
    foreach ($message->content as $block) {
        if (($block->type ?? '') === 'text') {
            $text .= $block->text;
        }
    }
    ai_count_use($message, $what);
    ai_track_tokens($message);
    $text = trim($text);
    return $text === '' ? ['error' => 'Služba AI nevrátila žádný text. Zkuste to znovu.'] : ['text' => $text, 'truncated' => ($message->stopReason ?? '') === 'max_tokens'];
}

/** Ukázkový web: AI se nikdy nevolá (žádné tokeny), funkce vrátí připravený ukázkový výsledek. */
function aif_demo(): bool
{
    return !empty($GLOBALS['DEMO']);
}

/** JSON z odpovědi modelu (i když ho obalí do ```json … ``` nebo připíše větu navíc). Vrací pole, nebo null. */
function aif_json(string $text): ?array
{
    $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false) {
        return null;
    }
    $data = $start !== false && $end !== false && $end > $start ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
    if (is_array($data)) {
        return $data;
    }
    // Useknutá odpověď (dlouhý dokument): zachránit aspoň jednoduché údaje, které stihly přijít celé.
    $out = [];
    foreach (['title', 'category', 'doc_date', 'summary', 'kind', 'core'] as $k) {
        if (preg_match('/"' . $k . '"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $text, $m)) {
            $out[$k] = json_decode('"' . $m[1] . '"') ?? $m[1];
        }
    }
    return isset($out['title']) || isset($out['category']) ? $out + ['partial' => true] : null;
}

/** Založí tabulku (MySQL i SQLite) – sdílená pomůcka pro *_ready() modulů bloku F. */
function aif_create(PDO $pdo, string $name, array $cols, string $pk): void
{
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $types = ['s' => $mysql ? "VARCHAR(191) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''", 'i' => $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0',
        't' => $mysql ? 'MEDIUMTEXT NULL' : "TEXT NOT NULL DEFAULT ''"];
    $defs = implode(', ', array_map(fn($c, $t) => "$c {$types[$t]}", array_keys($cols), $cols));
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS $name ($defs, PRIMARY KEY ($pk))$end");
}
