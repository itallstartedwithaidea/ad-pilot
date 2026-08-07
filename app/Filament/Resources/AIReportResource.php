<?php

namespace App\Filament\Resources;

use App\Domain\Analytics\Models\AIReport;
use App\Filament\Resources\AIReportResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class AIReportResource extends Resource
{
    protected static ?string $model = AIReport::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationGroup = 'AI Studio';

    protected static ?string $navigationLabel = 'AI Reports';

    protected static ?string $slug = 'ai-reports';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('title')
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\DateTimePicker::make('period_start')
                    ->disabled(),
                Forms\Components\DateTimePicker::make('period_end')
                    ->disabled(),
                Forms\Components\KeyValue::make('metrics_summary')
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\TagsInput::make('insights')
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\Textarea::make('recommendations')
                    ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT) : $state)
                    ->dehydrated(false)
                    ->rows(8)
                    ->columnSpanFull()
                    ->disabled(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('period_start')->date(),
                Tables\Columns\TextColumn::make('period_end')->date(),
                Tables\Columns\TextColumn::make('created_at')->dateTime(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAIReports::route('/'),
        ];
    }
}
