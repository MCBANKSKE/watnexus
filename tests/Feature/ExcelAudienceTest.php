<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\User;
use App\Services\Contacts\ContactImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customers uploaded from Excel (Name + Phone) become a campaign audience. */
class ExcelAudienceTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
    }

    protected function admin(): User
    {
        $user = User::factory()->create();
        $user->attachToCompany($this->company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return $user;
    }

    /** Excel stores typed phone numbers as numbers, losing the leading 0. */
    protected function xlsx(array $rows, string $name = 'Christmas customers.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_excel_upload_on_the_campaign_form_creates_a_selected_list_with_names(): void
    {
        $file = $this->xlsx([
            ['Name', 'Phone'],
            ['Jane Wanjiku', 712345678],          // typed 0712345678, Excel kept a number
            ['Peter Otieno', 254722000111.0],     // stored as a float
            ['Amina Hassan', '+254 733 222 333'],
            ['No Number', 'n/a'],
        ]);

        $response = $this->actingAs($this->admin())
            ->post('/admin/campaigns/audience-upload', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('list.count', 3)
            ->assertJsonPath('named', 3)
            ->assertJsonPath('skipped', 1);

        $list = ContactList::withoutGlobalScopes()->find($response->json('list.id'));
        $this->assertStringStartsWith('Christmas customers', $list->name);
        $this->assertEqualsCanonicalizing(
            ['254712345678', '254722000111', '254733222333'],
            $list->contacts()->withoutGlobalScopes()->pluck('phone')->all(),
        );
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '254712345678', 'name' => 'Jane Wanjiku']);
    }

    public function test_a_file_without_valid_numbers_is_refused_and_leaves_no_empty_list(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/campaigns/audience-upload', ['file' => $this->xlsx([['Name', 'Phone'], ['Jane', 'call me']])], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No valid phone numbers found. The file needs a "Phone" column (and ideally a "Name" column). Line 2: invalid phone number "call me"']);

        $this->assertSame(0, ContactList::withoutGlobalScopes()->count());
    }

    public function test_old_xls_files_get_a_clear_message(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/campaigns/audience-upload', ['file' => UploadedFile::fake()->create('old.xls', 10)], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Save as']);
    }

    public function test_contacts_page_import_accepts_excel(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/contacts/import', ['file' => $this->xlsx([['Phone', 'Name'], [722000999, 'Grace']], 'c.xlsx')])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', ['phone' => '254722000999', 'name' => 'Grace']);
    }

    public function test_the_downloadable_sample_excel_imports_cleanly(): void
    {
        $file = new UploadedFile(public_path('samples/watnexus-campaign-sample.xlsx'), 'watnexus-campaign-sample.xlsx', null, null, true);
        $result = app(ContactImportService::class)->importUpload($this->company, $file, null, '254');

        $this->assertSame(['created' => 4, 'updated' => 0, 'skipped' => 0], array_slice($result, 0, 3));
        $this->assertSame('Jane Wanjiku', Contact::withoutGlobalScopes()->where('phone', '254712345678')->value('name'));
    }
}
