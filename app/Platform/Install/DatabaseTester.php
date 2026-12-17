<?php

namespace App\Platform\Install;

use PDO;
use PDOException;

/**
 * Live database connection test for the installer (plain PDO, independent of Laravel's config).
 */
class DatabaseTester
{
    /**
     * @param  array{driver?: string, host?: string, port?: int|string, database?: string, username?: string, password?: string, socket?: string}  $config
     * @return array{ok: bool, message: string, details: array<string, mixed>, warnings: list<string>}
     */
    public function test(array $config): array
    {
        $driver = $config['driver'] ?? 'mysql';

        return $driver === 'sqlite' ? $this->testSqlite($config) : $this->testMysql($config);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{ok: bool, message: string, details: array<string, mixed>, warnings: list<string>}
     */
    protected function testMysql(array $config): array
    {
        if (! extension_loaded('pdo_mysql')) {
            return $this->fail('Extensia PHP pdo_mysql nu este activă pe server.');
        }

        $database = (string) ($config['database'] ?? '');
        $dsn = filled($config['socket'] ?? null)
            ? 'mysql:unix_socket='.$config['socket']
            : 'mysql:host='.($config['host'] ?? 'localhost').';port='.(int) ($config['port'] ?? 3306);
        $dsn .= ';dbname='.$database.';charset=utf8mb4';

        try {
            $pdo = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 6,
            ]);
        } catch (PDOException $e) {
            return $this->fail($this->translate($e));
        }

        $warnings = [];

        try {
            $versionString = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $isMaria = stripos($versionString, 'mariadb') !== false;
            preg_match('/(\d+\.\d+\.\d+)(?!.*\d+\.\d+\.\d+)/', $isMaria ? (string) preg_replace('/^5\.5\.5-/', '', $versionString) : $versionString, $m);
            $version = $m[1] ?? '0.0.0';

            if ($isMaria && preg_match('/(\d+\.\d+\.\d+)-MariaDB/i', $versionString, $mm)) {
                $version = $mm[1];
            } elseif (! $isMaria && preg_match('/^(\d+\.\d+\.\d+)/', $versionString, $mm)) {
                $version = $mm[1];
            }

            $min = (string) config($isMaria ? 'platform.install.min_mariadb' : 'platform.install.min_mysql');

            if (version_compare($version, $min, '<')) {
                return $this->fail(sprintf('Versiunea serverului (%s %s) este prea veche. Minimum necesar: %s %s.',
                    $isMaria ? 'MariaDB' : 'MySQL', $version, $isMaria ? 'MariaDB' : 'MySQL', $min));
            }

            if (! $pdo->query("SHOW CHARACTER SET LIKE 'utf8mb4'")->fetch()) {
                return $this->fail('Serverul de baze de date nu suportă setul de caractere utf8mb4 (necesar pentru diacritice și emoji).');
            }

            // Privileges: create / alter / index / insert / drop.
            $probe = 'pg_install_probe_'.bin2hex(random_bytes(3));

            try {
                $pdo->exec("CREATE TABLE `{$probe}` (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(191) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                $pdo->exec("ALTER TABLE `{$probe}` ADD COLUMN extra VARCHAR(32) NULL, ADD INDEX {$probe}_name_idx (name)");
                $pdo->exec("INSERT INTO `{$probe}` (name) VALUES ('ăâîșț')");
                $roundTrip = (string) $pdo->query("SELECT name FROM `{$probe}` LIMIT 1")->fetchColumn();
                $pdo->exec("DROP TABLE `{$probe}`");

                if ($roundTrip !== 'ăâîșț') {
                    $warnings[] = 'Diacriticele nu au fost păstrate corect la testul de scriere – verificați colaționarea bazei de date (recomandat utf8mb4_unicode_ci).';
                }
            } catch (PDOException $e) {
                try {
                    $pdo->exec("DROP TABLE IF EXISTS `{$probe}`");
                } catch (PDOException) {
                }

                return $this->fail('Utilizatorul bazei de date nu are toate drepturile necesare (CREATE, ALTER, INDEX, INSERT, DROP). În cPanel → „MySQL Databases” adăugați utilizatorul la baza de date cu „ALL PRIVILEGES”. Detaliu: '.$this->translate($e));
            }

            $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            $hasMigrations = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'migrations'")->fetchColumn();

            if ($tables > 0) {
                $warnings[] = $hasMigrations
                    ? "Baza de date conține deja {$tables} tabele ale unei instalări anterioare – instalarea va continua peste ele (datele existente se păstrează)."
                    : "Baza de date nu este goală ({$tables} tabele). Recomandat: folosiți o bază de date nouă, dedicată aplicației.";
            }

            $charset = (string) $pdo->query('SELECT @@character_set_database')->fetchColumn();

            if (! str_starts_with($charset, 'utf8mb4')) {
                $warnings[] = "Setul de caractere implicit al bazei de date este „{$charset}”. Tabelele aplicației vor fi create oricum în utf8mb4.";
            }

            return [
                'ok' => true,
                'message' => sprintf('Conexiune reușită: %s %s.', $isMaria ? 'MariaDB' : 'MySQL', $version),
                'details' => ['server' => $isMaria ? 'MariaDB' : 'MySQL', 'version' => $version, 'tables' => $tables, 'charset' => $charset],
                'warnings' => $warnings,
            ];
        } catch (PDOException $e) {
            return $this->fail($this->translate($e));
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{ok: bool, message: string, details: array<string, mixed>, warnings: list<string>}
     */
    protected function testSqlite(array $config): array
    {
        if (! config('platform.install.allow_sqlite', false)) {
            return $this->fail('SQLite este permis doar pentru medii locale de dezvoltare. Pe găzduire folosiți MySQL sau MariaDB.');
        }

        if (! extension_loaded('pdo_sqlite')) {
            return $this->fail('Extensia PHP pdo_sqlite nu este activă.');
        }

        $path = (string) ($config['database'] ?? '');

        if ($path === '' || $path === ':memory:') {
            return $this->fail('Indicați calea completă a fișierului SQLite.');
        }

        if (! is_file($path) && ! (is_dir(dirname($path)) && is_writable(dirname($path)) && @touch($path))) {
            return $this->fail('Fișierul SQLite nu există și nu poate fi creat: '.$path);
        }

        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $version = (string) $pdo->query('SELECT sqlite_version()')->fetchColumn();
        } catch (PDOException $e) {
            return $this->fail('Fișierul SQLite nu poate fi deschis: '.$e->getMessage());
        }

        return [
            'ok' => true,
            'message' => 'Conexiune reușită: SQLite '.$version.' (doar pentru dezvoltare).',
            'details' => ['server' => 'SQLite', 'version' => $version],
            'warnings' => ['SQLite este destinat exclusiv dezvoltării locale.'],
        ];
    }

    protected function translate(PDOException $e): string
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = $e->getMessage();

        return match (true) {
            $code === 1045 => 'Acces refuzat: numele de utilizator sau parola bazei de date sunt greșite. (În cPanel numele au forma „cont_utilizator”.)',
            $code === 1044 => 'Utilizatorul nu are drepturi asupra acestei baze de date. În cPanel → „MySQL Databases” → „Add User To Database” bifați „ALL PRIVILEGES”.',
            $code === 1049 => 'Baza de date indicată nu există. Verificați numele (în cPanel are forma „cont_numebd”) sau creați-o din „MySQL Databases”.',
            $code === 2002 || str_contains($message, 'Connection refused') || str_contains($message, 'No such file') => 'Serverul de baze de date nu răspunde la adresa/portul indicat. Pe cPanel gazda este de obicei „localhost”, portul 3306.',
            $code === 2005 || str_contains($message, 'getaddrinfo') => 'Gazda bazei de date nu a putut fi găsită (nume greșit). Pe cPanel folosiți de obicei „localhost”.',
            $code === 2054 || $code === 2059 => 'Metoda de autentificare a serverului MySQL nu este suportată de această versiune PHP. Contactați furnizorul de găzduire.',
            $code === 1040 => 'Serverul de baze de date are prea multe conexiuni deschise. Încercați din nou peste un minut.',
            $code === 1142 => 'Utilizatorul bazei de date nu are dreptul necesar pentru această operație.',
            default => 'Eroare la conectarea la baza de date: '.preg_replace('/\s+/', ' ', $message),
        };
    }

    /**
     * @return array{ok: bool, message: string, details: array<string, mixed>, warnings: list<string>}
     */
    protected function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'details' => [], 'warnings' => []];
    }
}
