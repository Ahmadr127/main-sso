<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntegrationGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_integration_guide_page_renders_reconcile_sync_section(): void
    {
        $admin = $this->adminWithAllPermissions();

        $response = $this->actingAs($admin)->get('/sso/integration-guide');

        $response->assertOk()
            ->assertSee('Panduan Integrasi SSO')
            ->assertSee('Sinkronisasi User Dua Arah')
            ->assertSee('/api/sync/reconcile')
            ->assertSee('POST /api/sync/reconcile')
            ->assertSee('POST /api/sync/password')
            ->assertSee('invalid_current_password')
            ->assertSee('POST /api/sync/password/reset')
            ->assertSee('can_reset_passwords')
            ->assertSee('user.password_reset')
            ->assertSee('sso:sync')
            ->assertSee('schedule:run')
            ->assertSee('SSO_SYNC_ENABLED')
            ->assertSee('Klien Sinkronisasi')
            ->assertDontSee('SyncsSsoUser')
            ->assertDontSee('withoutSsoSync')
            ->assertDontSee('sso_sync_outbox')
            ->assertDontSee('Idempotency-Key')
            ->assertDontSee('/api/sync/users/{sso_id}');
    }

    public function test_integration_guide_requires_manage_sso_clients_permission(): void
    {
        $user = $this->makeUser('Tanpa Izin', $this->createRoleWithPermissions('staff', ['view_dashboard']));

        $this->actingAs($user)->get('/sso/integration-guide')->assertForbidden();
    }
}
