<?php

namespace App\Platform\Backup;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Replays a DatabaseDumper file against a PDO connection (MySQL/MariaDB or SQLite).
 * Foreign key checks are disabled for the duration; every existing table is dropped first so the
 * database ends up exactly as captured. Dependency-free (also used by public/emergency-rollback.php).
 */
class DatabaseRestorer
{
    protected string $driver;

    public function __construct(protected PDO $pdo, string $driver)
    {
        $this->driver = in_array($driver, ['mysql', 'mariadb'], true) ? 'mysql' : $driver;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * @return array{statements: int, tables_dropped: int}
     */
    public function restore(string $sqlPath): array
    {
        $header = SqlScript::header($sqlPath);
        $dumpDriver = $header['driver'] ?? null;

        if ($dumpDriver !== $this->driver) {
            throw new RuntimeException(sprintf(
                'Exportul a fost făcut pentru „%s”, iar baza de date curentă este „%s”. Restaurarea între tipuri diferite de baze de date nu este suportată.',
                $dumpDriver ?? 'necunoscut', $this->driver,
            ));
        }

        $this->disableForeignKeys();
        $count = 0;
        $inTransaction = false;

        try {
            // SQLite DDL is transactional: a failed restore leaves the previous database untouched.
            // (MySQL/MariaDB DDL auto-commits – there the pre-restore safety backup is the way back.)
            if ($this->driver === 'sqlite') {
                $this->pdo->beginTransaction();
                $inTransaction = true;
            }

            $dropped = $this->dropAllTables();

            foreach (SqlScript::statements($sqlPath) as $statement) {
                if ($this->driver === 'sqlite' && preg_match('/^PRAGMA\s+foreign_keys/i', $statement)) {
                    continue; // cannot change inside a transaction; handled around it
                }

                $this->pdo->exec($statement);
                $count++;
            }

            if ($inTransaction) {
                $this->pdo->commit();
                $inTransaction = false;
            }
        } catch (Throwable $e) {
            if ($inTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->enableForeignKeys();

            throw new RuntimeException('Restaurarea bazei de date a eșuat la instrucțiunea #'.($count + 1).': '.$e->getMessage(), 0, $e);
        }

        $this->enableForeignKeys();

        return ['statements' => $count, 'tables_dropped' => $dropped];
    }

    public function dropAllTables(): int
    {
        if ($this->driver === 'mysql') {
            $rows = $this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);

            foreach ($rows as $row) {
                $name = '`'.str_replace('`', '``', (string) $row[0]).'`';
                $this->pdo->exec((strtoupper((string) ($row[1] ?? '')) === 'VIEW' ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ').$name);
            }

            return count($rows);
        }

        $rows = $this->pdo->query("SELECT type, name FROM sqlite_master WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_NUM);

        foreach ($rows as [$type, $name]) {
            $this->pdo->exec(($type === 'view' ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ').'"'.str_replace('"', '""', (string) $name).'"');
        }

        return count($rows);
    }

    protected function disableForeignKeys(): void
    {
        if ($this->driver === 'mysql') {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            // Backslash escapes are part of the dump format.
            $this->pdo->exec("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_BACKSLASH_ESCAPES', ''), 'ANSI_QUOTES', '')");
        } else {
            if ($this->pdo->inTransaction()) {
                throw new RuntimeException('Restaurarea SQLite nu poate rula în interiorul unei tranzacții.');
            }

            $this->pdo->exec('PRAGMA foreign_keys = OFF');
        }
    }

    protected function enableForeignKeys(): void
    {
        try {
            $this->pdo->exec($this->driver === 'mysql' ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');
        } catch (Throwable) {
            // connection may be gone
        }
    }
}
