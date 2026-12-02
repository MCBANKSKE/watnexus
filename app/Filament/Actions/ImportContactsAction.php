<?php

namespace App\Filament\Actions;

use App\Models\ContactList;
use App\Services\Contacts\ContactImportService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * "Import CSV" action used on the Contacts and Contact list pages.
 */
class ImportContactsAction
{
    /**
     * @param  Closure|null  $list  Resolves a fixed list (contact-list page); otherwise the user may choose one.
     */
    public static function make(?Closure $list = null): Action
    {
        return Action::make('importContacts')
            ->label('Import CSV')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->modalDescription('Upload a .csv with a header row containing a "phone" column and optionally "name" and "email". Numbers should include the country code (e.g. 254712345678).')
            ->schema(array_filter([
                FileUpload::make('file')
                    ->label('CSV file')
                    ->disk('local')
                    ->directory('contact-imports')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])
                    ->maxSize(20480)
                    ->required(),
                TextInput::make('default_country_code')
                    ->label('Default country code')
                    ->prefix('+')
                    ->default(fn () => auth()->user()?->activeCompany()?->dialCode())
                    ->placeholder('254')
                    ->helperText('Used for local numbers that start with 0.')
                    ->regex('/^\d{1,4}$/'),
                $list ? null : Select::make('contact_list_id')
                    ->label('Add to list (optional)')
                    ->options(fn () => ContactList::query()->pluck('name', 'id')),
            ]))
            ->action(function (array $data) use ($list) {
                $company = auth()->user()->activeCompany();
                $target = $list ? $list() : (isset($data['contact_list_id']) ? ContactList::find($data['contact_list_id']) : null);
                $path = Storage::disk('local')->path($data['file']);

                try {
                    $result = app(ContactImportService::class)->import(
                        $company,
                        $path,
                        $target,
                        $data['default_country_code'] ?? null
                    );
                } catch (RuntimeException $e) {
                    Notification::make()->title('Import failed')->body($e->getMessage())->danger()->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($data['file']);
                }

                Notification::make()
                    ->title("Imported {$result['created']} new and updated {$result['updated']} contact(s)")
                    ->body($result['skipped']
                        ? "{$result['skipped']} row(s) skipped. ".implode(' ', array_slice($result['errors'], 0, 5))
                        : null)
                    ->status($result['skipped'] ? 'warning' : 'success')
                    ->persistent($result['skipped'] > 0)
                    ->send();
            });
    }
}
