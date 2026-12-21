<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\ServiceProvider;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 前台访问模式路由注册回归（access_mode：path / domain / root）
 *
 * ServiceProvider::registerHomeRoutes() 在应用启动时按数据库配置决定注册方式：
 * - path：Route::prefix(access_path)
 * - domain：Route::domain(access_domain)，多个域名逗号分隔
 * - root：直接挂在站点根路径 /
 * 测试中先改写配置项，再清空路由集合重新执行 registerHomeRoutes()，最后用请求匹配校验注册结果。
 */
class FrontAccessModeTest extends CmsproImagetoolTestCase
{
    private const CONTROLLER_ACTION = 'App\Apps\CmsproImagetool\Controllers\Home\ToolController@index';

    public function test_路径前缀模式按配置的前缀注册路由(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'path',
            'access_path' => 'compress-img',
        ]);

        $route = $this->matchRequest('http://localhost/compress-img');
        $this->assertSame('compress-img', $route->uri());
        $this->assertSame('cmspro.imagetool.home.index', $route->getName());
        $this->assertSame(self::CONTROLLER_ACTION, $route->getActionName());
        $this->assertContains('web', $route->gatherMiddleware());
        $this->assertNotContains('auth:admin', $route->gatherMiddleware());

        // 原默认前缀不再匹配
        $this->assertNotMatchable('http://localhost/pic-compress');
    }

    public function test_路径前缀首尾斜杠会被归一化(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'path',
            'access_path' => '/compress-img/',
        ]);

        $route = $this->matchRequest('http://localhost/compress-img');
        $this->assertSame('compress-img', $route->uri());
    }

    public function test_路径前缀为空时回退默认前缀(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'path',
            'access_path' => '',
        ]);

        $routes = app('router')->getRoutes()->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertSame('pic-compress', $routes[0]->uri());
    }

    public function test_子域名模式按多个域名分别注册根路径路由(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'domain',
            'access_domain' => 'pic.example.com, img.example.com',
        ]);

        $routes = app('router')->getRoutes()->getRoutes();
        $this->assertCount(2, $routes);

        $first = $this->matchRequest('http://pic.example.com/');
        $this->assertStringContainsString('pic.example.com', (string) $first->getDomain());
        $this->assertSame(self::CONTROLLER_ACTION, $first->getActionName());

        $second = $this->matchRequest('http://img.example.com/');
        $this->assertStringContainsString('img.example.com', (string) $second->getDomain());

        // 未绑定的域名与主域名都不命中
        $this->assertNotMatchable('http://other.example.com/');
        $this->assertNotMatchable('http://localhost/');
    }

    public function test_子域名模式未填域名时不注册路由(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'domain',
            'access_domain' => '',
        ]);

        $this->assertCount(0, app('router')->getRoutes()->getRoutes());
    }

    public function test_根路径模式注册在站点根路径(): void
    {
        $this->registerHomeRoutesFor([
            'access_mode' => 'root',
        ]);

        $route = $this->matchRequest('http://localhost/');
        $this->assertSame('/', $route->uri());
        $this->assertSame('cmspro.imagetool.home.index', $route->getName());
        $this->assertSame(self::CONTROLLER_ACTION, $route->getActionName());
        $this->assertNull($route->getDomain());

        $this->assertNotMatchable('http://localhost/pic-compress');
    }

    // ──────────────────────────────────────────────────────────────
    // 辅助
    // ──────────────────────────────────────────────────────────────

    /**
     * 改写访问配置后，仅重新执行 ServiceProvider::registerHomeRoutes()
     *
     * @param  array<string, string>  $configs
     */
    protected function registerHomeRoutesFor(array $configs): void
    {
        foreach ($configs as $key => $value) {
            $updated = ConfigItem::where('code', 'app_cmspro_imagetool_'.$key)->update(['value' => (string) $value]);
            $this->assertSame(1, $updated, '配置项不存在：'.$key);
        }

        // 清空路由集合，避免默认注册的 /pic-compress 残留干扰断言
        app('router')->setRoutes(new RouteCollection());

        $provider = new ServiceProvider($this->app);
        $method = new ReflectionMethod($provider, 'registerHomeRoutes');
        $method->setAccessible(true);
        $method->invoke($provider);
    }

    protected function matchRequest(string $url): \Illuminate\Routing\Route
    {
        $request = Request::create($url, 'GET');

        return app('router')->getRoutes()->match($request);
    }

    protected function assertNotMatchable(string $url): void
    {
        try {
            $this->matchRequest($url);
            $this->fail('预期不匹配，但实际命中：'.$url);
        } catch (NotFoundHttpException $e) {
            $this->addToAssertionCount(1);
        } catch (\Throwable $e) {
            if (str_contains(class_basename($e), 'NotFound')) {
                $this->addToAssertionCount(1);

                return;
            }

            throw $e;
        }
    }
}