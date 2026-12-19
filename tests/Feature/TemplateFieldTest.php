<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\ApiKey\ApiKeyService;
use App\Services\WhatsApp\Templates\SubmitTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateFieldTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCompany(): array
    {
        $user = User::factory()->create();
        $company = Company::create(['name' => 'Test Co']);
        $user->companies()->attach($company, ['role' => 'admin', 'is_active' => true]);

        $service = app(ApiKeyService::class);
        $result = $service->generate(
            $company,
            $user,
            'Test Key',
            ['templates.create', 'templates.read']
        );

        return [$company, $result['plain_text_key']];
    }

    public function test_template_created_with_header_footer_buttons_variables(): void
    {
        [$company, $key] = $this->actingAsCompany();

        $payload = [
            'name' => 'welcome_msg',
            'language' => 'en',
            'category' => 'utility',
            'body' => 'Hello {{1}}, welcome!',
            'header' => ['type' => 'text', 'text' => 'Welcome'],
            'footer' => 'Powered by WatNexus',
            'buttons' => [
                ['type' => 'reply', 'text' => 'Get Started', 'value' => 'get_started'],
            ],
            'variables' => [
                ['key' => '1', 'value' => 'Customer'],
            ],
        ];

        $response = $this->withHeader('X-API-Key', $key)
            ->postJson('/api/v1/templates', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'name' => 'welcome_msg',
                    'language' => 'en',
                    'category' => 'utility',
                    'body' => 'Hello {{1}}, welcome!',
                    'footer' => 'Powered by WatNexus',
                ],
            ]);

        $template = MessageTemplate::where('name', 'welcome_msg')->first();

        $this->assertNotNull($template);
        $this->assertSame(['type' => 'text', 'text' => 'Welcome'], $template->header);
        $this->assertSame([
            ['type' => 'reply', 'text' => 'Get Started', 'value' => 'get_started'],
        ], $template->buttons);
        $this->assertSame([['key' => '1', 'value' => 'Customer']], $template->variables);
    }

    public function test_template_show_returns_full_data(): void
    {
        [$company, $key] = $this->actingAsCompany();

        $template = MessageTemplate::create([
            'company_id' => $company->id,
            'name' => 'test_tpl',
            'language' => 'en',
            'category' => 'utility',
            'body' => 'Body text',
            'header' => ['type' => 'text', 'text' => 'Header'],
            'footer' => 'Footer text',
            'buttons' => [['type' => 'reply', 'text' => 'OK', 'value' => 'ok']],
            'variables' => [['key' => '1', 'value' => 'X']],
            'status' => 'draft',
        ]);

        $response = $this->withHeader('X-API-Key', $key)
            ->getJson("/api/v1/templates/{$template->id}");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'name' => 'test_tpl',
                    'header' => ['type' => 'text', 'text' => 'Header'],
                    'footer' => 'Footer text',
                ],
            ]);
    }

    public function test_dynamic_link_buttons_are_submitted_with_a_sample_link(): void
    {
        $company = Company::create(['name' => 'Test Co']);
        $template = MessageTemplate::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'name' => 'errand_received', 'language' => 'en', 'category' => 'utility',
            'body' => 'Hi {{1}}, we have your request {{2}}.', 'status' => 'draft',
            'variables' => ['Jane', 'WE-2027-000001'],
            'buttons' => [
                ['type' => 'URL', 'text' => 'Track request', 'url' => 'https://errands.example.test/wa/track/{{1}}', 'example' => 'https://errands.example.test/wa/track/WE-2027-000001'],
                ['type' => 'URL', 'text' => 'Website', 'url' => 'https://errands.example.test'],
            ],
        ]);

        $components = app(SubmitTemplateService::class)->buildComponents($template);
        $buttons = collect($components)->firstWhere('type', 'BUTTONS')['buttons'];

        $this->assertSame(['https://errands.example.test/wa/track/WE-2027-000001'], $buttons[0]['example']);
        $this->assertArrayNotHasKey('example', $buttons[1]);
    }
}
