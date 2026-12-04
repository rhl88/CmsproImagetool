<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;

/**
 * 强制 JSON 响应回归
 *
 * 常见问题第 1 章：前端原生 $.ajax 不带 Accept: application/json 时，
 * validate() 失败会走 302 重定向，前端拿不到字段级错误。
 * 这里刻意用普通 put()/post()（不带 JSON 头）验证中间件已生效。
 */
class JsonResponseTest extends CmsproImagetoolTestCase
{
    public function test_普通表单请求校验失败返回422_json而不是302(): void
    {
        $this->actingAdmin();

        $response = $this->put('/admin/cmspro/imagetool/api/settings', [
            'min_size_kb' => '',
            'quality' => 999,
            'max_pixels' => 4000,
            'max_scan_items' => 300,
            'scan_scope' => 'auto',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString(
            'application/json',
            (string) $response->headers->get('Content-Type')
        );

        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body, '校验失败响应必须是可解析的 JSON');
        $this->assertSame(40201, $body['code'] ?? null);
        $this->assertArrayHasKey('quality', $body['data'] ?? []);
    }

    public function test_普通表单请求扫描接口返回json(): void
    {
        $this->actingAdmin();

        $response = $this->post('/admin/cmspro/imagetool/api/scan', []);

        // 无候选属于业务错误，但必须是 200 + JSON，而不是重定向
        $response->assertOk();
        $this->assertStringContainsString(
            'application/json',
            (string) $response->headers->get('Content-Type')
        );

        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertSame(42201, $body['code'] ?? null);
    }

    public function test_任务列表按per_page分页并返回layui结构(): void
    {
        $this->actingAdmin();

        $response = $this->getJson('/admin/cmspro/imagetool/api/tasks?page=1&per_page=15');

        $response->assertOk()->assertJsonPath('code', 0);
        $body = json_decode((string) $response->getContent(), true);
        $this->assertArrayHasKey('count', $body);
        $this->assertArrayHasKey('data', $body);
        $this->assertSame(0, $body['count']);
        $this->assertSame([], $body['data']);
    }
}
