<?php

namespace App\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\VendorResource;
use App\Modules\Vendor\Services\ShopProfile;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditVendor extends EditRecord
{
    protected static string $resource = VendorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $profile = app(ShopProfile::class);
        $settings = $this->record->settings ?? [];
        $incoming = $data['settings'] ?? [];

        try {
            $facebook = $profile->normalizeFacebook($incoming['facebook_url'] ?? null);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'settings.facebook_url' => 'Sahi facebook.com link dijiye.',
            ]);
        }

        try {
            $instagram = $profile->normalizeInstagram($incoming['instagram_url'] ?? null);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'settings.instagram_url' => 'Sahi instagram.com link dijiye.',
            ]);
        }

        if ($facebook === null) {
            unset($settings['facebook_url']);
        } else {
            $settings['facebook_url'] = $facebook;
        }

        if ($instagram === null) {
            unset($settings['instagram_url']);
        } else {
            $settings['instagram_url'] = $instagram;
        }

        $data['settings'] = $settings;

        return $data;
    }
}
