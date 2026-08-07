<?php

namespace App\Filament\Resources;

use App\Domain\Ads\Services\PromoteSocialPostToCampaignService;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Models\AIAction;
use App\Domain\AI\Services\AIActionService;
use App\Domain\Social\Models\ConnectedAccount;
use App\Filament\Resources\AIActionResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AIActionResource extends Resource
{
    protected static ?string $model = AIAction::class;

    protected static ?string $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $navigationGroup = 'AI Studio';

    protected static ?string $navigationLabel = 'AI Actions';

    protected static ?string $slug = 'ai-actions';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Textarea::make('content')
                    ->label('Summary')
                    ->disabled()
                    ->columnSpanFull(),
                Forms\Components\Select::make('status')
                    ->options(ActionStatus::class)
                    ->disabled(),
                Forms\Components\TextInput::make('platform')
                    ->disabled(),
                Forms\Components\Placeholder::make('post_content')
                    ->label('Post content')
                    ->content(fn (?AIAction $record): string => static::payloadContentAsString($record) ?: '—')
                    ->columnSpanFull(),
                Forms\Components\KeyValue::make('execution_result')
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\Textarea::make('error_message')
                    ->disabled()
                    ->columnSpanFull(),
                Forms\Components\Textarea::make('rejection_reason')
                    ->disabled()
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('content')
                    ->label('Summary')
                    ->limit(45)
                    ->searchable(),
                Tables\Columns\TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ActionStatus|string $state): string => $state instanceof ActionStatus ? $state->value : (string) $state)
                    ->color(fn (ActionStatus|string $state): string => match ($state instanceof ActionStatus ? $state : ActionStatus::tryFrom((string) $state)) {
                        ActionStatus::PENDING_APPROVAL => 'warning',
                        ActionStatus::APPROVED => 'info',
                        ActionStatus::EXECUTING => 'gray',
                        ActionStatus::EXECUTED => 'success',
                        ActionStatus::REJECTED, ActionStatus::FAILED => 'danger',
                        default => 'secondary',
                    }),
                Tables\Columns\TextColumn::make('live_post')
                    ->label('Live Post')
                    ->state(fn (AIAction $record): ?string => $record->execution_result['post_id'] ?? null)
                    ->formatStateUsing(fn (?string $state): string => $state ? 'View on LinkedIn ↗' : '—')
                    ->url(fn (AIAction $record): ?string => static::linkedinPostUrl($record), shouldOpenInNewTab: true)
                    ->color(fn (AIAction $record): string => ($record->execution_result['post_id'] ?? null) ? 'primary' : 'gray'),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(ActionStatus::class),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),

                Tables\Actions\Action::make('edit_content')
                    ->label('Edit Content')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (AIAction $record): bool => $record->status === ActionStatus::PENDING_APPROVAL)
                    ->fillForm(fn (AIAction $record): array => [
                        'content' => static::payloadContentAsString($record),
                        'media_url' => $record->payload['media_url'] ?? '',
                    ])
                    ->form([
                        Forms\Components\Textarea::make('content')
                            ->label('Generated Post Text')
                            ->rows(6)
                            ->required(),
                        Forms\Components\TextInput::make('media_url')
                            ->label('Media URL (image / video)')
                            ->url()
                            ->placeholder('https://example.com/creative.jpg'),
                    ])
                    ->action(function (AIAction $record, array $data): void {
                        $payload = $record->payload ?? [];
                        $payload['content'] = $data['content'];
                        $payload['media_url'] = filled($data['media_url'] ?? null) ? $data['media_url'] : null;

                        $record->update([
                            'payload' => $payload,
                            'content' => $record->content ?: mb_substr($data['content'], 0, 200),
                        ]);

                        Notification::make()
                            ->title('Content Updated')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('approve')
                    ->label('Approve & Publish')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (AIAction $record): bool => $record->status === ActionStatus::PENDING_APPROVAL)
                    ->form([
                        Forms\Components\Select::make('connected_account_id')
                            ->label('Select Account to Publish From')
                            ->options(function (AIAction $record): array {
                                $platform = $record->platform ?? ($record->payload['platform'] ?? 'linkedin');
                                $platforms = match (strtolower((string) $platform)) {
                                    'x', 'twitter' => ['x', 'twitter'],
                                    'youtube' => ['youtube'],
                                    default => ['linkedin'],
                                };

                                return ConnectedAccount::query()
                                    ->where('user_id', Auth::id())
                                    ->whereIn('platform', $platforms)
                                    ->pluck('account_name', 'id')
                                    ->all();
                            })
                            ->required()
                            ->placeholder('Choose target account...'),
                    ])
                    ->action(function (AIAction $record, array $data, AIActionService $service): void {
                        $record->update([
                            'connected_account_id' => $data['connected_account_id'],
                        ]);

                        $service->approve($record->fresh());

                        Notification::make()
                            ->title('Action Approved')
                            ->body('Post execution has been queued to Horizon.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->visible(fn (AIAction $record): bool => $record->status === ActionStatus::PENDING_APPROVAL)
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Rejection Reason')
                            ->required(),
                    ])
                    ->action(function (AIAction $record, array $data, AIActionService $service): void {
                        $service->reject($record, $data['reason']);

                        Notification::make()
                            ->title('Action rejected')
                            ->danger()
                            ->send();
                    }),

                Tables\Actions\Action::make('view_error')
                    ->label('View Failure Reason')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('danger')
                    ->visible(fn (AIAction $record): bool => $record->status === ActionStatus::FAILED)
                    ->modalHeading('Execution Failed')
                    ->modalContent(fn (AIAction $record) => view('filament.modals.action-error', [
                        'error' => $record->error_message
                            ?? ($record->execution_result['error'] ?? 'Unknown error occurred during processing.'),
                    ]))
                    ->modalSubmitAction(false),

                Tables\Actions\Action::make('promote_to_paid')
                    ->label('Promote as Paid Campaign')
                    ->icon('heroicon-o-megaphone')
                    ->color('warning')
                    ->visible(fn (AIAction $record): bool => $record->status === ActionStatus::EXECUTED)
                    ->form([
                        Forms\Components\Select::make('ad_platform')
                            ->label('Target Ad Platform')
                            ->options([
                                'google' => 'Google Ads',
                                'snapchat' => 'Snapchat Ads',
                                'tiktok' => 'TikTok Ads',
                            ])
                            ->required(),
                        Forms\Components\Select::make('connected_account_id')
                            ->label('Paid Ad Account (optional)')
                            ->options(fn (): array => ConnectedAccount::query()
                                ->where('user_id', Auth::id())
                                ->where(function ($q) {
                                    $q->where('platform', 'like', '%_ads')
                                        ->orWhere('platform', 'like', '%google%')
                                        ->orWhere('platform', 'like', '%snapchat%')
                                        ->orWhere('platform', 'like', '%tiktok%');
                                })
                                ->pluck('account_name', 'id')
                                ->all())
                            ->placeholder('Auto-pick matching sandbox account'),
                        Forms\Components\TextInput::make('budget')
                            ->label('Starting Budget (USD)')
                            ->numeric()
                            ->default(100)
                            ->required(),
                    ])
                    ->action(function (
                        AIAction $record,
                        array $data,
                        PromoteSocialPostToCampaignService $promoter
                    ): void {
                        try {
                            $campaign = $promoter->promote(
                                $record,
                                $data['ad_platform'],
                                isset($data['connected_account_id']) ? (int) $data['connected_account_id'] : null,
                                (float) $data['budget'],
                            );

                            Notification::make()
                                ->title('Paid Campaign Draft Created')
                                ->body("Campaign #{$campaign->id} created from this social post (status PAUSED). Open Ad Campaigns to activate.")
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title('Promotion Failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAIActions::route('/'),
        ];
    }

    public static function linkedinPostUrl(AIAction $record): ?string
    {
        $postId = $record->execution_result['post_id'] ?? null;

        if (! is_string($postId) || $postId === '' || str_contains($postId, 'sandbox_mock')) {
            return null;
        }

        $urn = str_starts_with($postId, 'urn:li:')
            ? $postId
            : 'urn:li:share:'.$postId;

        return 'https://www.linkedin.com/feed/update/'.$urn;
    }

    /**
     * Payload content may be a string or a thread array (e.g. X posts).
     */
    public static function payloadContentAsString(?AIAction $record): string
    {
        if ($record === null) {
            return '';
        }

        $content = $record->payload['content'] ?? null;

        if (is_array($content)) {
            return implode("\n\n", array_map(
                static fn (mixed $part): string => is_scalar($part) || $part === null
                    ? (string) $part
                    : json_encode($part, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $content,
            ));
        }

        return (string) ($content ?? '');
    }
}
