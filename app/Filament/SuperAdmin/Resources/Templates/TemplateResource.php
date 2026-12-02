<?php

namespace App\Filament\SuperAdmin\Resources\Templates;

use App\Filament\SuperAdmin\Resources\Templates\Pages;
use App\Models\MessageTemplate;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class TemplateResource extends Resource
{
    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $modelLabel = 'template';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = MessageTemplate::where('status', 'pending')->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Waiting for Meta review';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('name')->fontFamily('mono'),
                TextEntry::make('category')->badge(),
                TextEntry::make('language'),
                TextEntry::make('status')->badge(),
                TextEntry::make('whatsapp_template_id')->label('Meta ID')->placeholder('—'),
                TextEntry::make('synced_at')->since()->placeholder('Never'),
                TextEntry::make('rejection_reason')->placeholder('—'),
            ]),
            Section::make('Content')->columnSpanFull()->schema([
                TextEntry::make('header.text')->label('Header')->placeholder('—'),
                TextEntry::make('body')->state(fn (MessageTemplate $r) => $r->bodyText())->prose(),
                TextEntry::make('footer')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('name')->searchable()->fontFamily('mono'),
                TextColumn::make('company.name')->label('Company')->searchable()->sortable(),
                TextColumn::make('category')->badge()->color('gray'),
                TextColumn::make('language'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'approved' => 'success', 'pending' => 'warning', 'rejected', 'disabled' => 'danger', default => 'gray' }),
                TextColumn::make('body')->limit(50)->toggleable(),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draft', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paused' => 'Paused', 'disabled' => 'Disabled']),
                SelectFilter::make('category')->options(['marketing' => 'Marketing', 'utility' => 'Utility', 'authentication' => 'Authentication']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTemplates::route('/'),
            'view' => Pages\ViewTemplate::route('/{record}'),
        ];
    }
}
