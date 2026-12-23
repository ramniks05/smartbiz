<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    public function __construct(
        private TenantContext $tenantContext,
        private AuthFactory $auth,
        private Request $request,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(string $action, ?Model $subject = null, array $metadata = [], ?Model $actor = null, ?int $vendorId = null): AuditLog
    {
        $actor ??= $this->auth->guard()->user();

        return AuditLog::create([
            'vendor_id' => $vendorId ?? $this->tenantContext->id() ?? $subject?->getAttribute('vendor_id'),
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata,
            'ip_address' => $this->request->ip(),
            'created_at' => now(),
        ]);
    }
}
