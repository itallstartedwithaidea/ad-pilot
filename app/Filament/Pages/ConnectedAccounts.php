<?php

namespace App\Filament\Pages;

use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Social\Services\SandboxAccountConnector;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class ConnectedAccounts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Connected Accounts';

    protected static ?string $title = 'Connected Social & Ad Accounts';

    protected static ?string $slug = 'connected-accounts';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'filament.pages.connected-accounts';

    public function mount(): void
    {
        if ($success = session()->pull('success')) {
            Notification::make()
                ->title('Success')
                ->body($success)
                ->success()
                ->send();
        }

        if ($error = session()->pull('error')) {
            Notification::make()
                ->title('Connection Failed')
                ->body($error)
                ->danger()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect_linkedin')
                ->label('Connect LinkedIn (OAuth)')
                ->icon('heroicon-m-link')
                ->color('primary')
                ->url(route('social.linkedin.redirect')),

            Action::make('connect_google')
                ->label('Connect Google Ads (OAuth)')
                ->icon('heroicon-m-globe-alt')
                ->color('success')
                ->url(route('social.google.redirect')),

            Action::make('connect_social_sandbox')
                ->label('Connect Social (Sandbox)')
                ->icon('heroicon-m-plus')
                ->color('gray')
                ->form([
                    Select::make('platform')
                        ->label('Social Platform')
                        ->options([
                            'x' => 'X (Twitter)',
                            'youtube' => 'YouTube',
                            'linkedin' => 'LinkedIn (Sandbox)',
                        ])
                        ->required(),
                    TextInput::make('account_name')
                        ->label('Display Name')
                        ->placeholder('Optional custom account name'),
                ])
                ->action(function (array $data, SandboxAccountConnector $connector): void {
                    $account = $connector->connect(Auth::user(), $data['platform'], [
                        'account_name' => $data['account_name'] ?: null,
                    ]);

                    Notification::make()
                        ->title('Social Account Connected')
                        ->body(ucfirst($account->platform).' sandbox account is ready for publishing tests.')
                        ->success()
                        ->send();
                }),

            Action::make('connect_ads_sandbox')
                ->label('Connect Paid Ad Account (Sandbox)')
                ->icon('heroicon-m-currency-dollar')
                ->color('warning')
                ->form([
                    Select::make('platform')
                        ->label('Ad Platform')
                        ->options([
                            'google_ads' => 'Google Ads',
                            'snapchat_ads' => 'Snapchat Ads',
                            'tiktok_ads' => 'TikTok Ads',
                        ])
                        ->required()
                        ->live(),
                    TextInput::make('platform_account_id')
                        ->label(fn ($get): string => match ($get('platform')) {
                            'google_ads' => 'Google Ads Customer ID',
                            'snapchat_ads' => 'Snapchat Ad Account ID',
                            'tiktok_ads' => 'TikTok Advertiser ID',
                            default => 'Platform Account ID',
                        })
                        ->placeholder('e.g. 1234567890')
                        ->required(),
                    TextInput::make('account_name')
                        ->label('Account Display Name')
                        ->required(),
                ])
                ->action(function (array $data, SandboxAccountConnector $connector): void {
                    $account = $connector->connect(Auth::user(), $data['platform'], [
                        'platform_account_id' => $data['platform_account_id'],
                        'account_name' => $data['account_name'],
                        'meta_data' => ['account_type' => 'paid_ads'],
                    ]);

                    Notification::make()
                        ->title('Paid Ad Account Connected')
                        ->body($account->account_name.' linked (sandbox tokens). You can now sync / manage campaigns.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                ConnectedAccount::query()->where('user_id', Auth::id())
            )
            ->columns([
                TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', ucfirst($state)))
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'google') => 'success',
                        str_contains($state, 'snapchat') => 'warning',
                        str_contains($state, 'tiktok') => 'danger',
                        $state === 'linkedin' => 'info',
                        in_array($state, ['x', 'twitter'], true) => 'gray',
                        $state === 'youtube' => 'danger',
                        default => 'primary',
                    }),

                TextColumn::make('account_type')
                    ->label('Type')
                    ->badge()
                    ->state(fn (ConnectedAccount $record): string => str_contains($record->platform, '_ads')
                        || ($record->meta_data['account_type'] ?? null) === 'paid_ads'
                        ? 'Paid Ads'
                        : 'Social')
                    ->color(fn (string $state): string => $state === 'Paid Ads' ? 'success' : 'info'),

                TextColumn::make('account_name')
                    ->label('Account Name')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('platform_account_id')
                    ->label('Account / Customer ID')
                    ->toggleable(),

                IconColumn::make('token_status')
                    ->label('Token Status')
                    ->boolean()
                    ->getStateUsing(fn (ConnectedAccount $record): bool => ! $record->isExpired())
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger'),

                TextColumn::make('mode')
                    ->label('Mode')
                    ->badge()
                    ->state(fn (ConnectedAccount $record): string => ($record->meta_data['mode'] ?? 'live') === 'sandbox' ? 'Sandbox' : 'Live')
                    ->color(fn (string $state): string => $state === 'Sandbox' ? 'warning' : 'success'),

                TextColumn::make('expires_at')
                    ->label('Expires At')
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Connected At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->actions([
                TableAction::make('select_google_customer')
                    ->label('Select Ads Customer')
                    ->icon('heroicon-o-building-office-2')
                    ->color('success')
                    ->visible(fn (ConnectedAccount $record): bool => $record->platform === 'google_ads'
                        && (bool) ($record->meta_data['pending_customer_selection'] ?? false))
                    ->action(function (ConnectedAccount $record): void {
                        session([
                            'google_ads_pending_account_id' => $record->id,
                            'google_ads_customer_ids' => $record->meta_data['accessible_customer_ids'] ?? [],
                        ]);

                        $this->redirect(route('google.accounts.select'));
                    }),

                TableAction::make('disconnect')
                    ->label('Disconnect')
                    ->color('danger')
                    ->icon('heroicon-o-trash')
                    ->requiresConfirmation()
                    ->action(function (ConnectedAccount $record): void {
                        $record->delete();

                        Notification::make()
                            ->title('Account Disconnected')
                            ->success()
                            ->send();
                    }),
            ])
            ->emptyStateHeading('No accounts connected')
            ->emptyStateDescription('Connect LinkedIn or Google Ads via OAuth, or use sandbox connectors for X, YouTube, and other ad platforms.')
            ->emptyStateActions([
                TableAction::make('connect_linkedin_empty')
                    ->label('Connect LinkedIn')
                    ->url(route('social.linkedin.redirect')),
                TableAction::make('connect_google_empty')
                    ->label('Connect Google Ads')
                    ->url(route('social.google.redirect')),
            ]);
    }
}
