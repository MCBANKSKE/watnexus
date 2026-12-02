<?php

namespace App\Filament\Pages;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Account\AccountDeletionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Account settings: profile, password and permanent account deletion
 * (the self-service process described on /data-deletion).
 */
class AccountSettings extends Page
{
    protected string $view = 'filament.admin.pages.account-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $title = 'Account settings';

    protected static ?string $slug = 'account';

    // Reached from the user menu, not the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected function getViewData(): array
    {
        $user = Auth::user();
        $company = $user->activeCompany();
        $otherMembers = $company
            ? DB::table('company_user')->where('company_id', $company->id)->where('user_id', '!=', $user->id)->count()
            : 0;

        return [
            'user' => $user,
            'company' => $company,
            'otherMembers' => $otherMembers,
            'counts' => $company && $otherMembers === 0 ? [
                'WhatsApp numbers' => WhatsAppPhoneNumber::query()->count(),
                'Contacts' => Contact::query()->count(),
                'Campaigns' => Campaign::query()->count(),
                'Messages' => Message::query()->count(),
            ] : [],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editProfile')
                ->label('Edit profile')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->fillForm(fn () => ['name' => Auth::user()->name])
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                ])
                ->action(function (array $data) {
                    Auth::user()->update(['name' => $data['name']]);
                    Notification::make()->title('Profile updated')->success()->send();
                }),

            Action::make('changePassword')
                ->label('Change password')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->schema([
                    TextInput::make('current_password')->label('Current password')->password()->revealable()->required()->currentPassword(),
                    TextInput::make('password')->label('New password')->password()->revealable()->required()->minLength(8)->confirmed(),
                    TextInput::make('password_confirmation')->label('Confirm new password')->password()->revealable()->required(),
                ])
                ->action(function (array $data) {
                    Auth::user()->update(['password' => $data['password']]);
                    Notification::make()->title('Password changed')->success()->send();
                }),

            $this->deleteAccountAction(),
        ];
    }

    public function deleteAccountAction(): Action
    {
        return Action::make('deleteAccount')
            ->label('Delete account')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete your account permanently?')
            ->modalDescription('This cannot be undone. If you are the only member of your company, the company and all of its WhatsApp connections, contacts, templates, campaigns, messages and API keys are deleted. Your WhatsApp Business Account and numbers at Meta are not deleted.')
            ->modalSubmitActionLabel('Delete everything')
            ->schema([
                TextInput::make('password')
                    ->label('Your password')
                    ->password()
                    ->revealable()
                    ->required()
                    ->currentPassword(),
                TextInput::make('confirmation')
                    ->label('Type DELETE to confirm')
                    ->required()
                    ->in(['DELETE'])
                    ->validationMessages(['in' => 'Type DELETE in capital letters.']),
            ])
            ->action(function (array $data) {
                $user = Auth::user();

                // Defence in depth: the form already validated the password.
                if (! Hash::check($data['password'], $user->password)) {
                    Notification::make()->title('The password is incorrect.')->danger()->send();

                    return;
                }

                // Log out first: logout() saves the remember token, which
                // would re-insert the user row if it ran after deletion.
                Auth::logout();
                app(AccountDeletionService::class)->delete($user);

                session()->invalidate();
                session()->regenerateToken();
                session()->flash('status', 'Your account and data have been deleted.');

                $this->redirect(route('home'));
            });
    }
}
