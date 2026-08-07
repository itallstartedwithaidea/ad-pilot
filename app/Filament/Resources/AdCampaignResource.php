<?php

namespace App\Filament\Resources;

use App\Domain\Ads\Factories\AdDriverFactory;
use App\Domain\Ads\Jobs\AnalyzeAdPerformanceJob;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Social\Models\ConnectedAccount;
use App\Filament\Resources\AdCampaignResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AdCampaignResource extends Resource
{
    protected static ?string $model = AdCampaign::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationGroup = 'Paid Ads & Analytics';

    protected static ?string $modelLabel = 'Ad Campaign';

    protected static ?string $pluralModelLabel = 'Ad Campaigns';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('latestMetric');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Campaign Name')
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('platform')
                    ->label('Ad Platform')
                    ->options([
                        'google' => 'Google Ads',
                        'snapchat' => 'Snapchat Ads',
                        'tiktok' => 'TikTok Ads',
                    ])
                    ->required()
                    ->live(),

                Forms\Components\Select::make('connected_account_id')
                    ->label('Connected Ad Account')
                    ->options(fn (Forms\Get $get): array => ConnectedAccount::query()
                        ->where('user_id', Auth::id())
                        ->when(
                            filled($get('platform')),
                            fn (Builder $query) => $query->where('platform', 'like', '%'.$get('platform').'%')
                        )
                        ->pluck('account_name', 'id')
                        ->all())
                    ->searchable(),

                Forms\Components\TextInput::make('external_campaign_id')
                    ->label('Platform Campaign ID (External ID)')
                    ->required(),

                Forms\Components\TextInput::make('budget')
                    ->label('Budget')
                    ->numeric()
                    ->prefix('$')
                    ->required(),

                Forms\Components\Select::make('currency')
                    ->label('Currency')
                    ->options([
                        'USD' => 'USD',
                        'EUR' => 'EUR',
                        'GBP' => 'GBP',
                    ])
                    ->default('USD')
                    ->required(),

                Forms\Components\Select::make('status')
                    ->label('Campaign Status')
                    ->options([
                        'ACTIVE' => 'Active',
                        'PAUSED' => 'Paused',
                    ])
                    ->default('ACTIVE')
                    ->required(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Campaign')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->color(fn (string $state): string => match (strtolower($state)) {
                        'google', 'google_ads' => 'success',
                        'snapchat', 'snapchat_ads' => 'warning',
                        'tiktok', 'tiktok_ads' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('budget')
                    ->label('Budget')
                    ->money('USD')
                    ->sortable(),

                Tables\Columns\TextColumn::make('latest_spend')
                    ->label('Latest Spend')
                    ->state(fn (AdCampaign $record): ?float => $record->latestMetric?->spend !== null
                        ? (float) $record->latestMetric->spend
                        : (isset($record->metrics['spend']) ? (float) $record->metrics['spend'] : null))
                    ->money('USD')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('latest_roas')
                    ->label('Latest ROAS')
                    ->state(fn (AdCampaign $record): ?float => $record->latestMetric?->roas !== null
                        ? (float) $record->latestMetric->roas
                        : (isset($record->metrics['roas']) ? (float) $record->metrics['roas'] : null))
                    ->formatStateUsing(fn (?float $state): string => $state !== null ? number_format($state, 2).'x' : '—')
                    ->color(fn (?float $state): string => $state === null ? 'gray' : ($state >= 2.0 ? 'success' : ($state >= 1.0 ? 'warning' : 'danger'))),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => strtoupper($state) === 'ACTIVE' ? 'success' : 'danger'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d/m/Y')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),

                Tables\Actions\Action::make('pause')
                    ->label('Pause')
                    ->icon('heroicon-o-pause')
                    ->color('warning')
                    ->visible(fn (AdCampaign $record): bool => strtoupper((string) $record->status) === 'ACTIVE')
                    ->requiresConfirmation()
                    ->action(fn (AdCampaign $record) => static::syncCampaignStatus($record, 'PAUSED')),

                Tables\Actions\Action::make('activate')
                    ->label('Activate')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->visible(fn (AdCampaign $record): bool => strtoupper((string) $record->status) === 'PAUSED')
                    ->requiresConfirmation()
                    ->action(fn (AdCampaign $record) => static::syncCampaignStatus($record, 'ACTIVE')),

                Tables\Actions\Action::make('analyze_campaign')
                    ->label('Analyze with AI')
                    ->icon('heroicon-o-sparkles')
                    ->color('purple')
                    ->action(function (AdCampaign $record): void {
                        AnalyzeAdPerformanceJob::dispatch($record->id, (int) Auth::id());

                        Notification::make()
                            ->title('Processing in background…')
                            ->body('Campaign analysis has been queued. Check Smart Recommendations shortly.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function syncCampaignStatus(AdCampaign $record, string $status): void
    {
        try {
            static::syncCampaignStatusToPlatform($record, $status);

            $record->update(['status' => $status]);

            Notification::make()
                ->title($status === 'ACTIVE' ? 'Campaign Activated' : 'Campaign Paused')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title('Platform Sync Failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public static function syncCampaignStatusToPlatform(AdCampaign $record, string $status): void
    {
        if (! $record->connectedAccount || ! $record->external_campaign_id) {
            return;
        }

        $driver = AdDriverFactory::make($record->platform);
        $driver->updateCampaignStatus(
            $record->connectedAccount,
            (string) $record->external_campaign_id,
            $status
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdCampaigns::route('/'),
            'create' => Pages\CreateAdCampaign::route('/create'),
            'edit' => Pages\EditAdCampaign::route('/{record}/edit'),
        ];
    }
}
