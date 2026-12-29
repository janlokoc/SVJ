<?php
declare(strict_types=1);

/*
 * Připojení k databázi s krátkou pamětí jednoho požadavku (12/2026). Jeden web se skládá z desítek modulů a každý si
 * na začátku ověřuje, že jeho tabulky existují; u MySQL to byl pokaždé zvláštní dotaz na server. Seznam tabulek
 * a sloupců se proto přečte jednou a po každé změně struktury se zahodí.
 *
 * db_once(): výsledek dotazu, na který se stejná stránka ptá víckrát. Platí jen do prvního zápisu – kdykoli se
 * kamkoli něco zapíše, paměť se celá zahodí, takže po uložení nikdy nevrátí starý stav.
 */
final class SvjPdo extends PDO
{
    /** @var array<string, mixed> paměť pro db_once() */
    public static array $memo = [];
    private static int $ddl = 0;   // počítadlo změn struktury napříč spojeními (dům bývá otevřený dvěma: db() a tenant_pdo())
    private int $seen = -1;
    private ?array $tables = null;
    private array $columns = [];

    /** Zápis (nebo cokoli, co není zjevně čtení) zahodí paměť dotazů, změna struktury i seznam tabulek a sloupců. */
    public static function noted(string $sql): void
    {
        if (preg_match('/^\s*(SELECT|SHOW|EXPLAIN|DESCRIBE)\b/i', $sql)) {
            return;
        }
        self::$memo = [];
        if (!preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|PRAGMA)\b[^;]*;?\s*$/i', $sql)) {
            self::$ddl++;
        }
    }
    public function exec(string $statement): int|false
    {
        // Tabulka už existuje: dotaz na server je zbytečný (moduly ho posílaly při každém otevření stránky).
        if (preg_match('/^\s*CREATE TABLE IF NOT EXISTS\s+[`"]?(\w+)[`"]?\s*\([^;]*$/i', $statement, $m) && $this->hasTable($m[1])) {
            return 0;
        }
        try {
            return parent::exec($statement);
        } finally {
            self::noted($statement);
        }
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        try {
            return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
        } finally {
            self::noted($query);
        }
    }
    public function rollBack(): bool
    {
        try {
            return parent::rollBack();
        } finally {
            self::$memo = [];
            self::$ddl++;   // SQLite vrací i změny struktury
        }
    }
    private function fresh(): void
    {
        if ($this->seen !== self::$ddl) {
            $this->seen = self::$ddl;
            $this->tables = null;
            $this->columns = [];
        }
    }
    private function mysql(): bool
    {
        return $this->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
    private function loadTables(): array
    {
        $names = parent::query($this->mysql() ? 'SHOW TABLES' : "SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        return $this->tables = array_fill_keys(array_map('strval', $names), true);
    }
    /** „Chybí“ se vždy ověří čerstvým dotazem: tabulku mohl mezitím založit souběžný požadavek. */
    public function hasTable(string $name): bool
    {
        $this->fresh();
        $cached = $this->tables !== null;
        return isset(($this->tables ?? $this->loadTables())[$name]) || ($cached && isset($this->loadTables()[$name]));
    }
    /** Názvy sloupců tabulky; neexistující tabulka = prázdný seznam. */
    public function columns(string $table): array
    {
        $this->fresh();
        if (!$this->hasTable($table)) {
            return [];
        }
        return $this->columns[$table] ??= $this->mysql() ? array_column(parent::query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Field')
            : array_column(parent::query("PRAGMA table_info(\"$table\")")->fetchAll(PDO::FETCH_ASSOC), 'name');
    }
}
final class SvjStatement extends PDOStatement
{
    public function execute(?array $params = null): bool
    {
        try {
            return parent::execute($params);
        } finally {
            SvjPdo::noted($this->queryString);
        }
    }
}
/** Existuje v databázi tabulka? */
function db_has_table(PDO $pdo, string $table): bool
{
    return $pdo instanceof SvjPdo ? $pdo->hasTable($table) : db_columns($pdo, $table) !== [];
}
/** Sloupce tabulky (prázdné, když tabulka není). Spojení, které nezaložil web (nástroje, testy), se ptá pokaždé. */
function db_columns(PDO $pdo, string $table): array
{
    if ($pdo instanceof SvjPdo) {
        return $pdo->columns($table);
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        return array_column($pdo->query("PRAGMA table_info(\"$table\")")->fetchAll(PDO::FETCH_ASSOC), 'name');
    }
    return $pdo->query('SHOW TABLES LIKE ' . $pdo->quote(addcslashes($table, '_%')))->fetch() ? array_column($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Field') : [];
}
/**
 * Výsledek $read pro tento požadavek; podruhé už bez dotazu. $read smí jen číst a výsledek smí záviset jen na klíči a databázi
 * (ne na čase ani na přihlášeném). První zápis kamkoli paměť zahodí.
 */
function db_once(string $key, callable $read): mixed
{
    if (!array_key_exists($key, SvjPdo::$memo)) {
        $value = $read();   // čtení samo může založit tabulku a tím paměť zahodit – ukládá se až po něm
        SvjPdo::$memo[$key] = $value;
    }
    return SvjPdo::$memo[$key];
}
