<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Enums\Status;
use App\Models\ConfigItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 前台在线图片压缩工具页回归
 *
 * 覆盖：游客可直接访问、顶部站点导航与账号状态、页面结构与文案、静态资源本地自托管、后台默认参数注入。
 */
class FrontToolPageTest extends CmsproImagetoolTestCase
{
    public function test_默认路径前缀下游客可直接访问前台工具页(): void
    {
        $response = $this->get('/pic-compress');

        $response->assertOk()
            ->assertSee('lang="zh-CN"', false)
            ->assertSee('在线图片压缩')
            ->assertSee('选择图片，或将其拖放到此处')
            ->assertSee('按比例缩放')
            ->assertSee('自定义尺寸')
            ->assertSee('开始压缩')
            ->assertSee('清除全部')
            ->assertSee('下载全部')
            ->assertSee('使用说明');
    }

    public function test_前台页面保留工具本体与顶部站点栏且不输出页脚与常见问题(): void
    {
        $html = $this->get('/pic-compress')->assertOk()->getContent();

        // 顶部站点栏：主站导航 + 前台账号登录/注册入口
        $this->assertStringContainsString('data-it-sitebar', $html);
        $this->assertStringContainsString('aria-label="主站导航"', $html);
        $this->assertStringContainsString('class="it-sitebar-login"', $html);
        $this->assertStringContainsString('class="it-sitebar-register"', $html);
        $this->assertStringContainsString('<nav', $html);
        // 不加载页脚 / FAQ / 相关工具
        $this->assertStringNotContainsString('常见问题', $html);
        $this->assertStringNotContainsString('相关工具', $html);
        $this->assertStringNotContainsString('<footer', $html);

        // 静态资源全部本地自托管，不引用外部 CDN
        $this->assertStringContainsString('apps/cmspro.imagetool/css/app.css', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/js/app.js', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/img/favicon.svg', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/js/vendor', $html);
        $this->assertStringContainsString('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css', $html);
        $this->assertDoesNotMatchRegularExpression('/<(?:script|link)[^>]+(?:src|href)="https?:\/\/(?!localhost|127\.0\.0\.1)[^"]*(?:cdn|jsdelivr|unpkg|cdnjs|googleapis)/i', $html);
    }

    public function test_游客在顶部站点栏看到登录与注册入口(): void
    {
        $this->get('/pic-compress')
            ->assertOk()
            ->assertSee('data-it-sitebar', false)
            ->assertSee('主站首页')
            ->assertSee('href="/user/login?redirect=%2Fpic-compress"', false)
            ->assertSee('href="/user/register?redirect=%2Fpic-compress"', false)
            ->assertSee('class="it-sitebar-login"', false)
            ->assertSee('class="it-sitebar-register"', false)
            ->assertDontSee('class="it-sitebar-user"', false)
            ->assertDontSee('class="it-sitebar-panel"', false);
    }

    public function test_登录后顶部站点栏展示主站菜单与账号状态(): void
    {
        DB::table('admin_menus')->insert([
            [
                'name' => '首页',
                'parent_id' => 0,
                'type' => 2,
                'path' => '/',
                'sort' => 0,
                'terminal_type' => 'home',
                'app_id' => 'cmspro.imagetool',
                'status' => 1,
                'visible' => 1,
            ],
            [
                'name' => '图片压缩',
                'parent_id' => 0,
                'type' => 2,
                'path' => '/pic-compress',
                'sort' => 1,
                'terminal_type' => 'home',
                'app_id' => 'cmspro.imagetool',
                'status' => 1,
                'visible' => 1,
            ],
        ]);

        $user = User::create([
            'username' => 'imagetool_user',
            'nickname' => '压缩测试用户',
            'email' => 'imagetool_user@example.com',
            'password' => bcrypt('password'),
            'status' => Status::ENABLED,
        ]);
        $this->actingAs($user, 'web');

        $this->get('/pic-compress')
            ->assertOk()
            ->assertSee('data-it-sitebar', false)
            ->assertSee('href="/"', false)
            ->assertSeeText('首页')
            ->assertSeeText('图片压缩')
            ->assertSee('class="it-sitebar-link is-active"', false)
            ->assertSee('data-it-sitebar-user', false)
            ->assertSeeText('压缩测试用户')
            ->assertSee('<span class="it-sitebar-panel-role">会员</span>', false)
            ->assertSee('data-it-sitebar-logout', false)
            ->assertSee('data-logout-url="/api/user/logout"', false)
            ->assertDontSee('class="it-sitebar-login"', false)
            ->assertDontSee('class="it-sitebar-register"', false);
    }

    public function test_页面注入默认参数与本地编码器路径(): void
    {
        $html = $this->get('/pic-compress')->assertOk()->getContent();

        $this->assertStringContainsString('window.IMAGETOOL_CONFIG = ', $html);
        $this->assertStringContainsString('"format":"jpeg"', $html);
        $this->assertStringContainsString('"quality":75', $html);
        $this->assertStringContainsString('"resizeEnabled":false', $html);
        $this->assertStringContainsString('"resizeMode":"scale"', $html);
        $this->assertStringContainsString('"scale":100', $html);
        $this->assertStringContainsString('window.IMAGETOOL_ASSET_BASE = ', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/js/vendor', $html);

        // 尺寸开关默认关闭时面板带 hidden 属性
        $this->assertMatchesRegularExpression('/id="resize-panel"[^>]*\bhidden\b/', $html);
        // 默认格式 JPG 处于选中态
        $this->assertMatchesRegularExpression('/value="jpeg"[^>]*aria-checked="true"|aria-checked="true"[^>]*value="jpeg"/', $html);
    }

    public function test_后台保存的默认参数会注入到前台页面(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', array_merge($this->baseCompressPayload(), [
            'front_format' => 'webp',
            'front_quality' => 88,
            'front_resize_enabled' => '1',
            'front_resize_mode' => 'custom',
            'front_scale' => 60,
            'front_width' => 800,
            'front_height' => 600,
            'access_mode' => 'path',
            'access_path' => 'pic-compress',
        ]))->assertOk()->assertJsonPath('code', 0);

        $html = $this->get('/pic-compress')->assertOk()->getContent();

        $this->assertStringContainsString('"format":"webp"', $html);
        $this->assertStringContainsString('"quality":88', $html);
        $this->assertStringContainsString('"resizeEnabled":true', $html);
        $this->assertStringContainsString('"resizeMode":"custom"', $html);
        $this->assertStringContainsString('"scale":60', $html);
        $this->assertStringContainsString('"width":"800"', $html);
        $this->assertStringContainsString('"height":"600"', $html);
        $this->assertStringContainsString('value="800"', $html);
        $this->assertStringContainsString('value="600"', $html);
        // 尺寸开关已开启：面板不再带 hidden
        $this->assertDoesNotMatchRegularExpression('/id="resize-panel"[^>]*\bhidden\b/', $html);
        $this->assertMatchesRegularExpression('/value="webp"[^>]*aria-checked="true"|aria-checked="true"[^>]*value="webp"/', $html);
    }

    public function test_非法默认格式回退为jpeg(): void
    {
        ConfigItem::where('code', 'app_cmspro_imagetool_front_format')->update(['value' => 'bmp']);

        $html = $this->get('/pic-compress')->assertOk()->getContent();

        $this->assertStringContainsString('"format":"jpeg"', $html);
    }

    public function test_默认宽高为0时按留空处理(): void
    {
        ConfigItem::where('code', 'app_cmspro_imagetool_front_width')->update(['value' => '0']);
        ConfigItem::where('code', 'app_cmspro_imagetool_front_height')->update(['value' => '']);

        $html = $this->get('/pic-compress')->assertOk()->getContent();

        $this->assertStringContainsString('"width":""', $html);
        $this->assertStringContainsString('"height":""', $html);
    }

    public function test_访问设置页不受影响仍可打开(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/imagetool/settings')->assertOk()
            ->assertSee('前台工具')
            ->assertSee('访问设置');
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseCompressPayload(): array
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