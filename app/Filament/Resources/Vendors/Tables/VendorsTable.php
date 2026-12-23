<?php

namespace App\Filament\Resources\Vendors\Tables;

use App\Modules\Vendor\Enums\VendorStatus;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VendorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('shop_code')
                    ->label('Shop ID')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('business_name')
                    ->searchable(),
                TextColumn::make('businessType.name')
                    ->label('Business type'),
                TextColumn::make('owner_name')
                    ->searchable(),
                TextColumn::make('contact_phone')
                    ->searchable(),
                TextColumn::make('city')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge(),
                IconColumn::make('is_accepting_orders')
                    ->label('Accepting orders')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(VendorStatus::class),
                SelectFilter::make('business_type_id')
                    ->label('Business type')
                    ->relationship('businessType', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
