<?php

namespace App\Filament\Resources\Vendors\Schemas;

use App\Modules\BusinessTemplate\Models\BusinessType;
use App\Modules\Vendor\Enums\VendorStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VendorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Business')
                    ->columns(2)
                    ->schema([
                        TextInput::make('business_name')
                            ->required()
                            ->maxLength(255),
                        Select::make('business_type_code')
                            ->label('Business type')
                            ->options(fn (): array => BusinessType::where('is_active', true)->orderBy('name')->pluck('name', 'code')->all())
                            ->required()
                            ->visibleOn('create'),
                        Select::make('status')
                            ->options(VendorStatus::class)
                            ->required()
                            ->hiddenOn('create'),
                        Toggle::make('is_accepting_orders')
                            ->hiddenOn('create'),
                    ]),
                Section::make('Owner')
                    ->columns(2)
                    ->schema([
                        TextInput::make('owner_name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('owner_phone')
                            ->label('Owner WhatsApp number')
                            ->tel()
                            ->required()
                            ->helperText('The owner manages the shop by messaging from this number.')
                            ->visibleOn('create'),
                        TextInput::make('contact_phone')
                            ->tel()
                            ->required()
                            ->hiddenOn('create'),
                        TextInput::make('email')
                            ->label('Email address')
                            ->email(),
                    ]),
                Section::make('Address')
                    ->columns(3)
                    ->schema([
                        Textarea::make('address')
                            ->columnSpanFull(),
                        TextInput::make('city')
                            ->maxLength(100),
                        TextInput::make('state')
                            ->maxLength(100),
                        TextInput::make('pincode')
                            ->maxLength(10),
                    ]),
            ]);
    }
}
