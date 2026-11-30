<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 0.34.1: the OpenAPI document of endpoints of 0.34 whose validation lives in helpers Scramble does not read – custom
 * fields, the joining fee and first year of membership types, the switch use_children of the settings.
 */
class OpenApiPeopleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bodies_of_0_34_are_documented(): void
    {
        $paths = (array) $this->getJson('/docs/api.json')->assertOk()->json('paths');
        $body = fn (string $path, string $method) => array_keys((array) ($paths[$path][$method]['requestBody']['content']['application/json']['schema']['properties'] ?? []));
        foreach ([['/person-fields', 'post'], ['/person-fields/{field}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'type', 'choices', 'help', 'required', 'unique', 'active', 'sort', 'view_area', 'edit_area', 'reminder_days',
                'number_format', 'next_number', 'auto_assign', 'portal'], $body($path, $method), "{$method} {$path}");
        }
        foreach ([['/membership-types', 'post'], ['/membership-types/{type}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'pays_fee', 'fee', 'revenue_account', 'cost_center', 'joining_fee', 'joining_fee_installments',
                'first_year', 'first_year_from', 'first_year_percent', 'validity', 'consent_text'], $body($path, $method), "{$method} {$path}");
        }
        $this->assertContains('use_children', $body('/settings', 'patch'));
        $this->assertContains('name', (array) ($paths['/person-fields']['post']['requestBody']['content']['application/json']['schema']['required'] ?? []));
    }
}
