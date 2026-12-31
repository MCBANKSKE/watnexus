<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Services\ApiKey\ApiKeyService;
use App\Services\WhatsApp\Templates\UploadTemplateSampleService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Templates with a document (or image/video) header: created over the API,
 * submitted over the API, with the sample uploaded to Meta first.
 */
class TemplateSubmitApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_id', 'app-123');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');

        WhatsAppAccount::create([
            'company_id' => $this->company->id, 'business_account_id' => 'waba-1',
            'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok',
        ]);
    }

    protected function key(array $permissions = ['*']): string
    {
        return app(ApiKeyService::class)->generate($this->company, $this->user, 'Key '.uniqid(), $permissions)['plain_text_key'];
    }

    protected function api(string $key, string $method, string $uri, array $data = [])
    {
        app(CompanyContext::class)->forget();

        return $this->withToken($key)->json($method, $uri, $data);
    }

    protected function fakeMeta(): void
    {
        Http::fake([
            'https://graph.example.test/v1.0/app-123/uploads*' => Http::response(['id' => 'upload:abc']),
            'https://graph.example.test/v1.0/upload:abc' => Http::response(['h' => 'HANDLE-1']),
            'https://graph.example.test/v1.0/waba-1/message_templates' => Http::response(['id' => 'tpl-9', 'status' => 'PENDING', 'category' => 'UTILITY']),
        ]);
    }

    public function test_a_document_header_template_is_created_and_submitted_with_an_uploaded_sample(): void
    {
        $this->fakeMeta();
        $key = $this->key();

        $created = $this->api($key, 'POST', '/api/v1/templates', [
            'name' => 'wakah_invoice', 'language' => 'en', 'category' => 'utility',
            'header' => ['type' => 'document'],
            'body' => 'Hello {{1}}, please find attached invoice {{2}}. Thank you.',
            'variables' => ['Jane', 'INV-001'],
        ])->assertCreated();

        $id = $created->json('data.id');
        $this->api($key, 'POST', "/api/v1/templates/{$id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.whatsapp_template_id', 'tpl-9');

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://graph.example.test/v1.0/app-123/uploads')
            && str_contains($r->url(), 'file_type=application%2Fpdf')
            && $r->hasHeader('Authorization', 'Bearer tok'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.example.test/v1.0/upload:abc'
            && $r->hasHeader('Authorization', 'OAuth tok') && $r->hasHeader('file_offset', '0')
            && str_starts_with($r->body(), '%PDF-'));
        Http::assertSent(function (Request $r) {
            if ($r->url() !== 'https://graph.example.test/v1.0/waba-1/message_templates') {
                return false;
            }
            $header = collect($r['components'])->firstWhere('type', 'HEADER');
            $body = collect($r['components'])->firstWhere('type', 'BODY');

            return $header === ['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['HANDLE-1']]]
                && $body['example']['body_text'] === [['Jane', 'INV-001']]
                && $r['category'] === 'UTILITY';
        });

        $template = MessageTemplate::withoutGlobalScopes()->find($id);
        $this->assertSame('DOCUMENT', $template->headerFormat());
    }

    public function test_a_text_header_template_needs_no_upload(): void
    {
        $this->fakeMeta();
        $key = $this->key();

        $id = $this->api($key, 'POST', '/api/v1/templates', [
            'name' => 'plain_update', 'language' => 'en', 'category' => 'utility',
            'header' => ['type' => 'text', 'text' => 'Update'],
            'body' => 'Hello {{1}}, here is your update. Thank you.',
        ])->assertCreated()->json('data.id');

        $this->api($key, 'POST', "/api/v1/templates/{$id}/submit")->assertOk();

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/uploads') || str_contains($r->url(), 'upload:'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/message_templates')
            && collect($r['components'])->firstWhere('type', 'HEADER') === ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Update']);
    }

    public function test_submitting_needs_the_permission_and_only_drafts_or_rejected_templates_go(): void
    {
        $this->fakeMeta();
        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'old_one', 'category' => 'utility',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hello {{1}}, thanks.',
        ]);

        $this->api($this->key(['templates.read', 'templates.create']), 'POST', "/api/v1/templates/{$template->id}/submit")->assertForbidden();
        $this->api($this->key(['templates.submit']), 'POST', "/api/v1/templates/{$template->id}/submit")->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_another_companys_template_cannot_be_submitted(): void
    {
        $this->fakeMeta();
        $other = Company::create(['name' => 'Other', 'status' => 'active']);
        $template = MessageTemplate::withoutGlobalScopes()->create([
            'company_id' => $other->id, 'name' => 'theirs', 'category' => 'utility',
            'language' => 'en', 'status' => 'draft', 'body' => 'Hello {{1}}, thanks.',
        ]);

        $status = $this->api($this->key(), 'POST', "/api/v1/templates/{$template->id}/submit")->status();
        $this->assertContains($status, [403, 404]);
        Http::assertNothingSent();
    }

    public function test_media_header_sample_links_must_be_https(): void
    {
        $this->api($this->key(), 'POST', '/api/v1/templates', [
            'name' => 'promo_image', 'language' => 'en', 'category' => 'marketing',
            'header' => ['type' => 'image', 'url' => 'http://example.test/sample.jpg'],
            'body' => 'Hello {{1}}, see our offer.',
        ])->assertStatus(422)->assertJsonValidationErrors('header.url');
    }

    public function test_the_built_in_sample_is_a_pdf(): void
    {
        $pdf = UploadTemplateSampleService::samplePdf();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('(Sample document)', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
    }

    public function test_a_draft_or_rejected_template_can_be_reworded_then_resubmitted(): void
    {
        $this->fakeMeta();
        $key = $this->key();
        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'wakah_invoice', 'category' => 'utility', 'language' => 'en',
            'status' => 'rejected', 'rejection_reason' => 'Too many variables', 'body' => 'Hi {{1}}, {{2}} {{3}} thanks.',
            'header' => ['type' => 'document'],
        ]);

        $this->api($key, 'PUT', "/api/v1/templates/{$template->id}", [
            'body' => 'Hello {{1}}, thank you for doing business with us. Please find attached invoice {{2}} for {{3}}. Thank you.',
            'variables' => ['Jane', 'INV-1', 'KES 10'],
        ])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.name', 'wakah_invoice');

        $template->refresh();
        $this->assertStringContainsString('doing business', $template->body);
        $this->assertSame(['type' => 'document'], $template->header);
        $this->assertNull($template->rejection_reason);

        $this->api($key, 'POST', "/api/v1/templates/{$template->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_an_approved_template_cannot_be_changed_over_the_api(): void
    {
        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'live_one', 'category' => 'utility', 'language' => 'en',
            'status' => 'approved', 'body' => 'Hello {{1}}, thanks for your order today.',
        ]);

        $this->api($this->key(), 'PUT', "/api/v1/templates/{$template->id}", ['body' => 'Changed {{1}} text here.'])->assertStatus(422);
        $this->api($this->key(['templates.read']), 'PUT', "/api/v1/templates/{$template->id}", ['body' => 'x'])->assertForbidden();
        $this->assertSame('Hello {{1}}, thanks for your order today.', $template->fresh()->body);
    }
}
