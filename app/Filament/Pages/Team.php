<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Models\Company;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Team\TeamService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use RuntimeException;
use UnitEnum;

/**
 * Company admins invite teammates, create logins, set roles (Admin or
 * Agent), turn access off and see who has been replying.
 */
class Team extends Page implements HasTable
{
    use AdminOnly, InteractsWithTable;

    protected string $view = 'filament.admin.pages.team';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Team';

    protected static ?string $title = 'Team';

    // Top level, right under the dashboard and inbox, so inviting is easy to find.
    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 40;

    public static function getNavigationBadge(): ?string
    {
        $company = auth()->user()?->activeCompany();
        $pending = $company ? TeamInvitation::query()->where('company_id', $company->id)->pending()->count() : 0;

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pending invitations';
    }

    protected function company(): Company
    {
        return auth()->user()->activeCompany();
    }

    protected function team(): TeamService
    {
        return app(TeamService::class);
    }

    #[Computed]
    public function seats(): array
    {
        return $this->team()->seats($this->company());
    }

    #[Computed]
    public function invitations(): Collection
    {
        return TeamInvitation::query()->where('company_id', $this->company()->id)
            ->whereNull('accepted_at')->with('inviter')->latest()->get();
    }

    #[Computed]
    public function replyCounts(): array
    {
        return $this->team()->replyCounts($this->company());
    }

    public function table(Table $table): Table
    {
        $company = $this->company();

        return $table
            ->query(
                User::query()
                    ->join('company_user', 'company_user.user_id', '=', 'users.id')
                    ->where('company_user.company_id', $company->id)
                    ->select('users.*', 'company_user.role as team_role', 'company_user.is_active as team_active', 'company_user.created_at as joined_at')
                    ->addSelect(['last_reply_at' => \App\Models\Message::withoutGlobalScopes()
                        ->selectRaw('max(created_at)')
                        ->whereColumn('sender_id', 'users.id')
                        ->where('company_id', $company->id)
                        ->where('direction', 'outbound')])
            )
            ->defaultSort('joined_at')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->description(fn (User $record) => $record->email)
                    ->suffix(fn (User $record) => $record->is(auth()->user()) ? ' (you)' : '')
                    ->searchable(['users.name', 'users.email']),
                TextColumn::make('team_role')->label('Role')->badge()
                    ->formatStateUsing(fn ($state) => TeamService::ROLES[$state] ?? ucfirst((string) $state))
                    ->color(fn ($state) => $state === 'admin' ? 'primary' : 'gray'),
                TextColumn::make('team_active')->label('Access')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Active' : 'Turned off')
                    ->color(fn ($state) => $state ? 'success' : 'danger'),
                TextColumn::make('replies')->label('Messages sent (30 days)')
                    ->state(fn (User $record) => number_format($this->replyCounts[$record->id] ?? 0)),
                TextColumn::make('last_reply_at')->label('Last message')
                    ->since()->placeholder('Never')
                    ->tooltip(fn (User $record) => $record->last_reply_at),
                TextColumn::make('joined_at')->label('Joined')->date('j M Y')->sortable(),
            ])
            ->recordActions([
                Action::make('role')
                    ->label('Change role')->icon('heroicon-o-identification')->color('gray')
                    ->fillForm(fn (User $record) => ['role' => $record->team_role])
                    ->schema([$this->roleSelect()])
                    ->action(fn (User $record, array $data) => $this->attempt(
                        fn () => $this->team()->changeRole($company, $record, $data['role'], auth()->user()),
                        "{$record->name} is now ".TeamService::ROLES[$data['role']].'.'
                    )),
                Action::make('turnOff')
                    ->label('Turn off access')->icon('heroicon-o-no-symbol')->color('warning')
                    ->visible(fn (User $record) => $record->team_active && ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record) => "{$record->name} won't be able to log in. Their past messages stay, and you can turn access back on any time.")
                    ->action(fn (User $record) => $this->attempt(
                        fn () => $this->team()->setActive($company, $record, false, auth()->user()),
                        "{$record->name}'s access is turned off."
                    )),
                Action::make('turnOn')
                    ->label('Turn on access')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (User $record) => ! $record->team_active)
                    ->action(fn (User $record) => $this->attempt(
                        fn () => $this->team()->setActive($company, $record, true, auth()->user()),
                        "{$record->name} can log in again."
                    )),
                Action::make('remove')
                    ->label('Remove')->icon('heroicon-o-user-minus')->color('danger')
                    ->visible(fn (User $record) => ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record) => "Remove {$record->name}?")
                    ->modalDescription('They lose access to your company. Messages they sent stay in your chats with their name, and their seat is freed.')
                    ->action(fn (User $record) => $this->attempt(
                        fn () => $this->team()->remove($company, $record, auth()->user()),
                        "{$record->name} was removed from the team."
                    )),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label('Invite by email')->icon('heroicon-o-envelope')
                ->modalDescription('We email them a link to join. They pick their own password; the link works for '.TeamService::INVITATION_DAYS.' days.')
                ->schema([
                    TextInput::make('email')->email()->required()->maxLength(255),
                    TextInput::make('name')->label('Name (optional)')->maxLength(255),
                    $this->roleSelect(),
                ])
                ->action(function (array $data) {
                    try {
                        [$invitation, $token] = $this->team()->invite($this->company(), $data['email'], $data['role'], auth()->user(), $data['name'] ?? null);
                    } catch (RuntimeException $e) {
                        Notification::make()->title('Invitation not sent')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->sentNotification($invitation, $token);
                }),
            Action::make('add')
                ->label('Create login')->icon('heroicon-o-user-plus')->color('gray')
                ->modalDescription('Create an account and share the email and password with them yourself. They can change the password under Account settings.')
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->email()->required()->maxLength(255),
                    TextInput::make('password')->password()->revealable()->required()->rule(Password::min(8)),
                    $this->roleSelect(),
                ])
                ->action(fn (array $data) => $this->attempt(
                    fn () => $this->team()->addMember($this->company(), $data['name'], $data['email'], $data['password'], $data['role']),
                    "{$data['name']} can now log in with {$data['email']}."
                )),
        ];
    }

    public function resendInvitation(int $id): void
    {
        $invitation = $this->ownInvitation($id);

        try {
            [$invitation, $token] = $this->team()->invite($invitation->company, $invitation->email, $invitation->role, auth()->user(), $invitation->name);
        } catch (RuntimeException $e) {
            Notification::make()->title('Invitation not sent')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->sentNotification($invitation, $token);
    }

    public function revokeInvitation(int $id): void
    {
        $invitation = $this->ownInvitation($id);
        $this->team()->revoke($invitation);
        unset($this->invitations, $this->seats);

        Notification::make()->title("Invitation to {$invitation->email} cancelled")->success()->send();
    }

    protected function ownInvitation(int $id): TeamInvitation
    {
        return TeamInvitation::query()->where('company_id', $this->company()->id)->findOrFail($id);
    }

    protected function sentNotification(TeamInvitation $invitation, string $token): void
    {
        unset($this->invitations, $this->seats);

        Notification::make()
            ->title("Invitation sent to {$invitation->email}")
            ->body('If the email doesn\'t arrive, send them this link yourself: '.route('team.invitations.show', $token))
            ->success()->persistent()->send();
    }

    protected function roleSelect(): Select
    {
        return Select::make('role')->required()->default('member')->native(false)
            ->options([
                'member' => 'Agent — chats with customers in the inbox',
                'admin' => 'Admin — also manages team, billing, WhatsApp, templates and campaigns',
            ]);
    }

    protected function attempt(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            Notification::make()->title('Not done')->body($e->getMessage())->danger()->send();

            return;
        }

        unset($this->seats, $this->replyCounts);
        Notification::make()->title($success)->success()->send();
    }

    /**
     * The page URL, or null when its route isn't registered. That happens when
     * Filament's component cache (bootstrap/cache/filament) was built before
     * this page existed; links to it are hidden instead of failing.
     */
    public static function urlIfRegistered(): ?string
    {
        return \Illuminate\Support\Facades\Route::has(static::getRouteName()) ? static::getUrl() : null;
    }
}
