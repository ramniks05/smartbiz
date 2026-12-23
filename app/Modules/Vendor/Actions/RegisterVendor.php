<?php

namespace App\Modules\Vendor\Actions;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Models\BusinessType;
use App\Modules\BusinessTemplate\Services\TemplateAttributeValidator;
use App\Modules\Shared\Support\PhoneNumber;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Enums\VendorStatus;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Facades\DB;

/**
 * Onboards a new vendor: assigns a shop code, pins the business template
 * version, creates the verified owner and the central WhatsApp channel.
 */
class RegisterVendor
{
    public function __construct(
        private BusinessTemplateRegistry $registry,
        private TemplateAttributeValidator $attributeValidator,
        private TenantContext $tenantContext,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     business_name: string,
     *     business_type_code: string,
     *     owner_name: string,
     *     owner_phone: string,
     *     email?: ?string,
     *     address?: ?string,
     *     city?: ?string,
     *     state?: ?string,
     *     pincode?: ?string,
     *     settings?: array<string, mixed>,
     * }  $data
     */
    public function handle(array $data): Vendor
    {
        $businessType = BusinessType::where('code', $data['business_type_code'])
            ->where('is_active', true)
            ->firstOrFail();

        $template = $this->registry->get($businessType->code);
        $settings = $this->attributeValidator->validateVendorSettings($template, $data['settings'] ?? []);
        $ownerPhone = PhoneNumber::normalize($data['owner_phone']);

        return DB::transaction(function () use ($data, $businessType, $template, $settings, $ownerPhone): Vendor {
            $vendor = Vendor::create([
                'business_name' => $data['business_name'],
                'business_type_id' => $businessType->id,
                'template_version' => $template->version(),
                'owner_name' => $data['owner_name'],
                'contact_phone' => $ownerPhone,
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'state' => $data['state'] ?? null,
                'pincode' => $data['pincode'] ?? null,
                'timezone' => config('smartbiz.default_timezone'),
                'currency' => config('smartbiz.currency'),
                'status' => VendorStatus::Active,
                'settings' => $settings,
                'activated_at' => now(),
            ]);

            $this->tenantContext->run($vendor, function () use ($vendor, $data, $ownerPhone): void {
                $vendor->members()->create([
                    'name' => $data['owner_name'],
                    'phone_number' => $ownerPhone,
                    'role' => VendorMemberRole::Owner,
                    'verified_at' => now(),
                ]);

                $vendor->channels()->create([
                    'type' => ChannelType::Central,
                ]);
            });

            $this->auditLogger->record('vendor.registered', $vendor, [
                'shop_code' => $vendor->shop_code,
                'business_type' => $businessType->code,
            ], vendorId: $vendor->id);

            return $vendor;
        });
    }
}
