<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateLicenseSigningKey extends Command
{
    protected $signature = 'app:license-keypair';
    protected $description = 'Generate an Ed25519 license signing keypair for external secret-manager provisioning.';

    public function handle(): int
    {
        if (! extension_loaded('sodium')) {
            $this->components->error('The PHP sodium extension is required.');
            return self::FAILURE;
        }
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $kid = 'lic-'.now('UTC')->format('Ymd').'-'.Str::lower(Str::random(8));

        $this->warn('Copy the private key directly into the approved secret manager. Do not save it in source control, application files, or logs.');
        $this->line('LICENSE_SIGNING_KID='.$kid);
        $this->line('LICENSE_ED25519_SECRET_KEY='.base64_encode($secret));
        $this->line('Public key (base64)='.base64_encode($public));
        $this->warn('The private key is printed once. Restrict terminal history/output and rotate it if exposed.');
        sodium_memzero($secret);
        return self::SUCCESS;
    }
}
