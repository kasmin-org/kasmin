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
        $paths = OpenApiDocument::paths($this);
        $body = fn (string $path, string $method) => array_keys((array) ($paths[$path][$method]['requestBody']['content']['application/json']['schema']['properties'] ?? []));
        foreach ([['/person-fields', 'post'], ['/person-fields/{field}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'type', 'multiple', 'choices', 'help', 'required', 'unique', 'active', 'sort', 'view_area', 'edit_area', 'reminder_days',
                'number_format', 'next_number', 'auto_assign', 'portal', 'applies_to', 'groups', 'section'], $body($path, $method), "{$method} {$path}");
        }
        foreach ([['/membership-types', 'post'], ['/membership-types/{type}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'pays_fee', 'fee', 'revenue_account', 'cost_center', 'joining_fee', 'joining_fee_installments',
                'first_year', 'first_year_from', 'first_year_percent', 'validity', 'consent_text',
                'fee_interval', 'fee_run', 'fee_run_days', 'fee_due_days', 'joining_fee_due_days', 'nonpayment_end_days', 'first_period', 'fee_approval'], $body($path, $method), "{$method} {$path}");
        }
        $this->assertContains('use_children', $body('/settings', 'patch'));
        $this->assertEqualsCanonicalizing(['first_name', 'last_name', 'birth_date', 'gender', 'street', 'postal_code', 'city', 'country', 'email', 'mobile', 'postal_mail', 'notes'], $body('/people/{person}', 'patch'));
        $this->assertContains('name', (array) ($paths['/person-fields']['post']['requestBody']['content']['application/json']['schema']['required'] ?? []));
    }

    /** 0.39.1: the choices of the attendance list (0.36, V12) are read by a helper Scramble does not follow. */
    public function test_the_choices_of_the_attendance_list_are_documented(): void
    {
        $paths = OpenApiDocument::paths($this);
        foreach (['/events/{event}/lists/{key}', '/events/{event}/lists/{key}/export'] as $path) {
            $params = array_column((array) ($paths[$path]['get']['parameters'] ?? []), 'name');
            foreach (['role', 'columns', 'groups', 'members', 'blank'] as $name) {
                $this->assertContains($name, $params, "{$path} {$name}");
            }
        }
    }
}
