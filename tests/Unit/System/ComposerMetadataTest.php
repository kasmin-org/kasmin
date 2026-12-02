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
}
