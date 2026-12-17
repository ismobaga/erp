<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\HasPermissionAccess;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\PhoneFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    use HasPermissionAccess;

    protected static string $permissionScope = 'users';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Équipe';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['lg' => 12])
                    ->schema([
                        Section::make('Identité du personnel')
                            ->description('Gérez votre équipe, vos collaborateurs et les accès administratifs dans tout l’ERP.')
                            ->extraAttributes(['class' => 'ledger-pillar ledger-pillar-primary'])
                            ->columnSpan(['lg' => 8])
                            ->columns(['lg' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nom complet')
                                    ->required(),
                                TextInput::make('email')
                                    ->label('Adresse e-mail')
                                    ->email()
                                    ->unique(ignoreRecord: true)
                                    ->live(onBlur: true)
                                    ->required(fn (Get $get): bool => blank($get('phone')))
                                    ->rules(fn (Get $get): array => blank($get('phone')) ? ['required'] : [])
                                    ->validationMessages(['required' => 'Veuillez saisir un e-mail ou un numéro de téléphone.']),
                                TextInput::make('phone')
                                    ->label('Téléphone')
                                    ->tel()
                                    ->live(onBlur: true)
                                    ->required(fn (Get $get): bool => blank($get('email')))
                                    ->rules(fn (Get $get): array => blank($get('email')) ? ['required'] : [])
                                    ->validationMessages(['required' => 'Veuillez saisir un e-mail ou un numéro de téléphone.'])
                                    ->dehydrateStateUsing(fn ($state): ?string => filled($state) ? PhoneFormatter::normalize((string) $state) : null),
                                Select::make('status')
                                    ->options([
                                        'active' => 'Actif',
                                        'away' => 'Absent',
                                        'offline' => 'Hors ligne',
                                        'restricted' => 'Restreint',
                                    ])
                                    ->default('active')
                                    ->native(false)
                                    ->required(),
                                Select::make('roles')
                                    ->label('Rôles (société actuelle)')
                                    ->helperText('Les rôles s’appliquent uniquement à la société active. Changez de société pour gérer les accès ailleurs.')
                                    // The roles relation is team-scoped (Spatie teams):
                                    // it reads and writes assignments for the current
                                    // company only. Super Admin is a global role and can
                                    // never be granted from here.
                                    ->relationship(
                                        'roles',
                                        'name',
                                        fn (Builder $query): Builder => $query
                                            ->whereNull('company_id')
                                            ->where('name', '!=', 'Super Admin'),
                                    )
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Contrôles d’accès')
                            ->description('Gestion des identifiants et des autorisations opérationnelles.')
                            ->extraAttributes(['class' => 'ledger-summary-card'])
                            ->columnSpan(['lg' => 4])
                            ->schema([
                                TextInput::make('password')
                                    ->password()
                                    ->revealable()
                                    ->dehydrated(fn ($state): bool => filled($state))
                                    ->dehydrateStateUsing(fn ($state): string => Hash::make($state))
                                    ->required(fn (string $operation): bool => $operation === 'create'),
                            ]),
                    ]),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Collaborateur')
                    ->description(fn (User $record): ?string => $record->email ?? $record->phone)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('access_tier')
                    ->label('Niveau d’accès')
                    ->state(fn (User $record): string => static::resolveAccessTier($record))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Accès admin' => 'primary',
                        'Restreint' => 'danger',
                        'Prestataire' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('role_summary')
                    ->label('Permissions')
                    ->state(fn (User $record): string => $record->getRoleNames()->join(', ') ?: 'Espace standard')
                    ->wrap(),
                TextColumn::make('phone')
                    ->label('Contact')
                    ->placeholder('Aucune ligne directe'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'away' => 'warning',
                        'restricted' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('last_login_at')
                    ->label('Dernière activité')
                    ->since(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Actif',
                        'away' => 'Absent',
                        'offline' => 'Hors ligne',
                        'restricted' => 'Restreint',
                    ]),
                SelectFilter::make('roles')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('removeFromCompany')
                    ->label('Retirer de la société')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Retirer ce membre de la société ?')
                    ->modalDescription('Ses rôles dans cette société seront révoqués et il n’y aura plus accès. Son compte et ses accès dans d’autres sociétés sont conservés.')
                    ->visible(fn (User $record): bool => currentCompany() !== null
                        && $record->getKey() !== auth()->id())
                    ->action(fn (User $record) => static::removeFromCurrentCompany($record)),
                // Deleting a user account is global (it affects every company
                // the user belongs to) — reserved for Super Admins.
                DeleteAction::make()
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false),
                ]),
            ]);
    }

    /**
     * Offboard a user from the active company: revoke their roles in this
     * company and drop the membership. Their account, and any roles in other
     * companies, are untouched. If their session still points to this
     * company, SetCurrentCompany discards it on their next request.
     */
    public static function removeFromCurrentCompany(User $record): void
    {
        $company = currentCompany();

        if ($company === null) {
            return;
        }

        // The roles relation is team-scoped, so detach() only removes
        // assignments belonging to the current company.
        $record->roles()->detach();
        $record->unsetRelation('roles');

        $record->companies()->detach($company->id);

        Notification::make()
            ->title('Membre retiré de la société.')
            ->body($record->name.' n’a plus accès à '.$company->name.'.')
            ->success()
            ->send();
    }

    protected static function resolveAccessTier(User $record): string
    {
        $roles = $record->getRoleNames()->map(fn (string $role): string => str($role)->lower()->toString());

        if ($record->status === 'restricted') {
            return 'Restreint';
        }

        if ($roles->contains(fn (string $role): bool => str_contains($role, 'admin'))) {
            return 'Accès admin';
        }

        if ($roles->contains(fn (string $role): bool => str_contains($role, 'contract'))) {
            return 'Prestataire';
        }

        return 'Standard';
    }

    public static function getEloquentQuery(): Builder
    {
        $companyId = currentCompany()?->id;

        if ($companyId === null) {
            // No company context (e.g. Super Admin without an attached
            // company) — show nothing rather than erroring or leaking users.
            return parent::getEloquentQuery()->whereRaw('0 = 1');
        }

        return parent::getEloquentQuery()
            ->whereHas('companies', fn (Builder $q) => $q->where('companies.id', $companyId));
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
