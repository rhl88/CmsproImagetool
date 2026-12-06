<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\ConfigItem;

/**
 * 后台接口测试
 *
 * 覆盖鉴权、参数校验与设置落库三件事：这三类问题一旦漏掉，
 * 表现是「页面能打开但保存不生效」或「未登录也能跑压缩」，排查成本极高。
 */
class TaskControllerTest extends CmsproImagetoolTestCase
{
    public function test_未登录访问诊断接口被拦截(): void
    {
        $this->getJson('/admin/cmspro/imagetool/api/env')->assertUnauthorized();
    }

    public function test_未登录访问设置页被重定向(): void
    {
        $this->get('/admin/cmspro/imagetool/settings')->assertRedirect();
    }

    public function test_诊断接口返回环境与家底(): void
    {
        $this->actingAdmin();

        $response = $this->getJson('/admin/cmspro/imagetool/api/env');

        $response->assertOk()
            ->assertJson(['code' => 0])
            ->assertJsonPath('data.diagnostics.gd', true)
            ->assertJsonStructure([
                'data' => [
                    'diagnostics' => ['gd', 'webp_encode', 'jpeg', 'png', 'bmp', 'memory_limit'],
                    'defaults' => ['min_size_kb', 'quality', 'delete_original', 'skip_webp', 'scan_scope', 'batch_size'],
                    'stats' => ['image_total', 'image_bytes', 'candidate_total', 'candidate_bytes'],
                ],
            ]);
    }

    public function test_工作台页面可访问(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/imagetool')
            ->assertOk()
            ->assertSee('参数与扫描')
            ->assertSee('运行环境')
            ->assertSee('压缩明细');
    }

    public function test_任务记录页面可访问(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/imagetool/tasks')->assertOk()->assertSee('压缩任务记录');
    }

    public function test_设置页面可访问(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/imagetool/settings')->assertOk()
            ->assertSee('压缩参数')
            ->assertSee('扫描范围');
    }

    public function test_设置保存成功并写入配置项(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', [
            'min_size_kb' => 320,
            'quality' => 75,
            'max_pixels' => 3000,
            'max_scan_items' => 500,
            'scan_scope' => 'all',
            'delete_original' => '0',
            'skip_webp' => '1',
            'keep_exif_orientation' => '1',
        ])->assertOk()->assertJson(['code' => 0]);

        $this->assertSame('320', ConfigItem::where('code', 'app_cmspro_imagetool_min_size_kb')->value('value'));
        $this->assertSame('75', ConfigItem::where('code', 'app_cmspro_imagetool_quality')->value('value'));
        $this->assertSame('500', ConfigItem::where('code', 'app_cmspro_imagetool_max_scan_items')->value('value'));
        $this->assertSame('all', ConfigItem::where('code', 'app_cmspro_imagetool_scan_scope')->value('value'));
    }

    public function test_质量超出范围时校验失败(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', [
            'min_size_kb' => 200,
            'quality' => 101,
            'max_pixels' => 4000,
            'max_scan_items' => 300,
            'scan_scope' => 'auto',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 40201)
            ->assertJsonStructure(['data' => ['quality']]);
    }

    public function test_扫描范围取值非法时校验失败(): void
    {
        $this->actingAdmin();

        $this->putJson('/admin/cmspro/imagetool/api/settings', [
            'min_size_kb' => 200,
            'quality' => 80,
            'max_pixels' => 4000,
            'max_scan_items' => 300,
            'scan_scope' => 'whatever',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 40201)
            ->assertJsonStructure(['data' => ['scan_scope']]);
    }

    public function test_无候选时扫描返回业务错误码(): void
    {
        $this->actingAdmin();

        // 阈值极高，必然扫不到候选，应返回业务错误码而非 500
        $this->postJson('/admin/cmspro/imagetool/api/scan', [
            'min_size_kb' => 999999,
            'quality' => 80,
        ])->assertOk()
            ->assertJsonPath('code', 42201)
            ->assertJsonPath('data', null);
    }
}
