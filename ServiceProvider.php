<?php

namespace App\Apps\CmsproImagetool;

use App\Models\ConfigItem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    private const APP_PATH = 'app/Apps/CmsproImagetool';

    private const CONFIG_PREFIX = 'app_cmspro_imagetool_';

    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path(self::APP_PATH.'/Config/imagetool.php'),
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
            ->group(base_path(self::APP_PATH.'/Routes/admin.php'));

        $this->registerHomeRoutes();
    }

    /**
     * 按访问模式注册前台路由（access_mode：path 路径前缀 / domain 域名绑定 / root 根路径）
     *
     * - path（默认）：Route::prefix({access_path})，如 /pic-compress
     * - domain：Route::domain({access_domain})，支持逗号分隔多域名，子域名根路径直达
     * - root：直接注册在站点根路径 /，仅当根路径未被其他应用占用时才允许在后台切换
     */
    protected function registerHomeRoutes(): void
    {
        $accessMode = $this->getConfigValue('access_mode', 'path');

        if ($accessMode === 'domain') {
            $domainConfig = $this->getConfigValue('access_domain', '');
            if ($domainConfig === '') {
                // 选了域名绑定却未填域名：不注册前台路由，避免污染主域名
                return;
            }

            $domains = array_filter(array_map('trim', explode(',', $domainConfig)));
            foreach ($domains as $domain) {
                Route::domain($domain)
                    ->middleware(['web'])
                    ->name('cmspro.imagetool.home.')
                    ->group(base_path(self::APP_PATH.'/Routes/home.php'));
            }

            return;
        }

        if ($accessMode === 'root') {
            Route::middleware(['web'])
                ->name('cmspro.imagetool.home.')
                ->group(base_path(self::APP_PATH.'/Routes/home.php'));

            return;
        }

        $path = trim($this->getConfigValue('access_path', 'pic-compress'), '/');
        if ($path === '') {
            return;
        }

        Route::prefix($path)
            ->middleware(['web'])
            ->name('cmspro.imagetool.home.')
            ->group(base_path(self::APP_PATH.'/Routes/home.php'));
    }

    /**
     * 读取应用配置项（路由注册阶段专用）
     *
     * 路由注册发生在请求早期，不能依赖带缓存的配置读取，且必须读实时值，
     * 这样后台修改访问方式 / 路径前缀后刷新页面立即生效。
     */
    protected function getConfigValue(string $name, string $default = ''): string
    {
        try {
            $value = ConfigItem::where('code', self::CONFIG_PREFIX.$name)->value('value');

            return ($value === null || $value === '') ? $default : (string) $value;
        } catch (\Throwable $e) {
            // 安装前 config_items 表可能不存在，静默降级到默认值
            return $default;
        }
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path(self::APP_PATH.'/Views'),
            'cmspro.imagetool'
        );
    }
}