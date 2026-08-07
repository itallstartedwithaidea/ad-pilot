<?php

namespace App\Filament\Resources;

use App\Domain\Ads\Models\AdRecommendation;
use App\Domain\Ads\Services\ApplyAdRecommendationService;
use App\Filament\Resources\AdRecommendationResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AdRecommendationResource extends Resource
{
    protected static ?string $model = AdRecommendation::class;

    protected static ?string $navigationIcon = 'heroicon-o-light-bulb';

    protected static ?string $navigationGroup = 'Paid Ads & Analytics';

    protected static ?string $modelLabel = 'Ad Recommendation';

    protected static ?string $pluralModelLabel = 'Smart Recommendations Center';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Select::make('ad_campaign_id')
                    ->relationship('campaign', 'name')
                    ->label('Ad Campaign')
                    ->disabled(),

                Forms\Components\Select::make('action_type')
                    ->label('Structured Action Type')
                    ->options([
                        'PAUSE_CAMPAIGN' => 'Pause Campaign',
                        'ADJUST_BUDGET' => 'Adjust Budget',
                        'NONE' => 'None (creative only)',
                    ])
                    ->disabled(),

                Forms\Components\KeyValue::make('action_payload')
                    ->label('Action Payload')
                    ->disabled()
                    ->columnSpanFull(),

                Forms\Components\Textarea::make('summary')
                    ->label('Analysis Summary')
                    ->rows(3)
                    ->disabled()
                    ->columnSpanFull(),

                Forms\Components\Textarea::make('recommendations_list')
                    ->label('Recommended Optimization Steps')
                    ->formatStateUsing(fn ($state): string => is_array($state)
                        ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        : (string) $state)
                    ->dehydrated(false)
                    ->rows(8)
                    ->disabled()
                    ->columnSpanFull(),

                Forms\Components\Textarea::make('suggested_ad_copies')
                    ->label('Suggested Ad Copies')
                    ->formatStateUsing(fn ($state): string => is_array($state)
                        ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        : (string) $state)
                    ->dehydrated(false)
                    ->rows(8)
                    ->disabled()
                    ->columnSpanFull(),

                Forms\Components\Select::make('status')
                    ->label('Recommendation Status')
                    ->options([
                        'PENDING' => 'Pending',
                        'APPLIED' => 'Applied',
                        'DISMISSED' => 'Dismissed',
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('campaign.name')
                    ->label('Campaign')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('action_type')
                    ->label('Action')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state instanceof \BackedEnum ? $state->value : (string) $state)
                    ->color(fn ($state): string => match ($state instanceof \BackedEnum ? $state->value : (string) $state) {
                        'PAUSE_CAMPAIGN' => 'danger',
                        'ADJUST_BUDGET' => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('summary')
                    ->label('Summary')
                    ->limit(60),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match (strtoupper($state)) {
                        'PENDING' => 'warning',
                        'APPLIED' => 'success',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),

                Tables\Actions\Action::make('apply_recommendation')
                    ->label('Apply Recommendation')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (AdRecommendation $record): bool => strtoupper((string) $record->status) === 'PENDING')
                    ->requiresConfirmation()
                    ->modalDescription('Executes the structured action_type from OpenRouter (PAUSE_CAMPAIGN / ADJUST_BUDGET / NONE) — never keyword matching.')
                    ->action(function (AdRecommendation $record, ApplyAdRecommendationService $service): void {
                        try {
                            $result = $service->apply($record);

                            Notification::make()
                                ->title('Recommendation Applied')
                                ->body(implode(' ', $result['actions']).($result['platform_synced'] ? ' Platform sync: yes.' : ' Platform sync: local-only / none.'))
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title('Apply Failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Tables\Actions\Action::make('dismiss')
                    ->label('Dismiss')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->visible(fn (AdRecommendation $record): bool => strtoupper((string) $record->status) === 'PENDING')
                    ->requiresConfirmation()
                    ->action(function (AdRecommendation $record): void {
                        $record->update(['status' => 'DISMISSED']);

                        Notification::make()
                            ->title('Recommendation Dismissed')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdRecommendations::route('/'),
            'view' => Pages\ViewAdRecommendation::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
