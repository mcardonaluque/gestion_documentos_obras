<?php

namespace App\Filament\Resources\Planes;

use App\Models\Planes;
use BackedEnum;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;

class PlanesResource extends Resource
{
    protected static ?string $model = Planes::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'Planes Provinciales';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                 Forms\Components\TextInput::make('codigo_plan'),
                Forms\Components\TextInput::make('denominacion_plan'),
                Forms\Components\TextInput::make('Tipo_plan'),
                Forms\Components\TextInput::make('codigo_depar_reservado')
                    ->numeric(),
                Forms\Components\TextInput::make('Tipo_de_desagregado'),
                Forms\Components\TextInput::make('sufijo'),
                Forms\Components\TextInput::make('sufijo2'),
                Forms\Components\TextInput::make('grupo'),
                Forms\Components\TextInput::make('denominacion_eje'),
                Forms\Components\TextInput::make('tipo_telecel')
                    ->tel(),
                Forms\Components\TextInput::make('num_objetivo')
                    ->numeric(),
                Forms\Components\TextInput::make('organismo_gestor'),
                Forms\Components\Toggle::make('Adicional')
                     ->label('Adicional')
                     ->default(false)
                     ->dehydrated(true)
                    ->required(),
                Forms\Components\TextInput::make('Plan_original'),
                Forms\Components\TextInput::make('orden_grupo')
                    ->numeric(),
                Forms\Components\TextInput::make('codigo_depar_reservado_antiguo')
                    ->numeric(),
                Forms\Components\TextInput::make('Prevision'),
                Forms\Components\TextInput::make('Plurianual'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('Planes Provinciales')
            ->columns([
                Tables\Columns\TextColumn::make('codigo_plan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('denominacion_plan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('Tipo_plan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('codigo_depar_reservado')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('Tipo_de_desagregado')
                    ->searchable(),
                Tables\Columns\TextColumn::make('sufijo')
                    ->searchable(),
                Tables\Columns\TextColumn::make('sufijo2')
                    ->searchable(),
                Tables\Columns\TextColumn::make('grupo')
                    ->searchable(),
                Tables\Columns\TextColumn::make('denominacion_eje')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tipo_telecel')
                    ->searchable(),
                Tables\Columns\TextColumn::make('num_objetivo')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('organismo_gestor')
                    ->searchable(),
                Tables\Columns\IconColumn::make('Adicional')
                    ->boolean(),
                Tables\Columns\TextColumn::make('Plan_original')
                    ->searchable(),
                Tables\Columns\TextColumn::make('orden_grupo')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('codigo_depar_reservado_antiguo')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('Prevision')
                    ->searchable(),
                Tables\Columns\TextColumn::make('Plurianual')
                    ->searchable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Actions\EditAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlanes::route('/'),
            'create' => Pages\CreatePlanes::route('/create'),
            'edit' => Pages\EditPlanes::route('/{record}/edit'),
        ];
    }
}
