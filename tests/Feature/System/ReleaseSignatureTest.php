<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Support\System\ReleaseSignature;
use App\Support\System\SignatureFailure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\Minisign;
use Tests\TestCase;

/**
 * The minisign signatures of the release packages (ReleaseSignature), with key pairs made in the test.
 */
class ReleaseSignatureTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->dir = sys_get_temp_dir().'/kasmin-signature-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** A package of release v1.2.0 (its content only matters to the signature). */
    private function package(string $content = 'the package'): string
    {
        $file = $this->dir.'/kasmin-v1.2.0.zip';
        file_put_contents($file, $content);

        return $file;
    }

    /**
     * @param  array{secret: non-empty-string, public: string, id: string, id_bytes: string}  $key
     * @return list<array{id: string, key: string}>
     */
    private static function keys(array $key): array
    {
        $parsed = ReleaseSignature::parsePublicKey($key['public']);
        self::assertNotNull($parsed);

        return [$parsed];
    }

    private function failure(callable $verify): string
    {
        try {
            $verify();
        } catch (SignatureFailure $e) {
            return $e->reason;
        }
        $this->fail('the signature was accepted');
    }

    public function test_a_valid_signature_verifies_in_both_formats_of_minisign(): void
    {
        $key = Minisign::keyPair();
        $file = $this->package(str_repeat('x', 3 * 1048576 + 17)); // more than one piece of the BLAKE2b hash
        $this->assertSame($key['id'], ReleaseSignature::parsePublicKey($key['public'])['id'] ?? null);
        foreach ([true, false] as $hashed) {
            $minisig = Minisign::sign($key, (string) file_get_contents($file), "timestamp:1767711627\tfile:kasmin-v1.2.0.zip\thashed", $hashed);
            $this->assertSame($hashed ? 'ED' : 'Ed', ReleaseSignature::parse($minisig)['algorithm']);
            $this->assertSame($key['id'], ReleaseSignature::verify($file, $minisig, 'kasmin-v1.2.0.zip', self::keys($key)));
            $this->assertSame($key['id'], ReleaseSignature::verify($file, $minisig, null, self::keys($key)), 'no file name to check');
        }
        // The comment of the release workflow: spaces instead of tabs.
        $minisig = Minisign::sign($key, 'the package', 'timestamp:1767711627 file:kasmin-v1.2.0.zip tag:v1.2.0');
        file_put_contents($file, 'the package');
        $this->assertSame($key['id'], ReleaseSignature::verify($file, $minisig, 'kasmin-v1.2.0.zip', self::keys($key)));
    }

    public function test_a_changed_package_comment_key_or_name_is_refused(): void
    {
        $key = Minisign::keyPair();
        $file = $this->package();
        $keys = self::keys($key);
        foreach ([true, false] as $hashed) {
            $minisig = Minisign::sign($key, 'the package', 'file:kasmin-v1.2.0.zip', $hashed);

            file_put_contents($file, 'the package, changed');
            $this->assertSame(ReleaseSignature::INVALID, $this->failure(fn () => ReleaseSignature::verify($file, $minisig, 'kasmin-v1.2.0.zip', $keys)), 'changed package');
            file_put_contents($file, 'the package');

            $changed = Minisign::withComment($minisig, 'file:kasmin-v9.9.9.zip');
            $this->assertSame(ReleaseSignature::COMMENT, $this->failure(fn () => ReleaseSignature::verify($file, $changed, 'kasmin-v9.9.9.zip', $keys)), 'changed trusted comment');

            $this->assertSame(ReleaseSignature::FILE, $this->failure(fn () => ReleaseSignature::verify($file, $minisig, 'kasmin-v1.3.0.zip', $keys)), 'signature of another package');

            $other = Minisign::keyPair();
            $this->assertSame(ReleaseSignature::UNKNOWN_KEY, $this->failure(fn () => ReleaseSignature::verify($file, Minisign::sign($other, 'the package', 'file:kasmin-v1.2.0.zip', $hashed), null, $keys)), 'another key');
            // Signed with another key that claims the id of the known one.
            $forged = Minisign::sign($other, 'the package', 'file:kasmin-v1.2.0.zip', $hashed, $key['id_bytes']);
            $this->assertSame(ReleaseSignature::INVALID, $this->failure(fn () => ReleaseSignature::verify($file, $forged, null, $keys)), 'wrong key behind a known key id');
        }
        foreach (['', 'not a signature', "untrusted comment: x\nAAAA\ntrusted comment: y\nAAAA", str_replace('trusted comment: ', 'comment: ', Minisign::sign($key, 'the package', 'x'))] as $text) {
            $this->assertSame(ReleaseSignature::FORMAT, $this->failure(fn () => ReleaseSignature::verify($file, $text, null, $keys)));
        }
        $this->assertSame(ReleaseSignature::INVALID, $this->failure(fn () => ReleaseSignature::verify($this->dir.'/missing.zip', Minisign::sign($key, 'the package', 'x'), null, $keys)));
    }

    public function test_the_keys_come_from_the_configuration_and_a_wrong_key_id_is_refused(): void
    {
        $this->assertTrue(ReleaseSignature::required(), 'the public key of the project is part of the code');
        config(['kasmin.release_keys' => []]);
        $this->assertFalse(ReleaseSignature::required());
        $this->assertSame('info', ReleaseSignature::status()['status']);
        $key = Minisign::keyPair();
        $file = $this->package();
        $minisig = Minisign::sign($key, 'the package', 'file:kasmin-v1.2.0.zip');
        $this->assertSame(ReleaseSignature::UNKNOWN_KEY, $this->failure(fn () => ReleaseSignature::verify($file, $minisig)));

        config(['kasmin.release_keys' => [$key['id'] => $key['public']]]);
        $this->assertTrue(ReleaseSignature::required());
        $this->assertSame($key['id'], ReleaseSignature::verify($file, $minisig, 'kasmin-v1.2.0.zip'));
        $this->assertSame(['status' => 'ok', 'text' => (string) __('system.signature.on', ['ids' => $key['id']])], ReleaseSignature::status());

        // A key id that does not belong to the key (a copying mistake): the key is not used, the system status is red.
        config(['kasmin.release_keys' => ['0123456789ABCDEF' => $key['public']]]);
        $this->assertTrue(ReleaseSignature::required(), 'still required: a broken key never turns the check off');
        $this->assertSame([], ReleaseSignature::keys());
        $this->assertSame(['0123456789ABCDEF'], ReleaseSignature::problems());
        $this->assertSame('error', ReleaseSignature::status()['status']);
        $this->assertSame(ReleaseSignature::UNKNOWN_KEY, $this->failure(fn () => ReleaseSignature::verify($file, $minisig)));
        config(['kasmin.release_keys' => [$key['id'] => 'RWnot-a-key']]);
        $this->assertSame([$key['id']], ReleaseSignature::problems());

        // Key rotation: the old and the new key side by side.
        $new = Minisign::keyPair();
        config(['kasmin.release_keys' => [$key['id'] => $key['public'], $new['id'] => $new['public']]]);
        $this->assertSame($new['id'], ReleaseSignature::verify($file, Minisign::sign($new, 'the package', 'file:kasmin-v1.2.0.zip'), 'kasmin-v1.2.0.zip'));
        $this->assertSame($key['id'], ReleaseSignature::verify($file, $minisig, 'kasmin-v1.2.0.zip'));
    }

    public function test_kasmin_and_the_set_up_script_know_the_same_public_keys(): void
    {
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $config = config('kasmin.release_keys'); // not changed by this test: the file
        $this->assertIsArray($config);
        $this->assertSame($config, \KASMIN_RELEASE_KEYS);
        foreach ($config as $id => $public) {
            $this->assertSame((string) $id, ReleaseSignature::parsePublicKey(is_string($public) ? $public : '')['id'] ?? null, 'key id and key belong together');
        }
        // The first signed version is set together with the first key.
        if ($config === []) {
            $this->assertSame('', \KASMIN_SIGNED_SINCE);
        } else {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', \KASMIN_SIGNED_SINCE);
        }
    }

    public function test_the_command_verifies_a_package_as_the_release_workflow_does(): void
    {
        $key = Minisign::keyPair();
        $file = $this->package();
        config(['kasmin.release_keys' => []]);
        // Without a key nothing is verified – code 1, so that a script never takes it for a valid signature.
        $this->assertSame(1, Artisan::call('kasmin:release:verify', ['package' => $file]), 'no key yet: nothing verified');
        $this->assertStringContainsString('the package was not verified', Artisan::output());
        config(['kasmin.release_keys' => [$key['id'] => $key['public']]]);
        $this->assertSame(1, Artisan::call('kasmin:release:verify', ['package' => $file]), 'no signature');
        file_put_contents($file.'.minisig', Minisign::sign($key, 'the package', "timestamp:1\tfile:kasmin-v1.2.0.zip"));
        $this->assertSame(0, Artisan::call('kasmin:release:verify', ['package' => $file]));
        $this->assertStringContainsString('Signature valid (key '.$key['id'].')', Artisan::output());
        $this->assertSame(1, Artisan::call('kasmin:release:verify', ['package' => $file, '--name' => 'kasmin-v1.3.0.zip']));
        file_put_contents($file, 'changed');
        $this->assertSame(1, Artisan::call('kasmin:release:verify', ['package' => $file]));
        $this->assertStringContainsString('the package was changed after it was signed', Artisan::output());
    }

    /**
     * The secret key is only in a job that runs no dependency of Kasmin. Composer, npm, Vite and
     * artisan run third-party code; in the same job they could read the key (e.g. through $GITHUB_ENV for a later step).
     */
    public function test_the_release_workflow_signs_in_a_job_without_dependencies(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/release.yml'));
        $this->assertIsArray($workflow);
        $this->assertSame(['contents' => 'read'], $workflow['permissions'] ?? null, 'write access only where it is needed');
        $str = fn (mixed $value): string => is_string($value) ? $value : '';
        $arr = fn (mixed $value): array => is_array($value) ? $value : [];
        $signing = [];
        foreach ($arr($workflow['jobs'] ?? null) as $name => $job) {
            $this->assertIsArray($job);
            $text = (string) json_encode($job);
            if (($job['environment'] ?? null) === null) {
                $this->assertStringNotContainsString('KASMIN_SIGNING_KEY', $text, "job {$name}");
                $this->assertStringNotContainsString('secrets.', str_replace('secrets.GITHUB_TOKEN', '', $text), "job {$name}: no secret");
                if ($name !== 'publish-unsigned') {
                    $this->assertNotSame('write', $arr($job['permissions'] ?? null)['contents'] ?? null, "job {$name}");
                }

                continue;
            }
            $signing[] = $job;
            $this->assertSame('release', $job['environment']);
            foreach ($arr($job['steps'] ?? null) as $step) {
                $this->assertIsArray($step);
                $this->assertMatchesRegularExpression('#^actions/#', $str($step['uses'] ?? 'actions/none'), "job {$name}: only actions of GitHub");
                $this->assertDoesNotMatchRegularExpression('/\b(composer|npm|npx|artisan|vendor\/)/', $str($step['run'] ?? null), "job {$name}: no dependency of Kasmin");
            }
        }
        $this->assertCount(1, $signing);
        // The job with the key runs only for a stable tag, decided by the ref of the run; everything else is published by a
        // job without the environment, which writes releases but runs no dependency and publishes no signature.
        $jobs = $arr($workflow['jobs'] ?? null);
        $this->assertSame("startsWith(github.ref, 'refs/tags/v') && !contains(github.ref_name, '-')", $arr($jobs['publish'] ?? null)['if'] ?? null);
        $this->assertSame("\${{ !(startsWith(github.ref, 'refs/tags/v') && !contains(github.ref_name, '-')) }}", $arr($jobs['publish-unsigned'] ?? null)['if'] ?? null);
        foreach ($arr($arr($jobs['publish-unsigned'] ?? null)['steps'] ?? null) as $step) {
            $this->assertIsArray($step);
            $this->assertMatchesRegularExpression('#^actions/#', $str($step['uses'] ?? 'actions/none'), 'publish-unsigned: only actions of GitHub');
            $this->assertDoesNotMatchRegularExpression('/\b(composer|npm|npx|artisan|vendor\/|minisign)\b/', $str($step['run'] ?? null), 'publish-unsigned: no dependency, no signature');
        }

        // The step that verifies the signature, run against a copy of the set-up script with a public key.
        $verifyStep = collect($arr($signing[0]['steps'] ?? null))->first(fn ($step) => is_array($step) && ($step['name'] ?? null) === 'Verify the signature');
        $run = $str($arr($verifyStep)['run'] ?? null);
        $this->assertSame(1, preg_match("/php -r '(.*)' \"\\\$TAG\"/s", $run, $m), $run);
        $this->assertArrayHasKey(1, $m);
        $key = Minisign::keyPair();
        File::ensureDirectoryExists($this->dir.'/installer');
        $script = (string) preg_replace('/^const KASMIN_RELEASE_KEYS = \[.*?\];$/ms', 'const KASMIN_RELEASE_KEYS = ['.var_export($key['id'], true).' => '.var_export($key['public'], true).'];',
            (string) file_get_contents(base_path('installer/kasmin-setup.php')), 1);
        file_put_contents($this->dir.'/installer/kasmin-setup.php', $script);
        $code = str_replace('/tmp/pkg/', $this->dir.'/', $m[1] ?? '');
        $verify = fn (string $tag): Process => tap(new Process([PHP_BINARY, '-r', $code, $tag], $this->dir))->run();
        file_put_contents($this->dir.'/kasmin-v1.2.0.zip', 'the package');
        $this->assertFalse($verify('v1.2.0')->isSuccessful(), 'no signature');
        file_put_contents($this->dir.'/kasmin-v1.2.0.zip.minisig', Minisign::sign($key, 'the package', 'timestamp:1 file:kasmin-v1.2.0.zip tag:v1.2.0'));
        // The set-up script of the release is verified as well, by its own name.
        file_put_contents($this->dir.'/kasmin-setup.php', 'the script');
        $this->assertFalse($verify('v1.2.0')->isSuccessful(), 'the set-up script without a signature');
        file_put_contents($this->dir.'/kasmin-setup.php.minisig', Minisign::sign($key, 'the script', 'timestamp:1 file:kasmin-v1.2.0.zip tag:v1.2.0'));
        $this->assertFalse($verify('v1.2.0')->isSuccessful(), 'the signature of the set-up script names another file');
        file_put_contents($this->dir.'/kasmin-setup.php.minisig', Minisign::sign($key, 'the script', 'timestamp:1 file:kasmin-setup.php tag:v1.2.0'));
        // Requirements.json of the release is signed and verified as well.
        file_put_contents($this->dir.'/requirements.json', '{"version": "1.2.0"}');
        $this->assertFalse($verify('v1.2.0')->isSuccessful(), 'requirements.json without a signature');
        file_put_contents($this->dir.'/requirements.json.minisig', Minisign::sign($key, '{"version": "1.2.0"}', 'timestamp:1 file:requirements.json tag:v1.2.0'));
        $ok = $verify('v1.2.0');
        $this->assertTrue($ok->isSuccessful(), $ok->getErrorOutput().$ok->getOutput());
        $this->assertStringContainsString('kasmin-v1.2.0.zip: signature valid (key '.$key['id'].')', $ok->getOutput());
        $this->assertStringContainsString('kasmin-setup.php: signature valid (key '.$key['id'].')', $ok->getOutput());
        $this->assertStringContainsString('requirements.json: signature valid (key '.$key['id'].')', $ok->getOutput());
        file_put_contents($this->dir.'/kasmin-v1.2.0.zip.minisig', Minisign::sign(Minisign::keyPair(), 'the package', 'file:kasmin-v1.2.0.zip'));
        $this->assertFalse($verify('v1.2.0')->isSuccessful(), 'another key');
    }

    /**
     * The job publish (environment release, contents: write) pastes no expression into a script, checks the
     * names the job package (third-party code, no secret) hands over against the ref of the run, and publishes only the files
     * of a release.
     */
    public function test_the_publish_job_checks_what_the_package_job_hands_over(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/release.yml'));
        $this->assertIsArray($workflow);
        $jobs = is_array($workflow['jobs'] ?? null) ? $workflow['jobs'] : [];
        foreach ($jobs as $name => $job) {
            foreach ((is_array($job) && is_array($job['steps'] ?? null) ? $job['steps'] : []) as $step) {
                $run = is_array($step) && is_string($step['run'] ?? null) ? $step['run'] : '';
                $this->assertStringNotContainsString('${{', $run, "job {$name}: an expression in a script – pass it through env");
            }
        }
        $stepsOf = fn (string $job): array => is_array($jobs[$job] ?? null) && is_array($jobs[$job]['steps'] ?? null) ? $jobs[$job]['steps'] : [];
        $checkOf = function (string $job) use ($stepsOf): \Closure {
            $check = is_array($stepsOf($job)[0] ?? null) ? $stepsOf($job)[0] : [];
            $this->assertSame('Check what the job package handed over', $check['name'] ?? null, "the first step of the job {$job}");
            $script = is_string($check['run'] ?? null) ? $check['run'] : '';

            return fn (array $env): bool => (new Process(['bash', '-e', '-c', $script], $this->dir, $env + ['PATH' => (string) getenv('PATH')]))->run() === 0;
        };
        $tag = ['GITHUB_REF' => 'refs/tags/v1.2.0', 'GITHUB_REF_NAME' => 'v1.2.0', 'TAG' => 'v1.2.0', 'PKG_VERSION' => '1.2.0', 'PRERELEASE' => 'false'];
        $pre = ['GITHUB_REF' => 'refs/tags/v1.3.0-rc.1', 'GITHUB_REF_NAME' => 'v1.3.0-rc.1', 'TAG' => 'v1.3.0-rc.1', 'PKG_VERSION' => '1.3.0-rc.1', 'PRERELEASE' => 'true'];
        $develop = ['GITHUB_REF' => 'refs/heads/develop', 'GITHUB_REF_NAME' => 'develop', 'TAG' => 'dev-develop', 'PKG_VERSION' => '1.2.0+develop.abc1234', 'PRERELEASE' => 'true'];

        // The job with the key takes only a stable release.
        $run = $checkOf('publish');
        $this->assertTrue($run($tag), 'a release tag');
        $this->assertFalse($run($pre), 'a pre-release is not signed');
        $this->assertFalse($run($develop), 'the development release is not signed');
        $this->assertFalse($run(['TAG' => 'v1.1.0'] + $tag), 'the name of another release');
        $this->assertFalse($run(['TAG' => 'dev-develop'] + $tag), 'the development release for a tag');
        $this->assertFalse($run(['PKG_VERSION' => '1.1.0'] + $tag), 'the version of another release');
        $this->assertFalse($run(['PKG_VERSION' => '1.2.0"; touch pwned; "'] + $tag), 'a version that is none');
        $this->assertFalse($run(['PRERELEASE' => 'true'] + $tag), 'a stable release is no pre-release');
        $this->assertFalse($run(['PRERELEASE' => 'false; touch pwned'] + $tag), 'a flag that is none');

        // The job without the key takes the others.
        $unsigned = $checkOf('publish-unsigned');
        $this->assertTrue($unsigned($pre), 'a pre-release');
        $this->assertFalse($unsigned($develop), 'no development release of develop any more (test review, December 2026)');
        $this->assertFalse($unsigned($tag), 'a stable release is never published unsigned');
        $this->assertFalse($unsigned(['TAG' => 'v1.2.0'] + $pre), 'the name of a stable release');
        $this->assertFalse($unsigned(['GITHUB_REF' => 'refs/heads/feature', 'GITHUB_REF_NAME' => 'feature', 'TAG' => 'dev-feature'] + $develop), 'another branch');
        $this->assertFalse($unsigned(['PKG_VERSION' => '1.3.0'] + $pre), 'a version without a suffix');
        $this->assertFalse($unsigned(['PRERELEASE' => 'false'] + $pre), 'the flag');
        $this->assertFileDoesNotExist($this->dir.'/pwned');

        $publishRun = function (string $job) use ($stepsOf): string {
            $publish = collect($stepsOf($job))->first(fn ($step) => is_array($step) && ($step['name'] ?? null) === 'Publish');

            return is_array($publish) && is_string($publish['run'] ?? null) ? $publish['run'] : '';
        };
        $this->assertStringNotContainsString('/tmp/pkg/*', $publishRun('publish'), 'only the files of a release are published');
        $this->assertStringContainsString('"kasmin-${TAG}.zip" "kasmin-${TAG}.zip.sha256" "kasmin-${TAG}.zip.minisig"', $publishRun('publish'));
        $this->assertStringContainsString('kasmin-setup.php kasmin-setup.php.minisig requirements.json requirements.json.minisig', $publishRun('publish'), '101B: the set-up script with its signature; N2: requirements.json as well');
        $this->assertStringNotContainsString('minisig', $publishRun('publish-unsigned'));
        $this->assertStringNotContainsString('/tmp/pkg/*', $publishRun('publish-unsigned'));
        // The set-up script comes from the checkout of the tag, never from the artifact of the job package (built with
        // the requirements and texts of the tag, plain PHP of the repository; requirements.json made from the checkout as well).
        $sign = collect($stepsOf('publish'))->first(fn ($step) => is_array($step) && ($step['name'] ?? null) === 'Sign the package');
        $signRun = is_array($sign) && is_string($sign['run'] ?? null) ? $sign['run'] : '';
        $this->assertStringContainsString('php installer/build-setup.php /tmp/pkg/kasmin-setup.php', $signRun);
        $this->assertStringContainsString('file_get_contents("requirements.json")', $signRun);
        $this->assertStringContainsString('> /tmp/pkg/requirements.json', $signRun);
        // No signature of the artifact survives – removed before anything is signed.
        $this->assertLessThan((int) strpos($signRun, 'php installer/build-setup.php'), (int) strpos($signRun, 'rm -f /tmp/pkg/*.minisig'));
        $this->assertStringContainsString('rm -f /tmp/pkg/*.minisig', $signRun);
        $this->assertStringContainsString('for file in "${name}.zip" "${name}.zip.sha256" kasmin-setup.php requirements.json; do', $signRun);
    }

    /**
     * The OIDC token for the keyless signature of the image (cosign) only in a job of its own after the build, never for a
     * pull request, without a checkout (it runs no code of the repository) and only with a digest that is one.
     */
    public function test_the_docker_image_is_signed_in_a_job_of_its_own_never_for_a_pull_request(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/ci.yml'));
        $this->assertIsArray($workflow);
        $jobs = is_array($workflow['jobs'] ?? null) ? $workflow['jobs'] : [];
        $withToken = [];
        foreach ($jobs as $name => $job) {
            $this->assertIsArray($job);
            if (is_array($job['permissions'] ?? null) && ($job['permissions']['id-token'] ?? null) === 'write') {
                $withToken[] = $name;
            }
            if ($name !== 'docker-sign') {
                $this->assertStringNotContainsString('cosign', (string) json_encode($job), "job {$name}");
            }
        }
        $this->assertSame(['docker-sign'], $withToken, 'id-token: write only in the job that signs');
        $this->assertArrayNotHasKey('id-token', (array) ($workflow['permissions'] ?? []));
        $sign = is_array($jobs['docker-sign'] ?? null) ? $jobs['docker-sign'] : [];
        $this->assertSame(['docker'], $sign['needs'] ?? null);
        $this->assertStringContainsString("github.event_name != 'pull_request'", is_string($sign['if'] ?? null) ? $sign['if'] : '');
        $this->assertStringContainsString("needs.docker.outputs.published == 'true'", is_string($sign['if'] ?? null) ? $sign['if'] : '');
        $steps = is_array($sign['steps'] ?? null) ? $sign['steps'] : [];
        $this->assertNotContains('actions/checkout@v7', array_map(fn ($step) => is_array($step) ? ($step['uses'] ?? null) : null, $steps), 'no code of the repository');
        $run = collect($steps)->map(fn ($step) => is_array($step) && is_string($step['run'] ?? null) ? $step['run'] : '')->implode("\n");
        $this->assertStringNotContainsString('${{', $run);
        $script = 'cosign() { echo "signed $*"; }; '.$run;
        $sign = fn (string $digest): Process => tap(new Process(['bash', '-e', '-c', $script], null, ['DIGEST' => $digest, 'GITHUB_REPOSITORY' => 'kasmin-org/kasmin', 'PATH' => (string) getenv('PATH')]))->run();
        $digest = 'sha256:'.str_repeat('ab', 32);
        $this->assertSame("signed sign --yes ghcr.io/kasmin-org/kasmin@{$digest}\n", $sign($digest)->getOutput());
        $this->assertFalse($sign('')->isSuccessful(), 'no digest');
        $this->assertFalse($sign('latest; touch /tmp/pwned')->isSuccessful(), 'no digest');
    }

    /**
     * The image of a pull request from a branch of the repository is published as :<branch>. A branch named
     * like a tag of the release images (latest, main, develop, 1.2.0, 1.2, 1, sha-…) overwrote that image with code no review
     * had accepted – unsigned, but whoever pulls :latest without cosign got it. Such a branch gets "branch-" in front.
     */
    public function test_review_after_065_a_branch_never_overwrites_a_tag_of_the_release_images(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/ci.yml'));
        $this->assertIsArray($workflow);
        $jobs = is_array($workflow['jobs'] ?? null) ? $workflow['jobs'] : [];
        $docker = is_array($jobs['docker'] ?? null) ? $jobs['docker'] : [];
        $steps = is_array($docker['steps'] ?? null) ? $docker['steps'] : [];
        $step = collect($steps)->first(fn ($s) => is_array($s) && ($s['id'] ?? null) === 'publish');
        $this->assertIsArray($step);
        $script = is_string($step['run'] ?? null) ? $step['run'] : '';
        $this->assertStringNotContainsString('${{', $script);
        $tag = function (string $branch, string $event = 'pull_request') use ($script): string {
            $output = $this->dir.'/output-'.Str::random(6);
            $process = new Process(['bash', '-e', '-c', $script], $this->dir, ['HEAD_REF' => $branch, 'OWN_PR' => 'true',
                'GITHUB_EVENT_NAME' => $event, 'GITHUB_OUTPUT' => $output, 'PATH' => (string) getenv('PATH')]);
            $this->assertSame(0, $process->run(), $process->getErrorOutput());
            preg_match('/^branch=(.*)$/m', (string) file_get_contents($output), $m);

            return $m[1] ?? '';
        };
        foreach (['latest', 'Latest', 'main', 'develop', '0.65.0', '0.65', '1', '1.0.0-rc.1', 'v1.2.0', 'sha-1c8bdb2'] as $reserved) {
            $this->assertSame('branch-'.$reserved, $tag($reserved), $reserved);
        }
        foreach (['feature/0.66-package-14' => 'feature-0.66-package-14', 'issue-12-login' => 'issue-12-login', 'latest-fix' => 'latest-fix',
            '1-fix' => '1-fix', 'release-0.65.0' => 'release-0.65.0'] as $branch => $expected) {
            $this->assertSame($expected, $tag($branch), $branch);
        }
    }
}
