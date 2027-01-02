<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Audit\AuditLogger;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateShopProfile implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private AuditLogger $auditLogger,
        private ShopProfile $shopProfile,
    ) {}

    public function description(): Stringable|string
    {
        return 'Save or clear the shop Facebook and Instagram profile links. Pass a full URL, a profile handle, or an empty string to remove a link.';
    }

    public function handle(Request $request): Stringable|string
    {
        try {
            $validated = $request->validate([
                'facebook_url' => ['nullable', 'string', 'max:255'],
                'instagram_url' => ['nullable', 'string', 'max:255'],
            ]);
        } catch (ValidationException $exception) {
            return 'The profile was not saved: '.implode(' ', $exception->validator->errors()->all());
        }

        $links = [];

        if ($request->has('facebook_url')) {
            $links['facebook_url'] = $validated['facebook_url'] ?? '';
        }

        if ($request->has('instagram_url')) {
            $links['instagram_url'] = $validated['instagram_url'] ?? '';
        }

        if ($links === []) {
            return 'Send a Facebook or Instagram link to save.';
        }

        try {
            $this->shopProfile->save($this->vendor, $links);
        } catch (ValidationException $exception) {
            return 'The profile was not saved: '.implode(' ', $exception->validator->errors()->all());
        }

        $this->vendor->refresh();

        $this->auditLogger->record('vendor.profile_updated', $this->vendor, [
            'facebook_url' => $this->shopProfile->facebookUrl($this->vendor),
            'instagram_url' => $this->shopProfile->instagramUrl($this->vendor),
            'via' => 'whatsapp_assistant',
        ], $this->member, $this->vendor->id);

        return implode(' ', array_filter([
            'Shop profile saved.',
            $this->shopProfile->instagramUrl($this->vendor) !== null ? 'Instagram: '.$this->shopProfile->instagramUrl($this->vendor) : 'Instagram: not set.',
            $this->shopProfile->facebookUrl($this->vendor) !== null ? 'Facebook: '.$this->shopProfile->facebookUrl($this->vendor) : 'Facebook: not set.',
        ]));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'facebook_url' => $schema->string()->description('Facebook page URL or handle. Empty string removes it.'),
            'instagram_url' => $schema->string()->description('Instagram profile URL or handle. Empty string removes it.'),
        ];
    }
}
