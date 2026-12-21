<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Enums\AppStatus;
use App\Models\AdminUser;
use App\Models\AppModel;
use App\Models\ConfigItem;

/**
 * 后台设置 · 前台工具默认参数与访问设置回归
 */
class SettingAccessSettingsTest extends CmsproImagetoolTestCase
{
    public function test_设置页包含前台工具与访问设置Tab及字段(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/imagetool/settings')->assertOk()
            ->assertSee('压缩参数')
            ->assertSee('执行策略')
            ->assertSee('前台工具')
            ->assertSee('访问设置')
            ->assertSee('默认格式')
            ->assertSee('默认画质')
            ->assertSee('尺寸开关')
            ->assertSee('缩放模式')
            ->assertSee('默认比例')
            ->assertSee('默认宽度')
            ->assertSee('默认高度')
            ->assertSee('访问模式')
            ->assertSee('路径前缀')
            ->assertSee('绑定域名')
            ->assertSee('访问冲突')
            ->assertSee('name="front_resize_enabled"', false)
            ->assertSee('name="access_mode"', false);
    }

    public function test_保存前台默认参数与访问设置并写入配置项(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'front_format' => 'webp animated',
            'front_quality' => 82,
            'front_resize_enabled' => '1',
            'front_resize_mode' => 'custom',
            'front_scale' => 150,
            'front_width' => 1920,
            'front_height' => 1080,
            'access_mode' => 'path',
            'access_path' => '/pic-tool/',
            'access_domain' => '',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('webp animated', $this->configValue('front_format'));
        $this->assertSame('82', $this->configValue('front_quality'));
        $this->assertSame('1', $this->configValue('front_resize_enabled'));
        $this->assertSame('custom', $this->configValue('front_resize_mode'));
        $this->assertSame('150', $this->configValue('front_scale'));
        $this->assertSame('1920', $this->configValue('front_width'));
        $this->assertSame('1080', $this->configValue('front_height'));
        $this->assertSame('path', $this->configValue('access_mode'));
        $this->assertSame('pic-tool', $this->configValue('access_path'));

        // 读取接口返回最新值
        $this->getJson('/admin/cmspro/imagetool/api/settings')->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.configs.front_format', 'webp animated')
            ->assertJsonPath('data.configs.front_quality', '82')
            ->assertJsonPath('data.configs.front_resize_enabled', '1')
            ->assertJsonPath('data.configs.access_path', 'pic-tool')
            ->assertJsonPath('data.root_conflict', []);
    }

    public function test_默认宽高留空保存为空串(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'front_resize_enabled' => '0',
            'front_width' => '',
            'front_height' => '',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('0', $this->configValue('front_resize_enabled'));
        $this->assertSame('', $this->configValue('front_width'));
        $this->assertSame('', $this->configValue('front_height'));
    }

    public function test_前台默认参数取值非法时校验失败(): void
    {
        $this->actingAdmin();

        $cases = [
            ['front_format' => 'bmp'],
            ['front_format' => 'webp2'],
            ['front_quality' => 49],
            ['front_quality' => 101],
            ['front_resize_mode' => 'stretch'],
            ['front_scale' => 0],
            ['front_scale' => 501],
            ['front_width' => 10000],
            ['front_height' => -1],
            ['access_mode' => 'subdomain'],
        ];

        foreach ($cases as $override) {
            $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), $override))
                ->assertStatus(422);
        }
    }

    public function test_路径前缀格式非法或为空时校验失败(): void
    {
        $this->actingAdmin();

        foreach (['a b', '中文前缀', '-abc', '_abc', str_repeat('a', 51)] as $badPath) {
            $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
                'access_mode' => 'path',
                'access_path' => $badPath,
            ]))->assertStatus(422);
        }

        // 路径模式但前缀为空
        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'path',
            'access_path' => '',
        ]))->assertStatus(422)->assertJsonPath('data.access_path.0', '访问模式为路径前缀时必须填写路径前缀');
    }

    public function test_子域名模式必须填写合法域名并归一化保存(): void
    {
        $this->actingAdmin();

        // 未填域名
        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'domain',
            'access_domain' => '',
        ]))->assertStatus(422)->assertJsonPath('data.access_domain.0', '访问模式为子域名绑定时必须填写绑定域名');

        // 非法域名
        foreach (['not a domain', 'http://pic.example.com', 'pic_example.com', 'pic.example.com/path'] as $badDomain) {
            $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
                'access_mode' => 'domain',
                'access_domain' => $badDomain,
            ]))->assertStatus(422)->assertJsonPath('data.access_domain.0', '绑定域名格式不正确，请填写完整域名（如 pic.example.com），多个域名用英文逗号分隔');
        }

        // 合法多域名：转小写、去重、英文逗号连接
        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'domain',
            'access_domain' => 'PIC.Example.com, pic.example.com，img.example.com',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('domain', $this->configValue('access_mode'));
        $this->assertSame('pic.example.com,img.example.com', $this->configValue('access_domain'));
    }

    public function test_根路径被其他应用占用时保存返回业务错误且不落库(): void
    {
        $this->actingAdmin();
        $this->createApp('cmsprohome', 'CMSPRO官网', ['home_routes' => ['/' => '首页']]);

        $response = $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'root',
        ]))->assertOk();

        $response->assertJsonPath('code', 40002);
        $this->assertStringContainsString('CMSPRO官网', (string) $response->json('message'));
        $response->assertJsonPath('data.conflicts.0.app_id', 'cmsprohome');
        $response->assertJsonPath('data.conflicts.0.path', '/');

        // 未写入根路径模式
        $this->assertSame('path', $this->configValue('access_mode'));
    }

    public function test_其他应用显式使用路径前缀时不占用根路径(): void
    {
        $this->actingAdmin();
        $this->createApp('cmsprohome', 'CMSPRO官网', ['home_routes' => ['/' => '首页']]);
        ConfigItem::create([
            'group_id' => 0,
            'name' => '访问模式',
            'code' => 'app_cmsprohome_access_mode',
            'value' => 'path',
            'type' => 'select',
            'status' => 1,
        ]);

        // 无冲突
        $this->getJson('/admin/cmspro/imagetool/api/settings')->assertOk()
            ->assertJsonPath('data.root_conflict', []);

        // 可切换为根路径
        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'root',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('root', $this->configValue('access_mode'));
    }

    public function test_未启用或未声明根路由的应用不构成冲突(): void
    {
        $this->actingAdmin();
        // 已禁用应用
        $this->createApp('disabledapp', '已停用应用', ['home_routes' => ['/' => '首页']], AppStatus::DISABLED);
        // 无 home_routes 的启用应用
        $this->createApp('singleapp', '单页应用', []);

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'root',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('root', $this->configValue('access_mode'));
    }

    public function test_无设置权限的用户不能读取或保存设置(): void
    {
        $admin = AdminUser::create([
            'username' => 'plain_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '普通管理员',
            'status' => 1,
        ]);
        $this->actingAs($admin, 'admin');

        $this->getJson('/admin/cmspro/imagetool/api/settings')->assertForbidden();
        $this->putJson('/admin/cmspro/imagetool/api/settings', $this->basePayload())->assertForbidden();
    }

    // ──────────────────────────────────────────────────────────────
    // 辅助
    // ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    protected function basePayload(): array
    {
        return [
            'min_size_kb' => 200,
            'quality' => 80,
            'max_pixels' => 4000,
            'max_scan_items' => 300,
            'scan_scope' => 'auto',
            'delete_original' => '0',
            'skip_webp' => '1',
            'keep_exif_orientation' => '1',
        ];
    }

    protected function configValue(string $key): ?string
    {
        $value = ConfigItem::where('code', 'app_cmspro_imagetool_'.$key)->value('value');

        return $value === null ? null : (string) $value;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    protected function createApp(string $appId, string $name, array $manifest, AppStatus $status = AppStatus::ENABLED): AppModel
    {
        return AppModel::create([
            'app_id' => $appId,
            'name' => $name,
            'description' => '测试应用',
            'version' => '1.0.0',
            'author' => 'CmsPro',
            'icon' => '',
            'path' => 'app/Apps/'.str_replace('.', '', $appId),
            'status' => $status,
            'is_system' => false,
            'manifest' => $manifest,
        ]);
    }
}