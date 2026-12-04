<?php

namespace App\Apps\CmsproImagetool\Tests;

use App\Apps\CmsproImagetool\Install;
use App\Apps\CmsproImagetool\ServiceProvider;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\ConfigGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 图片压缩应用 · 测试基类
 *
 * 说明：
 * 1. 应用迁移经 Install::install() 幂等建表并写入 migrations 表；
 * 2. 应用 ServiceProvider 只对已安装应用自动注册，测试环境需手动注册以加载路由；
 * 3. 测试环境不执行框架的 manifest 安装同步，需手动预置 config_groups，
 *    否则 SettingController::resolveConfigGroupMap() 解析不到分组 ID。
 */
abstract class CmsproImagetoolTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new Install())->install();
        $this->seedAppConfigGroups();
        $this->registerAppProvider();
    }

    /**
     * 预置 manifest 声明的配置分组（测试环境框架不执行安装同步）
     */
    protected function seedAppConfigGroups(): void
    {
        $manifestPath = base_path('app/Apps/CmsproImagetool/manifest.json');

        if (! is_file($manifestPath)) {
            return;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $appId = $manifest['id'] ?? 'cmspro.imagetool';
        $prefix = 'app_'.str_replace('.', '_', $appId).'_';

        foreach ($manifest['config_groups'] ?? [] as $group) {
            ConfigGroup::firstOrCreate(
                ['code' => $prefix.($group['name'] ?? '')],
                [
                    'name' => $group['title'] ?? ($group['name'] ?? ''),
                    'app_id' => $appId,
                    'sort' => 0,
                    'status' => 1,
                ]
            );
        }
    }

    /**
     * 手动注册应用 ServiceProvider
     */
    protected function registerAppProvider(): void
    {
        $provider = $this->app->register(ServiceProvider::class);

        if ($provider && method_exists($provider, 'boot')) {
            $this->app->call([$provider, 'boot']);
        }
    }

    /**
     * 构造并登录一个超管管理员
     */
    protected function actingAdmin(bool $login = true): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'admin_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        $role = AdminRole::firstOrCreate(
            ['code' => 'super_admin'],
            [
                'name' => '超级管理员',
                'description' => '系统内置超级管理员',
                'parent_id' => 0,
                'sort' => 0,
                'status' => 1,
            ]
        );
        $admin->roles()->attach($role->id);

        if ($login) {
            $this->actingAs($admin, 'admin');
        }

        return $admin;
    }
}
