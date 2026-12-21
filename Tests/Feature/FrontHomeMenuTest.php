<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Enums\Status;
use App\Models\AdminMenu;

/**
 * 前台导航菜单（manifest home_menus）声明与访问设置联动回归
 */
class FrontHomeMenuTest extends CmsproImagetoolTestCase
{
    public function test_manifest声明前台导航菜单且字段完整(): void
    {
        $manifest = $this->readManifest();
        $menus = $manifest['home_menus'] ?? [];

        $this->assertNotEmpty($menus, 'manifest 应声明 home_menus');

        foreach ($menus as $menu) {
            // 框架 createMenuRecord / upsertMenuByCode 无条件读取 title，缺 title 会在安装时报错
            $this->assertArrayHasKey('title', $menu);
            $this->assertNotEmpty($menu['title']);
            $this->assertNotEmpty($menu['path'] ?? '');
            $this->assertNotEmpty($menu['code'] ?? '');
            $this->assertIsInt($menu['order'] ?? null);
        }

        // 默认入口与默认访问前缀保持一致
        $this->assertSame('图片压缩', $menus[0]['title']);
        $this->assertSame('imagetool_home', $menus[0]['code']);
        $this->assertSame('/pic-compress', $menus[0]['path']);
    }

    public function test_框架安装同步会把manifest前台菜单写入菜单表(): void
    {
        $manifest = $this->readManifest();
        $service = app(\App\Services\AppInstallerService::class);
        $method = new \ReflectionMethod($service, 'syncMenusByTerminal');
        $method->setAccessible(true);

        // 模拟框架安装 / 升级时同步 home 终端菜单
        $result = $method->invoke(
            $service,
            'cmspro.imagetool',
            $manifest['home_menus'],
            'home',
            Status::ENABLED,
            null
        );

        $this->assertNotEmpty($result['added']);

        $menu = AdminMenu::where('app_id', 'cmspro.imagetool')->where('terminal_type', 'home')->first();
        $this->assertNotNull($menu);
        $this->assertSame('图片压缩', $menu->name);
        $this->assertSame('/pic-compress', $menu->path);
        $this->assertSame('imagetool_home', $menu->code);
        $this->assertSame(60, (int) $menu->sort);
        $this->assertSame(0, (int) $menu->parent_id);
        $this->assertSame(1, (int) $menu->visible);
        $this->assertSame(Status::ENABLED, $menu->status);
    }

    public function test_已注册的前台菜单经menu_path解析为站点路径(): void
    {
        $menu = $this->createHomeMenu('/pic-compress');

        $this->assertSame('/pic-compress', menu_path($menu->path, $menu));
    }

    public function test_修改路径前缀后同步前台菜单链接(): void
    {
        $this->actingAdmin();
        $menu = $this->createHomeMenu('/pic-compress');

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'path',
            'access_path' => '/img-tool/',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('/img-tool', $menu->fresh()->path);
    }

    public function test_切换根路径模式后菜单链接变为根路径(): void
    {
        $this->actingAdmin();
        $menu = $this->createHomeMenu('/pic-compress');

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'root',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('/', $menu->fresh()->path);
    }

    public function test_子域名模式保留路径前缀形态(): void
    {
        $this->actingAdmin();
        $menu = $this->createHomeMenu('/pic-compress');

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'domain',
            'access_path' => 'img-tool',
            'access_domain' => 'pic.example.com',
        ]))->assertOk()->assertJsonPath('code', 0);

        // 子域名模式链接由 menu_path() 按 access_mode 自动改写为绑定域名 URL，菜单记录保留路径前缀形态
        $this->assertSame('/img-tool', $menu->fresh()->path);
    }

    public function test_未提交访问设置时不改动菜单链接(): void
    {
        $this->actingAdmin();
        $menu = $this->createHomeMenu('/custom-link');

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'front_format' => 'webp',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('/custom-link', $menu->fresh()->path);
    }

    public function test_只提交路径前缀也同步菜单链接(): void
    {
        $this->actingAdmin();
        $menu = $this->createHomeMenu('/pic-compress');

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_path' => 'pic-online',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('/pic-online', $menu->fresh()->path);
    }

    public function test_菜单尚未注册时保存访问设置不受影响(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->basePayload(), [
            'access_mode' => 'path',
            'access_path' => 'img-tool',
        ]))->assertOk()->assertJsonPath('code', 0);

        $this->assertSame(0, AdminMenu::where('app_id', 'cmspro.imagetool')->where('terminal_type', 'home')->count());
    }

    // ──────────────────────────────────────────────────────────────
    // 辅助
    // ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    protected function readManifest(): array
    {
        $path = base_path('app/Apps/CmsproImagetool/manifest.json');
        $manifest = json_decode((string) file_get_contents($path), true);

        return is_array($manifest) ? $manifest : [];
    }

    protected function createHomeMenu(string $path): AdminMenu
    {
        return AdminMenu::create([
            'parent_id' => 0,
            'name' => '图片压缩',
            'icon' => '',
            'path' => $path,
            'code' => 'imagetool_home',
            'type' => 2,
            'visible' => 1,
            'sort' => 60,
            'status' => Status::ENABLED,
            'terminal_type' => 'home',
            'app_id' => 'cmspro.imagetool',
        ]);
    }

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
}