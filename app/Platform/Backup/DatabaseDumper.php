<?php

namespace App\Platform\Backup;

use PDO;
use RuntimeException;

/**
 * Pure-PHP database dumper (no mysqldump / exec): MySQL, MariaDB and SQLite.
 *
 * Works table by table and in row chunks so a caller can stop at any chunk boundary and resume
 * later (see BackupManager). Output conventions: App\Platform\Backup\SqlScript.
 *
 * Value handling:
 *  - NULL → NULL; numeric columns → unquoted numbers (floats with full round-trip precision);
 *  - binary columns (BLOB/BINARY/VARBINARY) and strings that are not valid UTF-8 → hex literals;
 *  - text → quoted with driver specific escaping (MySQL: backslash escapes incl. NUL, newline, ^Z;
 *    SQLite: doubled quotes, multi-line/control-char text as CAST(X'..' AS TEXT)).
 */
class DatabaseDumper
{
    protected string $driver;

    /** @var array<string, array{columns: list<string>, numeric: array<string, bool>, binary: array<string, bool>, key: ?string, order: list<string>}> */
    protected array $meta = [];

    public function __construct(protected PDO $pdo, string $driver)
    {
        $this->driver = in_array($driver, ['mysql', 'mariadb'], true) ? 'mysql' : $driver;

        if (! in_array($this->driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Driver de bază de date nesuportat pentru export: {$driver}");
        }
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function serverVersion(): string
    {
        return (string) $this->pdo->query($this->driver === 'mysql' ? 'SELECT VERSION()' : 'SELECT sqlite_version()')->fetchColumn();
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        if ($this->driver === 'mysql') {
            $rows = $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        } else {
            $rows = $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_NUM);
        }

        $tables = array_map(fn (array $row): string => (string) $row[0], $rows);
        sort($tables);

        return $tables;
    }

    public function countRows(string $table): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM '.$this->quoteIdentifier($table))->fetchColumn();
    }

    /**
     * @param  resource  $handle
     * @param  array<string, string>  $extra
     */
    public function writeHeader($handle, array $extra = []): void
    {
        $lines = ['driver' => $this->driver, 'server_version' => $this->serverVersion(), 'created_at' => gmdate('c')] + $extra;

        foreach ($lines as $key => $value) {
            fwrite($handle, '-- '.$key.': '.str_replace(["\r", "\n"], ' ', (string) $value)."\n");
        }

        fwrite($handle, "\n");

        if ($this->driver === 'mysql') {
            SqlScript::writeStatement($handle, 'SET NAMES utf8mb4');
            SqlScript::writeStatement($handle, 'SET FOREIGN_KEY_CHECKS = 0');
            SqlScript::writeStatement($handle, 'SET UNIQUE_CHECKS = 0');
            SqlScript::writeStatement($handle, "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
            SqlScript::writeStatement($handle, "SET time_zone = '+00:00'");
        } else {
            SqlScript::writeStatement($handle, 'PRAGMA foreign_keys = OFF');
        }
    }

    /**
     * @param  resource  $handle
     */
    public function writeStructure($handle, string $table): void
    {
        $quoted = $this->quoteIdentifier($table);
        fwrite($handle, "\n-- Table: {$table}\n");
        SqlScript::writeStatement($handle, 'DROP TABLE IF EXISTS '.$quoted);

        if ($this->driver === 'mysql') {
            $row = $this->pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);
            SqlScript::writeStatement($handle, (string) $row[1]);

            return;
        }

        $stmt = $this->pdo->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?");
        $stmt->execute([$table]);
        SqlScript::writeStatement($handle, (string) $stmt->fetchColumn());
    }

    /**
     * Statements that must run after the data of every table is loaded (SQLite indexes, triggers, sequences).
     *
     * @param  resource  $handle
     * @param  list<string>  $tables
     */
    public function writeFooter($handle, array $tables): void
    {
        if ($this->driver === 'sqlite') {
            fwrite($handle, "\n-- Indexes, triggers, sequences\n");
            $stmt = $this->pdo->query("SELECT sql FROM sqlite_master WHERE type IN ('index', 'trigger', 'view') AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY type, name");

            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sql) {
                SqlScript::writeStatement($handle, (string) $sql);
            }

            $hasSequence = (bool) $this->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'")->fetchColumn();

            if ($hasSequence) {
                SqlScript::writeStatement($handle, 'DELETE FROM sqlite_sequence');

                foreach ($this->pdo->query('SELECT name, seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_NUM) as [$name, $seq]) {
                    if (in_array($name, $tables, true)) {
                        SqlScript::writeStatement($handle, 'INSERT INTO sqlite_sequence (name, seq) VALUES ('.$this->quoteString((string) $name).', '.(int) $seq.')');
                    }
                }
            }

            SqlScript::writeStatement($handle, 'PRAGMA foreign_keys = ON');

            return;
        }

        fwrite($handle, "\n");
        SqlScript::writeStatement($handle, 'SET UNIQUE_CHECKS = 1');
        SqlScript::writeStatement($handle, 'SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Write up to $maxChunks chunks of rows, starting at $cursor (modified in place).
     * Returns true when the table is finished.
     *
     * @param  resource  $handle
     * @param  array{offset?: int, last?: int|string|null, rows?: int}  $cursor
     */
    public function writeRows($handle, string $table, array &$cursor, int $chunkSize = 500, ?float $deadline = null): bool
    {
        $meta = $this->tableMeta($table);
        $quoted = $this->quoteIdentifier($table);
        $columns = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $meta['columns']));
        $cursor += ['offset' => 0, 'last' => null, 'rows' => 0];

        if ($meta['columns'] === []) {
            return true;
        }

        while (true) {
            if ($meta['key'] !== null) {
                $key = $this->quoteIdentifier($meta['key']);
                $sql = "SELECT {$columns} FROM {$quoted}".($cursor['last'] !== null ? " WHERE {$key} > ".$this->number($cursor['last']) : '')." ORDER BY {$key} LIMIT {$chunkSize}";
            } else {
                $order = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $meta['order']));
                $sql = "SELECT {$columns} FROM {$quoted} ORDER BY {$order} LIMIT {$chunkSize} OFFSET ".(int) $cursor['offset'];
            }

            $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

            if ($rows === []) {
                return true;
            }

            $this->writeInsert($handle, $table, $meta, $rows);

            $cursor['offset'] += count($rows);
            $cursor['rows'] += count($rows);

            if ($meta['key'] !== null) {
                $cursor['last'] = end($rows)[$meta['key']];
            }

            if (count($rows) < $chunkSize) {
                return true;
            }

            if ($deadline !== null && microtime(true) >= $deadline) {
                return false;
            }
        }
    }

    /**
     * @param  resource  $handle
     * @param  array{columns: list<string>, numeric: array<string, bool>, binary: array<string, bool>}  $meta
     * @param  list<array<string, mixed>>  $rows
     */
    protected function writeInsert($handle, string $table, array $meta, array $rows): void
    {
        $prefix = 'INSERT INTO '.$this->quoteIdentifier($table).' ('
            .implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $meta['columns'])).') VALUES ';

        $batch = [];
        $bytes = 0;

        foreach ($rows as $row) {
            $values = [];

            foreach ($meta['columns'] as $column) {
                $values[] = $this->literal($row[$column] ?? null, $meta['numeric'][$column] ?? false, $meta['binary'][$column] ?? false);
            }

            $tuple = '('.implode(', ', $values).')';

            if ($batch !== [] && $bytes + strlen($tuple) > 262144) {
                SqlScript::writeStatement($handle, $prefix.implode(', ', $batch));
                $batch = [];
                $bytes = 0;
            }

            $batch[] = $tuple;
            $bytes += strlen($tuple) + 2;
        }

        if ($batch !== []) {
            SqlScript::writeStatement($handle, $prefix.implode(', ', $batch));
        }
    }

    public function literal(mixed $value, bool $numeric = false, bool $binary = false): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? (string) json_encode($value, JSON_PRESERVE_ZERO_FRACTION) : 'NULL';
        }

        if (is_resource($value)) {
            $value = (string) stream_get_contents($value);
        }

        $value = (string) $value;

        if ($numeric && preg_match('/^-?\d+(\.\d+)?([eE][+-]?\d+)?$/D', $value)) {
            return $value;
        }

        if ($binary || ! mb_check_encoding($value, 'UTF-8')) {
            if ($value === '') {
                return "''";
            }

            return ($this->driver === 'mysql' ? '0x' : "X'").bin2hex($value).($this->driver === 'mysql' ? '' : "'");
        }

        return $this->quoteString($value);
    }

    public function quoteString(string $value): string
    {
        if ($this->driver === 'mysql') {
            return "'".strtr($value, [
                '\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", '"' => '\\"', "\x1a" => '\\Z',
            ])."'";
        }

        // SQLite has no backslash escapes; keep every statement free of raw control characters.
        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
            return "CAST(X'".bin2hex($value)."' AS TEXT)";
        }

        return "'".str_replace("'", "''", $value)."'";
    }

    public function quoteIdentifier(string $name): string
    {
        return $this->driver === 'mysql'
            ? '`'.str_replace('`', '``', $name).'`'
            : '"'.str_replace('"', '""', $name).'"';
    }

    protected function number(mixed $value): string
    {
        return is_int($value) || (is_string($value) && preg_match('/^-?\d+$/D', $value)) ? (string) $value : '0';
    }

    /**
     * @return array{columns: list<string>, numeric: array<string, bool>, binary: array<string, bool>, key: ?string, order: list<string>}
     */
    protected function tableMeta(string $table): array
    {
        if (isset($this->meta[$table])) {
            return $this->meta[$table];
        }

        $columns = $numeric = $binary = $primary = [];
        $integerPk = false;

        if ($this->driver === 'mysql') {
            foreach ($this->pdo->query('SHOW COLUMNS FROM '.$this->quoteIdentifier($table))->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if (stripos((string) $col['Extra'], 'GENERATED') !== false) {
                    continue; // virtual / stored generated columns cannot be inserted
                }

                $name = (string) $col['Field'];
                $type = strtolower((string) $col['Type']);
                $columns[] = $name;
                $numeric[$name] = (bool) preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real|year)/', $type);
                $binary[$name] = (bool) preg_match('/^(tinyblob|blob|mediumblob|longblob|binary|varbinary|bit|geometry|point)/', $type);

                if ($col['Key'] === 'PRI') {
                    $primary[] = $name;
                    $integerPk = (bool) preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)/', $type);
                }
            }
        } else {
            foreach ($this->pdo->query('PRAGMA table_xinfo('.$this->quoteIdentifier($table).')')->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if ((int) ($col['hidden'] ?? 0) !== 0) {
                    continue; // generated columns
                }

                $name = (string) $col['name'];
                $type = strtolower((string) $col['type']);
                $columns[] = $name;
                $numeric[$name] = (bool) preg_match('/int|real|floa|doub|num|dec/', $type);
                $binary[$name] = str_contains($type, 'blob');

                if ((int) $col['pk'] > 0) {
                    $primary[] = $name;
                    $integerPk = str_contains($type, 'int');
                }
            }
        }

        $key = count($primary) === 1 && $integerPk ? $primary[0] : null;

        return $this->meta[$table] = [
            'columns' => $columns,
            'numeric' => $numeric,
            'binary' => $binary,
            'key' => $key,
            'order' => $primary !== [] ? $primary : $columns,
        ];
    }
}
