<?php

namespace App\Modules\BusinessTemplate\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of a business template definition at a given version.
 */
#[Table('business_templates')]
#[Fillable(['business_type_id', 'version', 'configuration'])]
class BusinessTemplateVersion extends Model
{
    /**
     * @return BelongsTo<BusinessType, $this>
     */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'configuration' => 'array',
        ];
    }
}
