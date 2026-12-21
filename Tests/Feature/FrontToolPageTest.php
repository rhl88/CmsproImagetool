<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\ConfigItem;

/**
 * 前台在线图片压缩工具页（极简工具页）回归
 *
 * 覆盖：游客可直接访问、页面结构与文案、静态资源本地自托管、后台默认参数注入。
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

    public function test_前台页面只保留工具本体不输出站点导航与外部资源(): void
    {
        $html = $this->get('/pic-compress')->assertOk()->getContent();

        // 极简工具页：不带站点头部 / 页脚 / FAQ / 相关工具
        $this->assertStringNotContainsString('常见问题', $html);
        $this->assertStringNotContainsString('相关工具', $html);
        $this->assertStringNotContainsString('<footer', $html);
        $this->assertStringNotContainsString('<nav', $html);

        // 静态资源全部本地自托管，不引用外部 CDN
        $this->assertStringContainsString('apps/cmspro.imagetool/css/app.css', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/js/app.js', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/img/favicon.svg', $html);
        $this->assertStringContainsString('apps/cmspro.imagetool/js/vendor', $html);
        $this->assertDoesNotMatchRegularExpression('/<(?:script|link)[^>]+(?:src|href)="https?:\/\/(?!localhost|127\.0\.0\.1)[^"]*(?:cdn|jsdelivr|unpkg|cdnjs|googleapis)/i', $html);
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