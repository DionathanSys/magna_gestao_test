<?php

namespace App\Filament\Resources\ResultadoPeriodos;

use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseAbastecimentosResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseGarantiasResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseManutencaoResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseServicosResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\AnaliseViagensResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\CreateResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\EditResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\Pages\ListResultadoPeriodos;
use App\Filament\Resources\ResultadoPeriodos\Pages\ViewResultadoPeriodo;
use App\Filament\Resources\ResultadoPeriodos\RelationManagers\AbastecimentosRelationManager;
use App\Filament\Resources\ResultadoPeriodos\RelationManagers\DocumentosFreteRelationManager;
use App\Filament\Resources\ResultadoPeriodos\RelationManagers\ManutencaoLancamentosRelationManager;
use App\Filament\Resources\ResultadoPeriodos\RelationManagers\ViagensRelationManager;
use App\Filament\Resources\ResultadoPeriodos\Schemas\ResultadoPeriodoForm;
use App\Filament\Resources\ResultadoPeriodos\Schemas\ResultadoPeriodoInfolist;
use App\Filament\Resources\ResultadoPeriodos\Tables\ResultadoPeriodosTable;
use App\Filament\Resources\ResultadoPeriodos\Widgets\ResultadoPeriodoStats;
use App\Models\ResultadoPeriodo;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ResultadoPeriodoResource extends Resource
{
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return false;
    }

    protected static ?string $model = ResultadoPeriodo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return ResultadoPeriodoForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ResultadoPeriodoInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ResultadoPeriodosTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AbastecimentosRelationManager::class,
            ViagensRelationManager::class,
            DocumentosFreteRelationManager::class,
            ManutencaoLancamentosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResultadoPeriodos::route('/'),
            'analise' => AnaliseResultadoPeriodo::route('/{record}/analise'),
            'analise-viagens' => AnaliseViagensResultadoPeriodo::route('/{record}/analise/viagens'),
            'analise-abastecimentos' => AnaliseAbastecimentosResultadoPeriodo::route('/{record}/analise/abastecimentos'),
            'analise-manutencao' => AnaliseManutencaoResultadoPeriodo::route('/{record}/analise/manutencao'),
            'analise-servicos' => AnaliseServicosResultadoPeriodo::route('/{record}/analise/servicos'),
            'analise-garantias' => AnaliseGarantiasResultadoPeriodo::route('/{record}/analise/garantias'),
            // 'create' => CreateResultadoPeriodo::route('/create'),
            // 'view' => ViewResultadoPeriodo::route('/{record}'),
            'edit' => EditResultadoPeriodo::route('/{record}/edit'),
        ];
    }

    public static function getWidgets(): array
    {
        return [
            ResultadoPeriodoStats::class,
        ];
    }
}
