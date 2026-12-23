<?php

namespace App\Providers;

use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\Tenancy\TenantContext;
use App\Modules\WhatsApp\Contracts\WhatsAppSender;
use App\Modules\WhatsApp\Portal\PortalWhatsAppSender;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);

        $this->app->bind(WhatsAppSender::class, PortalWhatsAppSender::class);

        $this->app->singleton(BusinessTemplateRegistry::class, fn (Application $app): BusinessTemplateRegistry => new BusinessTemplateRegistry(
            array_map(fn (string $templateClass) => $app->make($templateClass), config('smartbiz.business_templates')),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
