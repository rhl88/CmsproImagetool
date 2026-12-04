<?php

namespace App\Apps\CmsproImagetool\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 应用级权限校验中间件
 *
 * 为什么应用自建而不用框架的 permission 别名：
 * 1. 框架 `CheckPermission`（别名 permission）只对 `api/admin/` 前缀的 URI
 *    推导权限码，本应用路由前缀是 `admin/cmspro/imagetool`，推导结果为 null，
 *    挂上去也不校验；
 * 2. 框架未注册 Gate，`can:xxx` 中间件不可用。
 *
 * 因此走 `AdminUser::hasPermission()`：超管直接放行，其余按角色权限判断。
 * 用法：`->middleware(EnsureAppPermission::class.':cmspro.imagetool.scan')`
 */
class EnsureAppPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user('admin');

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['code' => 40003, 'message' => '登录已过期，请重新登录', 'data' => null], 401)
                : redirect()->guest(url('/admin/login'));
        }

        if (! $user->hasPermission($permission)) {
            // 直接返回响应而不 abort()：框架 debug 模式会把 HttpException 渲染成 500 调试页
            if ($request->expectsJson()) {
                return response()->json(['code' => 40101, 'message' => '无访问权限', 'data' => null], 403);
            }

            return response(
                '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
                .'<title>无访问权限</title></head>'
                .'<body style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;'
                .'padding:40px;color:#5f5f5f;background:whitesmoke;">'
                .'<div style="max-width:520px;margin:60px auto;background:#fff;border:1px solid #e6e6e6;'
                .'border-radius:6px;padding:24px 28px;">'
                .'<h2 style="margin:0 0 12px;font-size:18px;color:#ff5722;">无访问权限</h2>'
                .'<p style="margin:0;line-height:24px;font-size:14px;">'
                .'当前账号没有使用「图片压缩」该功能的权限，请联系管理员为角色授予对应权限。</p>'
                .'</div></body></html>',
                403
            );
        }

        return $next($request);
    }
}
