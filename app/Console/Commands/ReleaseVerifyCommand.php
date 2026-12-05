<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\System\ReleaseSignature;
use App\Support\System\SignatureFailure;
use Illuminate\Console\Command;

/**
 * Package 10: verifies the minisign signature of a release package with the public keys of this version – what the
 * self-update does before it installs a package. The release workflow runs it right after signing: a secret key that does
 * not belong to the public key in config/kasmin.php stops the release before anything is published. Admins can check a
 * package they downloaded by hand.
 */
class ReleaseVerifyCommand extends Command
{
    protected $signature = 'kasmin:release:verify {package : the ZIP file} {--signature= : the .minisig file (default: <package>.minisig)} {--name= : the file name the signature must name (default: the name of the package)}';

    protected $description = 'Verify the signature of a Kasmin release package with the public keys of this version';

    public function handle(): int
    {
        $package = $this->argument('package');
        $signature = $this->option('signature');
        $signature = $signature === null || $signature === '' ? $package.'.minisig' : $signature;
        $name = $this->option('name');
        if (! ReleaseSignature::required()) {
            $this->components->warn('This version has no public key for release signatures (config/kasmin.php, release_keys): nothing to verify.');

            return self::SUCCESS;
        }
        if (! is_file($package) || ! is_file($signature)) {
            $this->components->error('Missing file: '.(is_file($package) ? $signature : $package));

            return self::FAILURE;
        }
        try {
            $id = ReleaseSignature::verify($package, (string) file_get_contents($signature), $name === null || $name === '' ? basename($package) : $name);
        } catch (SignatureFailure $e) {
            $this->components->error('Signature invalid: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->components->info('Signature valid (key '.$id.').');

        return self::SUCCESS;
    }
}
