<?php

namespace App\Apps\CmsproImagetool\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 强制 JSON 响应中间件
 *
 * 背景（常见问题第 1 章）：前端用原生 $.ajax / fetch 调接口时默认不带
 * `Accept: application/json`，Laravel 的 `expectsJson()` 为假，控制器
 * `validate()` 失败抛出的 ValidationException 会被转成 302 重定向，
 * 而不是 422 JSON，前端拿不到字段级错误。
 *
 * 把请求头的 Accept 强制为 application/json 后，校验错误统一返回 422 JSON。
 * 仅挂在 /api 路由分组上，页面路由不受影响。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
