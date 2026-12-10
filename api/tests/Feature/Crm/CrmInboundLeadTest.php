<?php

namespace Tests\Feature\Crm;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmInboundLeadTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-inbound-hmac-secret-123';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.crm_inbound.secret', $this->secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $extraHeaders
     */
    private function postInbound(array $payload, ?string $signature = null, ?Tenant $tenant = null, array $extraHeaders = [])
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signature ?? ('sha256='.hash_hmac('sha256', $raw, $this->secret));

        $headers = array_merge([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Nox-Signature' => $sig,
        ], $extraHeaders);

        if ($tenant !== null) {
            $headers['X-Nox-Tenant'] = $tenant->uuid;
        }

        return $this->call('POST', '/api/crm/inbound/leads', [], [], [], $this->transformHeadersToServerVars($headers), $raw);
    }

    public function test_valid_hmac_signature_creates_lead_in_first_open_stage_and_logs_activity(): void
    {
        $tenant = Tenant::factory()->create();
        TenantContext::set($tenant);
        $stage = CrmPipelineStage::create([
            'name' => 'Novo lead',
            'color' => 'blue',
            'outcome' => CrmStageOutcome::OPEN,
            'position' => 1,
        ]);
        TenantContext::forget();

        $response = $this->postInbound([
            'external_ref' => 'NX-7K4P2Q',
            'name' => 'Maria Silva',
            'company_name' => 'Silva Ltda',
            'email' => 'maria@silva.com.br',
            'phone' => '+55 11 99999-0000',
            'source' => 'blog',
            'notes' => 'Interesse no sistema de gestão.',
        ], null, $tenant);

        $response->assertCreated()
            ->assertJsonPath('data.external_ref', 'NX-7K4P2Q')
            ->assertJsonPath('data.name', 'Maria Silva')
            ->assertJsonPath('data.stage.id', $stage->uuid);

        $this->assertSame(1, CrmLead::withoutTenancy()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, CrmLeadActivity::withoutTenancy()->where('tenant_id', $tenant->id)->count());
    }

    public function test_invalid_or_missing_hmac_signature_returns_401(): void
    {
        $tenant = Tenant::factory()->create();

        $invalid = $this->postInbound([
            'external_ref' => 'NX-INVALID1',
            'name' => 'João',
        ], 'sha256=deadbeef', $tenant);

        $invalid->assertUnauthorized();

        $missing = $this->postInbound([
            'external_ref' => 'NX-MISSING1',
            'name' => 'João',
        ], '', $tenant);

        $missing->assertUnauthorized();

        $this->assertSame(0, CrmLead::withoutTenancy()->count());
    }

    public function test_resending_same_external_ref_is_idempotent_and_preserves_original_attribution(): void
    {
        $tenant = Tenant::factory()->create();

        $first = $this->postInbound([
            'external_ref' => 'NX-IDEMP01',
            'name' => 'Carlos',
            'email' => 'carlos@empresa.com',
            'attribution' => [
                'utm_source' => 'google',
                'utm_campaign' => 'campanha-inicial',
                'gclid' => 'GCLID-ORIGINAL',
                'cta' => 'hero-whatsapp',
            ],
        ], null, $tenant);

        $first->assertCreated();
        $firstId = $first->json('data.id');

        $second = $this->postInbound([
            'external_ref' => 'NX-IDEMP01',
            'name' => 'Carlos Alterado',
            'email' => 'carlos@empresa.com',
            'attribution' => [
                'utm_source' => 'facebook',
                'utm_campaign' => 'campanha-nova',
                'gclid' => 'GCLID-NOVO',
                'cta' => 'footer-form',
            ],
        ], null, $tenant);

        $second->assertOk()
            ->assertJsonPath('data.id', $firstId)
            ->assertJsonPath('meta.idempotent', true)
            ->assertJsonPath('data.attribution.utm_source', 'google')
            ->assertJsonPath('data.attribution.gclid', 'GCLID-ORIGINAL')
            ->assertJsonPath('data.attribution.cta', 'hero-whatsapp');

        $this->assertSame(1, CrmLead::withoutTenancy()->where('tenant_id', $tenant->id)->count());
    }

    public function test_full_attribution_is_persisted_and_returned(): void
    {
        $tenant = Tenant::factory()->create();

        $attribution = [
            'channel' => 'form',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'erp-pme-2026',
            'utm_term' => 'mini erp',
            'utm_content' => 'anuncio-a',
            'gclid' => 'Cj0KCQiA12345',
            'landing_path' => '/blog/como-organizar-financeiro',
            'click_path' => '/contato',
            'post_slug' => 'como-organizar-financeiro',
            'post_title' => 'Como organizar o financeiro da sua empresa',
            'cta' => 'artigo-cta-principal',
            'consent' => 'granted',
        ];

        $response = $this->postInbound([
            'external_ref' => 'NX-ATTR01',
            'name' => 'Ana Paula',
            'email' => 'ana@pme.com.br',
            'source' => 'paid',
            'attribution' => $attribution,
        ], null, $tenant);

        $response->assertCreated()
            ->assertJsonPath('data.attribution.utm_source', 'google')
            ->assertJsonPath('data.attribution.utm_medium', 'cpc')
            ->assertJsonPath('data.attribution.utm_campaign', 'erp-pme-2026')
            ->assertJsonPath('data.attribution.gclid', 'Cj0KCQiA12345')
            ->assertJsonPath('data.attribution.post_slug', 'como-organizar-financeiro')
            ->assertJsonPath('data.attribution.post_title', 'Como organizar o financeiro da sua empresa')
            ->assertJsonPath('data.attribution.cta', 'artigo-cta-principal');
    }

    public function test_same_external_ref_is_isolated_per_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $resA = $this->postInbound([
            'external_ref' => 'NX-SHARED-REF',
            'name' => 'Lead Tenant A',
        ], null, $tenantA);

        $resB = $this->postInbound([
            'external_ref' => 'NX-SHARED-REF',
            'name' => 'Lead Tenant B',
        ], null, $tenantB);

        $resA->assertCreated();
        $resB->assertCreated();
        $this->assertNotSame($resA->json('data.id'), $resB->json('data.id'));
        $this->assertSame(2, CrmLead::withoutTenancy()->count());
    }
}
