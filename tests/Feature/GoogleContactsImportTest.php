<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ContactList;
use App\Models\User;
use App\Services\Contacts\ContactImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleContactsImportTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.google.client_id', 'id');
        config()->set('services.google.client_secret', 'secret');
        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create();
        $this->user->attachToCompany($this->company, 'admin');
    }

    public function test_google_contacts_are_previewed_then_imported(): void
    {
        $google = (new SocialiteUser)->map(['id' => 'g1', 'email' => 'me@gmail.test'])->setToken('google-token');
        Socialite::shouldReceive('driver->redirectUrl->user')->andReturn($google);
        Http::fake(['people.googleapis.com/*' => Http::response(['connections' => [
            ['names' => [['displayName' => 'Amina W']], 'phoneNumbers' => [['value' => '0712 345 678'], ['value' => '+254 712 345678', 'canonicalForm' => '+254712345678'], ['value' => '+447700900123', 'canonicalForm' => '+447700900123']]],
            ['names' => [['displayName' => 'No phone']], 'emailAddresses' => [['value' => 'x@y.test']]],
        ]])]);
        $list = ContactList::create(['company_id' => $this->company->id, 'name' => 'VIP']);

        $this->actingAs($this->user)->get('/admin/contacts/google/callback?code=abc&state=s')->assertRedirect('/admin/contacts?google=review');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer google-token') && str_contains($r->url(), 'personFields=names'));

        $this->actingAs($this->user)->get('/admin/contacts?google=review')->assertOk()
            ->assertInertia(fn ($page) => $page->where('google.review.count', 3)->where('google.review.account', 'me@gmail.test'));

        $this->actingAs($this->user)->post('/admin/contacts/google/import', ['country' => 'KE', 'list_id' => $list->id])->assertRedirect('/admin/contacts')->assertSessionHas('success');

        // 0712 345 678 and +254712345678 are the same number: one contact.
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '254712345678', 'name' => 'Amina W']);
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '447700900123']);
        $this->assertSame(2, $list->contacts()->count());

        // The fetched contacts are used once.
        $this->actingAs($this->user)->post('/admin/contacts/google/import')->assertSessionHas('warning');
    }

    public function test_the_google_button_asks_for_read_only_contacts(): void
    {
        $location = $this->actingAs($this->user)->get('/admin/contacts/google?list=5')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/contacts.readonly'), $location);
        $this->assertStringContainsString(urlencode(url('/admin/contacts/google/callback')), $location);
    }

    public function test_google_import_is_hidden_until_configured(): void
    {
        config()->set('services.google.client_id', null);

        $this->actingAs($this->user)->get('/admin/contacts')->assertInertia(fn ($page) => $page->where('google.enabled', false));
        $this->actingAs($this->user)->get('/admin/contacts/google')->assertNotFound();
    }

    public function test_a_google_contacts_csv_export_imports(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "First Name,Middle Name,Last Name,E-mail 1 - Label,E-mail 1 - Value,Phone 1 - Label,Phone 1 - Value\n"
            ."Brian,,Otieno,* Home,brian@example.test ::: b2@example.test,Mobile,+254 733 912 450 ::: 0711 000 000\n"
            ."Grace,,Mwangi,,,Mobile,0701334870\n");

        $result = app(ContactImportService::class)->import($this->company, $path, null, '254');

        $this->assertSame(['created' => 2, 'updated' => 0, 'skipped' => 0], array_slice($result, 0, 3));
        $this->assertDatabaseHas('contacts', ['phone' => '254733912450', 'name' => 'Brian Otieno', 'email' => 'brian@example.test']);
        $this->assertDatabaseHas('contacts', ['phone' => '254701334870', 'name' => 'Grace Mwangi']);
    }
}
