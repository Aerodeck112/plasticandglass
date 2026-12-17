<?php

namespace App\Platform\Backup\Destinations;

use RuntimeException;

/**
 * FTP / FTPS (explicit TLS) destination using PHP's ftp extension.
 */
class FtpDestination implements Destination
{
    public function __construct(
        protected string $host,
        protected int $port = 21,
        protected string $username = '',
        protected string $password = '',
        protected string $path = '/',
        protected bool $ssl = true,
        protected bool $passive = true,
        protected int $timeout = 20,
    ) {}

    public function label(): string
    {
        return ($this->ssl ? 'FTPS' : 'FTP').' '.$this->host;
    }

    public function test(): string
    {
        $connection = $this->connect();

        try {
            $name = '.pg-backup-test-'.bin2hex(random_bytes(4)).'.txt';
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, 'plasticandglass backup test '.gmdate('c'));
            rewind($stream);

            if (! @ftp_fput($connection, $name, $stream, FTP_BINARY)) {
                throw new RuntimeException('Conectare reușită, dar scrierea în directorul „'.$this->path.'” a fost refuzată (drepturi insuficiente?).');
            }

            fclose($stream);
            @ftp_delete($connection, $name);
        } finally {
            @ftp_close($connection);
        }

        return 'Conexiune '.$this->label().' reușită; scrierea în „'.$this->path.'” funcționează.';
    }

    public function upload(string $localPath, string $remoteName, array &$state, ?float $deadline = null): bool
    {
        $connection = $this->connect();

        try {
            $remoteName = basename($remoteName);
            $temp = $remoteName.'.part';
            $size = (int) filesize($localPath);
            $handle = fopen($localPath, 'rb');

            if ($handle === false) {
                throw new RuntimeException('Fișierul local nu poate fi citit.');
            }

            // Resume a partial upload when the server reports its size.
            $offset = 0;
            $remoteSize = @ftp_size($connection, $temp);

            if ($remoteSize > 0 && $remoteSize <= $size && ! empty($state['started'])) {
                $offset = $remoteSize;
            }

            $state['started'] = true;
            $result = @ftp_nb_fput($connection, $temp, $handle, FTP_BINARY, $offset);

            while ($result === FTP_MOREDATA) {
                if ($deadline !== null && microtime(true) >= $deadline) {
                    fclose($handle);

                    return false; // connection closes in finally; next slice resumes from ftp_size
                }

                $result = @ftp_nb_continue($connection);
            }

            fclose($handle);

            if ($result !== FTP_FINISHED) {
                throw new RuntimeException('Transferul FTP a fost întrerupt.');
            }

            if (@ftp_size($connection, $temp) !== -1 && @ftp_size($connection, $temp) !== $size) {
                throw new RuntimeException('Fișierul transferat are altă dimensiune decât originalul.');
            }

            @ftp_delete($connection, $remoteName);

            if (! @ftp_rename($connection, $temp, $remoteName)) {
                throw new RuntimeException('Fișierul transferat nu a putut fi redenumit pe server.');
            }

            return true;
        } finally {
            @ftp_close($connection);
        }
    }

    /**
     * @return \FTP\Connection
     */
    protected function connect()
    {
        if (! extension_loaded('ftp')) {
            throw new RuntimeException('Extensia PHP „ftp” nu este activă pe acest server.');
        }

        if ($this->host === '') {
            throw new RuntimeException('Gazda FTP nu este completată.');
        }

        if ($this->ssl && ! function_exists('ftp_ssl_connect')) {
            throw new RuntimeException('PHP nu are suport FTPS (ftp_ssl_connect). Dezactivați „TLS” sau contactați furnizorul.');
        }

        $connection = $this->ssl
            ? @ftp_ssl_connect($this->host, $this->port ?: 21, $this->timeout)
            : @ftp_connect($this->host, $this->port ?: 21, $this->timeout);

        if ($connection === false) {
            throw new RuntimeException("Serverul FTP {$this->host}:{$this->port} nu răspunde".($this->ssl ? ' (sau nu acceptă TLS)' : '').'.');
        }

        if (! @ftp_login($connection, $this->username, $this->password)) {
            @ftp_close($connection);

            throw new RuntimeException('Autentificare FTP eșuată: utilizator sau parolă greșite.');
        }

        @ftp_pasv($connection, $this->passive);

        $path = trim($this->path) === '' ? '/' : $this->path;

        if ($path !== '/' && ! @ftp_chdir($connection, $path)) {
            // try to create the directory chain
            $current = str_starts_with($path, '/') ? '/' : '';

            foreach (array_filter(explode('/', $path)) as $segment) {
                $current .= ($current === '' || $current === '/' ? '' : '/').$segment;

                if (! @ftp_chdir($connection, $current)) {
                    @ftp_mkdir($connection, $current);
                }
            }

            if (! @ftp_chdir($connection, $path)) {
                @ftp_close($connection);

                throw new RuntimeException("Directorul FTP „{$path}” nu există și nu poate fi creat.");
            }
        }

        return $connection;
    }
}
