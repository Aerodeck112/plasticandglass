<?php

namespace App\Console\Commands\Platform;

use Illuminate\Console\Command;

class KeygenCommand extends Command
{
    protected $signature = 'platform:keygen {--out= : File to write the SECRET key to (must be outside the repository)}';

    protected $description = 'Generate an Ed25519 key pair for signing update packages';

    public function handle(): int
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $public = base64_encode(sodium_crypto_sign_publickey($pair));

        if ($out = $this->option('out')) {
            $real = realpath(dirname((string) $out)) ?: dirname((string) $out);

            if (str_starts_with($real.'/', base_path().'/')) {
                $this->error('Cheia privată nu trebuie salvată în interiorul proiectului. Alegeți o cale din afara lui.');

                return self::FAILURE;
            }

            file_put_contents((string) $out, $secret."\n");
            @chmod((string) $out, 0600);
            $this->info('Cheia privată a fost scrisă în '.$out.' (permisiuni 600). Păstrați-o în siguranță, în afara depozitului de cod.');
        } else {
            $this->warn('Cheie PRIVATĂ (nu o salvați în depozit; folosiți-o prin --sign-key sau PLATFORM_UPDATE_SIGNING_KEY):');
            $this->line($secret);
        }

        $this->info('Cheie PUBLICĂ – de pus în config/platform.php → update_public_key:');
        $this->line($public);

        return self::SUCCESS;
    }
}
