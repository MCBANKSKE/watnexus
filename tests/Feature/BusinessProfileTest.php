<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BusinessProfileTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected WhatsAppPhoneNumber $number;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_id', 'app-1');

        $company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($company, 'admin');
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        $this->number = WhatsAppPhoneNumber::create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'display_name' => 'Acme Shop', 'status' => 'connected', 'is_default' => true]);
    }

    protected function fakeMeta(): void
    {
        Http::fake([
            'https://graph.example.test/v1.0/pn-1/whatsapp_business_profile*' => function (Request $request) {
                return $request->method() === 'GET'
                    ? Http::response(['data' => [['about' => 'Fresh groceries', 'vertical' => 'GROCERY', 'websites' => ['https://acme.test'], 'profile_picture_url' => 'https://cdn.test/p.jpg']]])
                    : Http::response(['success' => true]);
            },
            'https://graph.example.test/v1.0/app-1/uploads*' => Http::response(['id' => 'upload:sess-1']),
            'https://graph.example.test/v1.0/upload:sess-1' => Http::response(['h' => 'handle-xyz']),
        ]);
    }

    public function test_page_loads_the_current_profile(): void
    {
        $this->fakeMeta();

        $this->actingAs($this->user)
            ->get('/admin/business-profile')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('BusinessProfile')->where('profile.about', 'Fresh groceries')->where('number.display_name', 'Acme Shop'));

        $this->assertSame('Fresh groceries', $this->number->fresh()->metadata['business_profile']['about']);
    }

    public function test_saving_updates_text_and_photo(): void
    {
        $this->fakeMeta();

        $this->actingAs($this->user)->get('/admin/business-profile')->assertInertia(fn ($page) => $page->where('profile.about', 'Fresh groceries'));

        $this->actingAs($this->user)->post('/admin/business-profile', [
            'number' => $this->number->id, 'about' => 'Groceries in 30 minutes', 'description' => 'Open daily 7am-10pm',
            'website_1' => 'https://acme.test', 'website_2' => 'https://shop.acme.test', 'photo' => UploadedFile::fake()->image('logo.png', 640, 640),
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Business profile updated'));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), 'pn-1/whatsapp_business_profile')
            && $r['about'] === 'Groceries in 30 minutes'
            && $r['description'] === 'Open daily 7am-10pm'
            && $r['websites'] === ['https://acme.test', 'https://shop.acme.test']
            && $r['profile_picture_handle'] === 'handle-xyz');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'upload:sess-1') && $r->hasHeader('Authorization', 'OAuth tok'));
    }

    public function test_about_is_limited(): void
    {
        $this->fakeMeta();

        $this->actingAs($this->user)->post('/admin/business-profile', ['number' => $this->number->id, 'about' => str_repeat('a', 140)])->assertSessionHasErrors('about');
    }

    public function test_meta_errors_are_shown(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid parameter', 'code' => 100]], 400)]);

        $this->actingAs($this->user)->get('/admin/business-profile')->assertOk()->assertInertia(fn ($page) => $page->where('error.permission', false));
        $this->actingAs($this->user)->post('/admin/business-profile', ['number' => $this->number->id, 'about' => 'Hello'])
            ->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Profile not updated'));
    }

    public function test_page_without_numbers_asks_to_connect(): void
    {
        $this->number->update(['status' => 'pending']);

        $this->actingAs($this->user)->get('/admin/business-profile')->assertOk()->assertInertia(fn ($page) => $page->where('number', null));
    }

    public function test_permission_errors_explain_how_to_fix(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10]], 403)]);

        $this->actingAs($this->user)
            ->get('/admin/business-profile')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('error.permission', true));
    }
}
