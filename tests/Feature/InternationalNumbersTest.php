<?php

namespace Tests\Feature;

use App\Filament\Pages\Chat;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Country;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Support\Countries;
use App\Support\Phone;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Companies can message customers in any country.
 */
class InternationalNumbersTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['Kenya', 'KE', '254', '🇰🇪'], ['United Kingdom', 'GB', '44', '🇬🇧'], ['United States', 'US', '1', '🇺🇸'],
            ['Canada', 'CA', '1', '🇨🇦'], ['American Samoa', 'AS', '+1-684', '🇦🇸'], ['Nigeria', 'NG', '234', '🇳🇬'],
        ] as [$name, $iso, $code, $emoji]) {
            Country::create([
                'name' => $name, 'iso2' => $iso, 'iso3' => $iso.'X', 'phonecode' => $code, 'emoji' => $emoji,
                'capital' => '-', 'currency' => '-', 'currency_symbol' => '-', 'tld' => '-', 'region' => '-',
                'subregion' => '-', 'timezones' => [], 'emojiU' => '-', 'latitude' => '0', 'longitude' => '0', 'flag' => true,
            ]);
        }
        Cache::flush();

        $company = Company::create(['name' => 'Acme', 'status' => 'active', 'country_id' => Country::where('iso2', 'KE')->value('id')]);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($company, 'admin');
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        WhatsAppPhoneNumber::create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true]);

        Filament::setCurrentPanel('admin');
    }

    public function test_phone_normalisation_for_a_chosen_country(): void
    {
        $this->assertSame('447911123456', Phone::withCountry('07911 123456', '44'));
        $this->assertSame('447911123456', Phone::withCountry('447911123456', '44'));
        $this->assertSame('14155550100', Phone::withCountry('+1 (415) 555-0100', '254'));
        $this->assertSame('2348031234567', Phone::withCountry('0803 123 4567', '234'));
        $this->assertSame('254712345678', Phone::withCountry('0712345678', '254'));
    }

    public function test_country_detection_from_a_number(): void
    {
        $this->assertSame('GB', Countries::detect('447911123456')['iso2']);
        $this->assertSame('US', Countries::detect('14155550100')['iso2']);
        $this->assertSame('AS', Countries::detect('16846331234')['iso2']);
        $this->assertSame('KE', Countries::detect('254712345678')['iso2']);
        $this->assertArrayHasKey('GB', Countries::options());
    }

    public function test_new_chat_with_customers_in_other_countries(): void
    {
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('openNewChat')
            ->assertSet('newChatCountry', 'KE')
            ->set('newChatCountry', 'GB')
            ->set('newChatPhone', '07911 123456')
            ->set('newChatName', 'Oliver')
            ->call('startNewChat')
            ->assertHasNoErrors()
            ->assertSee('United Kingdom');

        $this->assertDatabaseHas('contacts', ['phone' => '447911123456', 'name' => 'Oliver']);

        // A full international number wins over the selected country.
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('openNewChat')
            ->set('newChatPhone', '+1 415 555 0100')
            ->call('startNewChat')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('contacts', ['phone' => '14155550100']);
    }

    public function test_contact_form_saves_numbers_for_the_selected_country(): void
    {
        Livewire::actingAs($this->user)
            ->test(CreateContact::class)
            ->fillForm(['name' => 'Ada', 'phone_country' => 'NG', 'phone' => '0803 123 4567', 'status' => 'active'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('contacts', ['phone' => '2348031234567', 'name' => 'Ada']);

        Livewire::actingAs($this->user)
            ->test(CreateContact::class)
            ->fillForm(['name' => 'Duplicate', 'phone_country' => 'NG', 'phone' => '+234 803 123 4567', 'status' => 'active'])
            ->call('create')
            ->assertHasFormErrors(['phone']);

        $this->assertSame(1, Contact::where('phone', '2348031234567')->count());
    }
}
