<?php

namespace App\Modules\BusinessTemplate\Models;

use App\Modules\Vendor\Models\Vendor;
use Database\Factories\BusinessTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'current_version', 'is_active'])]
#[UseFactory(BusinessTypeFactory::class)]
class BusinessType extends Model
{
    /** @use HasFactory<BusinessTypeFactory> */
    use HasFactory;

    /**
     * @return HasMany<BusinessTemplateVersion, $this>
     */
    public function templateVersions(): HasMany
    {
        return $this->hasMany(BusinessTemplateVersion::class);
    }

    /**
     * @return HasMany<Vendor, $this>
     */
    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
