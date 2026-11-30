<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The OpenAPI document of the endpoints of 0.33: their request bodies, and the answer 409 of the accounting while it is
 * switched off ("Use accounting").
 */
class OpenApiAccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_new_bodies_and_the_409_of_the_accounting_are_documented(): void
    {
        $paths = (array) $this->getJson('/docs/api.json')->assertOk()->json('paths');
        $body = fn (string $path, string $method) => array_keys((array) ($paths[$path][$method]['requestBody']['content']['application/json']['schema']['properties'] ?? []));
        foreach ([['/organisations', 'post'], ['/organisations/{organisation}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'is_supplier', 'is_customer', 'contact_person', 'address', 'email', 'postal_mail', 'vat_id', 'iban', 'bic', 'customer_number', 'note', 'active'], $body($path, $method), "{$method} {$path}");
        }
        foreach ([['/event-series', 'post'], ['/event-series/{series}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'cost_center'], $body($path, $method), "{$method} {$path}");
        }
        foreach (['use_accounting', 'expense_four_eyes'] as $field) {
            $this->assertContains($field, $body('/settings', 'patch'));
        }
        // Q42: the retention periods are changed only in the admin interface.
        foreach (['retention_receipt_years', 'retention_iban_days', 'confirm_receipt_files', 'confirm_iban_copies'] as $field) {
            $this->assertNotContains($field, $body('/settings', 'patch'));
        }
        $this->assertArrayHasKey('409', $paths['/accounting/periods']['get']['responses'] ?? []);
        $this->assertArrayHasKey('409', $paths['/expense-claims']['post']['responses'] ?? []);
        $this->assertArrayNotHasKey('409', $paths['/invoices']['get']['responses'] ?? [], 'invoices work without the accounting');
    }
}
