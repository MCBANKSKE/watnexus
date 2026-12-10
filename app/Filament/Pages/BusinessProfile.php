<?php

namespace App\Filament\Pages;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Profile\BusinessProfileService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use RuntimeException;
use UnitEnum;

/**
 * Manage the WhatsApp Business profile customers see: photo, about,
 * description, category, address, email and websites.
 */
class BusinessProfile extends Page
{
    use \App\Filament\Concerns\AdminOnly;

    protected string $view = 'filament.admin.pages.business-profile';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp Connection';

    protected static ?string $navigationLabel = 'Business Profile';

    protected static ?string $title = 'Business profile';

    protected static ?int $navigationSort = 12;

    public ?int $phoneNumberId = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed> */
    public array $profile = [];

    public ?string $loadError = null;

    public bool $permissionProblem = false;

    /** Meta's "(#10) / (#200) Application does not have permission" errors. */
    public static function isPermissionError(string $message): bool
    {
        return (bool) preg_match('/\(#(10|200|3)\)|does not have permission/i', $message);
    }

    public function mount(): void
    {
        $this->phoneNumberId = $this->numbers->sortByDesc('is_default')->first()?->id;
        $this->loadProfile();
    }

    #[Computed]
    public function numbers(): Collection
    {
        return WhatsAppPhoneNumber::query()->where('status', 'connected')->orderByDesc('is_default')->get();
    }

    #[Computed]
    public function number(): ?WhatsAppPhoneNumber
    {
        return $this->phoneNumberId ? $this->numbers->firstWhere('id', $this->phoneNumberId) : null;
    }

    public function updatedPhoneNumberId(): void
    {
        unset($this->number);
        $this->loadProfile();
    }

    public function loadProfile(): void
    {
        $this->loadError = null;
        $this->permissionProblem = false;
        $number = $this->number;

        if (! $number) {
            $this->profile = [];
            $this->form->fill();

            return;
        }

        try {
            $this->profile = app(BusinessProfileService::class)->get($number);
        } catch (RuntimeException|HttpClientException $e) {
            report($e);
            $this->loadError = $e instanceof HttpClientException ? 'WhatsApp could not be reached.' : $e->getMessage();
            $this->permissionProblem = self::isPermissionError($e->getMessage());
            $this->profile = $number->metadata['business_profile'] ?? [];
        }

        $websites = $this->profile['websites'] ?? [];

        $this->form->fill([
            'about' => $this->profile['about'] ?? null,
            'vertical' => $this->profile['vertical'] ?? null,
            'description' => $this->profile['description'] ?? null,
            'address' => $this->profile['address'] ?? null,
            'email' => $this->profile['email'] ?? null,
            'website_1' => $websites[0] ?? null,
            'website_2' => $websites[1] ?? null,
            'photo' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $limits = BusinessProfileService::LIMITS;

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Profile photo')
                    ->description('Square JPG or PNG, at least 192 × 192 px (640 × 640 recommended), up to 5 MB. WhatsApp shows it in a circle.')
                    ->schema([
                        FileUpload::make('photo')
                            ->hiddenLabel()
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png'])
                            ->maxSize(5120)
                            ->imageResizeMode('cover')
                            ->imageCropAspectRatio('1:1')
                            ->imageResizeTargetWidth('640')
                            ->imageResizeTargetHeight('640')
                            ->disk('local')
                            ->directory('business-profile-photos')
                            ->visibility('private')
                            ->helperText('Leave empty to keep the current photo.'),
                    ]),
                Section::make('About the business')
                    ->schema([
                        TextInput::make('about')->live(debounce: 500)
                            ->label('About (status line)')
                            ->maxLength($limits['about'])
                            ->placeholder('Fresh groceries delivered across Nairobi 🥬')
                            ->helperText('Short line under your name. Max '.$limits['about'].' characters.'),
                        Select::make('vertical')->live()
                            ->label('Category')
                            ->options(BusinessProfileService::VERTICALS)
                            ->searchable(),
                        Textarea::make('description')->live(debounce: 500)
                            ->rows(4)
                            ->maxLength($limits['description'])
                            ->helperText('What you do, opening hours, delivery areas… Max '.$limits['description'].' characters.'),
                    ]),
                Section::make('Contact information')
                    ->schema([
                        TextInput::make('address')->live(debounce: 500)->maxLength($limits['address'])->placeholder('Moi Avenue, Nairobi'),
                        TextInput::make('email')->live(debounce: 500)->email()->maxLength($limits['email']),
                        Grid::make(2)->schema([
                            TextInput::make('website_1')->live(debounce: 500)->label('Website')->url()->maxLength($limits['website'])->placeholder('https://example.com'),
                            TextInput::make('website_2')->live(debounce: 500)->label('Second website (optional)')->url()->maxLength($limits['website']),
                        ]),
                    ]),
            ]);
    }

    public function save(BusinessProfileService $service): void
    {
        $number = $this->number;

        if (! $number) {
            return;
        }

        $state = $this->form->getState();
        $photo = $state['photo'] ?? null;
        $path = $photo ? Storage::disk('local')->path($photo) : null;

        try {
            $service->update(
                $number,
                [
                    'about' => $state['about'] ?? null,
                    'vertical' => $state['vertical'] ?? null,
                    'description' => $state['description'] ?? null,
                    'address' => $state['address'] ?? null,
                    'email' => $state['email'] ?? null,
                    'websites' => [$state['website_1'] ?? null, $state['website_2'] ?? null],
                ],
                $path,
                $path ? (mime_content_type($path) ?: 'image/jpeg') : null,
            );
        } catch (RuntimeException|HttpClientException $e) {
            report($e);
            Notification::make()->title('Profile not updated')->body(match (true) {
                $e instanceof HttpClientException => 'WhatsApp could not be reached. Try again in a moment.',
                self::isPermissionError($e->getMessage()) => 'WhatsApp refused: this connection is not allowed to manage the business profile. Reconnect WhatsApp and grant "Manage WhatsApp Business accounts" (full control).',
                default => $e->getMessage(),
            })->danger()->persistent()->send();

            return;
        } finally {
            if ($photo) {
                Storage::disk('local')->delete($photo);
            }
        }

        Notification::make()
            ->title('Business profile updated')
            ->body('Customers see the changes in WhatsApp within a few minutes.')
            ->success()
            ->send();

        $this->loadProfile();
    }
}
