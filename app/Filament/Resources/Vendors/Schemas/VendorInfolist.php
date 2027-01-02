<?php

namespace App\Filament\Resources\Vendors\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class VendorInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('shop_code'),
                TextEntry::make('business_name'),
                TextEntry::make('businessType.name')
                    ->label('Business type'),
                TextEntry::make('template_version')
                    ->numeric(),
                TextEntry::make('owner_name'),
                TextEntry::make('contact_phone'),
                TextEntry::make('email')
                    ->label('Email address')
                    ->placeholder('-'),
                TextEntry::make('settings.instagram_url')
                    ->label('Instagram')
                    ->placeholder('-'),
                TextEntry::make('settings.facebook_url')
                    ->label('Facebook')
                    ->placeholder('-'),
                TextEntry::make('address')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('city')
                    ->placeholder('-'),
                TextEntry::make('state')
                    ->placeholder('-'),
                TextEntry::make('pincode')
                    ->placeholder('-'),
                TextEntry::make('timezone'),
                TextEntry::make('currency'),
                TextEntry::make('status')
                    ->badge(),
                IconEntry::make('is_accepting_orders')
                    ->boolean(),
                TextEntry::make('activated_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }
}
