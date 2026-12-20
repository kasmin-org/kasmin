<?php

namespace Tests\Unit\System;

use PHPUnit\Framework\TestCase;

/**
 * P11 (0.46.2): composer.json describes Kasmin, not the skeleton of Laravel – SBOM and licence tools (Trivy, composer
 * licenses) read the licence from it. The CI checks the file with "composer validate --strict".
 */
class ComposerMetadataTest extends TestCase
{
    public function test_composer_json_names_kasmin_and_its_licence(): void
    {
        $composer = (array) json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);

        $this->assertSame('kasmin-org/kasmin', $composer['name'] ?? null);
        $this->assertSame('AGPL-3.0-only', $composer['license'] ?? null);
        $this->assertStringContainsString('Kasmin', (string) ($composer['description'] ?? ''));
        $this->assertStringNotContainsString('skeleton', (string) ($composer['description'] ?? ''));
        $this->assertArrayNotHasKey('pestphp/pest-plugin', (array) ($composer['config']['allow-plugins'] ?? []), 'Pest is not used');
        $this->assertStringContainsString('AGPL', (string) file_get_contents(dirname(__DIR__, 3).'/LICENSE'));
        $workflow = (string) file_get_contents(dirname(__DIR__, 3).'/.github/workflows/ci.yml');
        $this->assertStringContainsString('composer validate --strict', $workflow);
    }

    /**
     * The login with a second factor calls the PragmaRX packages itself. They came along only because Filament needs them; if
     * Filament dropped one, that login would break. So Kasmin requires them, in versions the locked ones fulfil.
     */
    public function test_the_libraries_of_the_second_factor_are_required_by_kasmin_itself(): void
    {
        $root = dirname(__DIR__, 3);
        $composer = (array) json_decode((string) file_get_contents($root.'/composer.json'), true);
        $locked = array_column((array) data_get(json_decode((string) file_get_contents($root.'/composer.lock'), true), 'packages'), 'version', 'name');
        foreach (['pragmarx/google2fa' => ['^9.1', '/^v?9\.([1-9]|\d\d)\./'], 'pragmarx/google2fa-qrcode' => ['^4.0', '/^v?4\./']] as $package => [$constraint, $fulfils]) {
            $this->assertSame($constraint, ((array) ($composer['require'] ?? []))[$package] ?? null, $package);
            $version = $locked[$package] ?? null;
            $this->assertIsString($version, $package);
            $this->assertMatchesRegularExpression($fulfils, $version, $package);
        }
        $used = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertInstanceOf(\SplFileInfo::class, $file);
            preg_match_all('/^use PragmaRX\\\\(\w+)\\\\/m', (string) file_get_contents($file->getPathname()), $found);
            $used = [...$used, ...$found[1]];
        }
        sort($used);
        $this->assertSame(['Google2FA', 'Google2FAQRCode'], array_values(array_unique($used)), 'a package of PragmaRX that the code calls is in composer.json');
    }
}
