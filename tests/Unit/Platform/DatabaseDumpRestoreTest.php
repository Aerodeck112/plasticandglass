<?php

namespace Tests\Unit\Platform;

use App\Platform\Backup\DatabaseDumper;
use App\Platform\Backup\DatabaseRestorer;
use App\Platform\Backup\SqlScript;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pure-PHP dump → restore round trip on SQLite (the MariaDB round trip is exercised manually,
 * see docs/BACKUP_RESTORE_GUIDE.md and tests/Feature/Platform/MariaDbBackupTest when PG_TEST_MYSQL_DSN is set).
 */
class DatabaseDumpRestoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/pg-dump-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function pdo(string $name): PDO
    {
        $pdo = new PDO('sqlite:'.$this->dir.'/'.$name);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    private function dump(PDO $pdo, string $file, int $chunk = 500): array
    {
        $dumper = new DatabaseDumper($pdo, 'sqlite');
        $tables = $dumper->tables();
        $handle = fopen($file, 'wb');
        $dumper->writeHeader($handle, ['app_version' => '1.0.0']);

        foreach ($tables as $table) {
            $dumper->writeStructure($handle, $table);
            $cursor = [];
            $guard = 0;

            while (! $dumper->writeRows($handle, $table, $cursor, $chunk, microtime(true) - 1)) {
                $this->assertLessThan(10000, ++$guard, 'resumable dump must make progress');
            }
        }

        $dumper->writeFooter($handle, $tables);
        fclose($handle);

        return $tables;
    }

    private function seed(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, note TEXT NULL, balance NUMERIC(12,2), active INTEGER DEFAULT 1, payload BLOB NULL)');
        $pdo->exec('CREATE UNIQUE INDEX customers_name_unique ON customers (name)');
        $pdo->exec('CREATE TABLE vehicles (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE, plate TEXT)');
        $pdo->exec('CREATE TABLE "odd ""name" (k TEXT, v TEXT)');
        $pdo->exec('CREATE TABLE no_pk (a TEXT, b INTEGER)');
        $pdo->exec('CREATE VIEW active_customers AS SELECT id, name FROM customers WHERE active = 1');
        $pdo->exec('CREATE TRIGGER vehicles_plate_upper AFTER INSERT ON vehicles BEGIN UPDATE vehicles SET plate = upper(plate) WHERE id = NEW.id; END');

        $insert = $pdo->prepare('INSERT INTO customers (name, note, balance, active, payload) VALUES (?, ?, ?, ?, ?)');
        $nasty = [
            "O'Brien; DROP TABLE customers; --",
            "line1\nline2\r\n\ttabbed",
            'backslash \\ and \\\' quote and "double"',
            SqlScript::END,
            "text\n".SqlScript::END."\nmore",
            'Țiriac Șerban – diacritice ăîâșț €',
            '',
            '-- comment like',
            '😀 emoji',
        ];

        foreach ($nasty as $i => $value) {
            $insert->bindValue(1, 'name-'.$i.'-'.$value);
            $insert->bindValue(2, $i % 2 ? null : $value, $i % 2 ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $insert->bindValue(3, $i * 1234.56);
            $insert->bindValue(4, $i % 3 === 0 ? 0 : 1, PDO::PARAM_INT);
            $insert->bindValue(5, $i === 2 ? random_bytes(64)."\0\x1a'\"\\" : null, $i === 2 ? PDO::PARAM_LOB : PDO::PARAM_NULL);
            $insert->execute();
        }

        for ($i = 0; $i < 1300; $i++) {
            $pdo->exec('INSERT INTO vehicles (customer_id, plate) VALUES ('.(($i % 9) + 1).", 'b-{$i}-abc')");
            $pdo->exec("INSERT INTO no_pk (a, b) VALUES ('row {$i}', {$i})");
        }

        $pdo->exec('DELETE FROM vehicles WHERE id > 1250'); // AUTOINCREMENT sequence is now ahead of MAX(id)
        $pdo->exec('INSERT INTO "odd ""name" (k, v) VALUES (\'a\', \'b\')');
    }

    /** @return array<string, string> */
    private function fingerprint(PDO $pdo): array
    {
        $out = [];
        $names = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($names as $table) {
            $quoted = '"'.str_replace('"', '""', $table).'"';
            $rows = $pdo->query("SELECT * FROM {$quoted} ORDER BY 1, 2")->fetchAll(PDO::FETCH_NUM);
            $out[$table] = count($rows).':'.hash('sha256', serialize($rows));
        }

        $out['#schema'] = hash('sha256', serialize($pdo->query("SELECT type, name, tbl_name FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_NUM)));
        $out['#sequence'] = serialize($pdo->query('SELECT name, seq FROM sqlite_sequence ORDER BY name')->fetchAll(PDO::FETCH_NUM));

        return $out;
    }

    public function test_dump_and_restore_round_trip_preserves_schema_rows_and_sequences(): void
    {
        $source = $this->pdo('source.sqlite');
        $this->seed($source);
        $before = $this->fingerprint($source);

        $this->dump($source, $this->dir.'/dump.sql', 100);

        $this->assertSame('sqlite', SqlScript::header($this->dir.'/dump.sql')['driver']);

        // Restore over a database that has DIFFERENT content: everything must be replaced.
        $target = $this->pdo('target.sqlite');
        $target->exec('CREATE TABLE leftover (id INTEGER PRIMARY KEY)');
        $target->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, wrong TEXT)');
        $target->exec("INSERT INTO customers (wrong) VALUES ('stale')");

        $result = (new DatabaseRestorer($target, 'sqlite'))->restore($this->dir.'/dump.sql');

        $this->assertGreaterThan(10, $result['statements']);
        $this->assertSame($before, $this->fingerprint($target));
        $this->assertSame(0, (int) $target->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'leftover'")->fetchColumn());
        $this->assertSame(1, (int) $target->query('PRAGMA foreign_keys')->fetchColumn(), 'foreign keys are re-enabled');
        $this->assertSame([], $target->query('PRAGMA foreign_key_check')->fetchAll());

        // The trigger and view work after restore; AUTOINCREMENT continues after the highest id ever used.
        $target->exec("INSERT INTO vehicles (customer_id, plate) VALUES (1, 'new-plate')");
        $row = $target->query('SELECT id, plate FROM vehicles ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM);
        $this->assertSame([1301, 'NEW-PLATE'], [(int) $row[0], $row[1]]);
        $this->assertGreaterThan(0, (int) $target->query('SELECT COUNT(*) FROM active_customers')->fetchColumn());
    }

    public function test_a_broken_dump_rolls_back_and_leaves_the_sqlite_database_untouched(): void
    {
        $source = $this->pdo('source.sqlite');
        $this->seed($source);
        $this->dump($source, $this->dir.'/dump.sql');

        $handle = fopen($this->dir.'/dump.sql', 'ab');
        SqlScript::writeStatement($handle, 'INSERT INTO table_that_does_not_exist VALUES (1)');
        fclose($handle);

        $target = $this->pdo('target.sqlite');
        $target->exec('CREATE TABLE precious (id INTEGER PRIMARY KEY, v TEXT)');
        $target->exec("INSERT INTO precious (v) VALUES ('keep me')");

        try {
            (new DatabaseRestorer($target, 'sqlite'))->restore($this->dir.'/dump.sql');
            $this->fail('Restore of a broken dump must fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('table_that_does_not_exist', $e->getMessage());
        }

        $this->assertSame('keep me', $target->query('SELECT v FROM precious')->fetchColumn());
        $this->assertSame(1, (int) $target->query('PRAGMA foreign_keys')->fetchColumn());
    }

    public function test_a_dump_for_another_database_type_is_refused(): void
    {
        $handle = fopen($this->dir.'/mysql.sql', 'wb');
        fwrite($handle, "-- Plastic and Glass database export\n-- driver: mysql\n\n");
        SqlScript::writeStatement($handle, 'CREATE TABLE x (id INT)');
        fclose($handle);

        $target = $this->pdo('target.sqlite');
        $target->exec('CREATE TABLE precious (id INTEGER PRIMARY KEY)');

        try {
            (new DatabaseRestorer($target, 'sqlite'))->restore($this->dir.'/mysql.sql');
            $this->fail('Cross-driver restore must be refused.');
        } catch (RuntimeException) {
            $this->assertSame(1, (int) $target->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'precious'")->fetchColumn());
        }
    }
}
