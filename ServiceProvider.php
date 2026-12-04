<?php

namespace App\Apps\CmsproImagetool;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path('app/Apps/CmsproImagetool/Config/imagetool.php'),
            'apps.cmspro.imagetool'
        );
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
    }

    protected function registerRoutes(): void
    {
        Route::prefix('admin/cmspro/imagetool')
            ->namespace('App\Apps\CmsproImagetool\Controllers')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproImagetool/Routes/admin.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproImagetool/Views'),
            'cmspro.imagetool'
        );
    }
}
