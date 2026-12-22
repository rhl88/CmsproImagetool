<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Models\AdminMenu;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 前台公开页顶部站点栏数据：
 * 左侧读取系统「菜单管理」home 终端的一级导航菜单，右侧提供前台账号登录、注册与登录后信息。
 */
class PublicSiteHeaderService
{
    /**
     * @return array{
     *     menus: array<int, array{name: string, path: string, url: string, active: bool}>,
     *     account: array<string, mixed>,
     *     home_url: string
     * }
     */
    public function build(Request $request, ?User $user = null): array
    {
        return [
            'menus' => $this->siteMenus($request),
            'account' => $this->account($request, $user),
            'home_url' => main_url('/'),
        ];
    }

    /**
     * 主站导航：仅展示菜单管理 home 终端、已启用可见、带跳转路径的一级菜单。
     *
     * @return array<int, array{name: string, path: string, url: string, active: bool}>
     */
    protected function siteMenus(Request $request): array
    {
        $currentPath = trim($request->path(), '/');
        $menus = [];

        try {
            $rows = AdminMenu::query()
                ->where('status', 1)
                ->where('visible', 1)
                ->where('terminal_type', 'home')
                ->where('parent_id', 0)
                ->orderBy('sort', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'path']);

            foreach ($rows as $row) {
                $name = trim((string) $row->name);
                $rawPath = trim((string) $row->path);
                if ($name === '' || $rawPath === '') {
                    continue;
                }
                $url = $this->resolveMenuUrl($rawPath);
                if ($url === '') {
                    continue;
                }
                $menus[] = [
                    'name' => $name,
                    'path' => $rawPath,
                    'url' => $url,
                    'active' => $this->isActiveMenu($rawPath, $currentPath),
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $menus;
    }

    /**
     * @return array<string, mixed>
     */
    protected function account(Request $request, ?User $user): array
    {
        $redirect = $request->getRequestUri() ?: '/';
        $redirectQuery = '?redirect=' . rawurlencode($redirect);
        $isLoggedIn = $user !== null;

        $account = [
            'logged_in' => $isLoggedIn,
            'id' => 0,
            'name' => '',
            'initial' => '',
            'avatar' => '',
            'role' => '',
            'login_url' => main_url('user/login') . $redirectQuery,
            'register_url' => main_url('user/register') . $redirectQuery,
            'account_url' => main_url('user/'),
            'logout_url' => main_url('api/user/logout'),
        ];

        if (! $isLoggedIn) {
            return $account;
        }

        $name = trim((string) (($user->nickname ?? '') ?: ($user->username ?? '')));
        if ($name === '') {
            $name = '用户';
        }

        $avatar = trim((string) ($user->avatar ?? ''));
        if ($avatar !== '' && ! preg_match('#^(?:https?:)?//#i', $avatar)) {
            $avatar = asset(ltrim($avatar, '/'));
        }

        $account['id'] = (int) $user->id;
        $account['name'] = $name;
        $account['initial'] = mb_substr($name, 0, 1);
        $account['avatar'] = $avatar;
        $account['role'] = Auth::guard('admin')->check() ? '管理员' : '会员';

        return $account;
    }

    protected function resolveMenuUrl(string $path): string
    {
        $lower = strtolower($path);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:')) {
            return '';
        }
        if (preg_match('#^https?://#i', $path) || str_starts_with($path, '//') || str_starts_with($path, '#')) {
            return $path;
        }
        // 其他带 scheme 的链接（mailto/tel 等）暂不展示，避免在导航中出现非预期跳转
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
            return '';
        }

        return main_url($path);
    }

    protected function isActiveMenu(string $rawPath, string $currentPath): bool
    {
        if (str_starts_with($rawPath, '#') || preg_match('#^https?://#i', $rawPath) || str_starts_with($rawPath, '//')) {
            return false;
        }
        $path = (string) (parse_url($rawPath, PHP_URL_PATH) ?? '');
        $normalized = trim($path, '/');
        if ($normalized === '') {
            return $currentPath === '';
        }

        return $currentPath === $normalized || str_starts_with($currentPath, $normalized . '/');
    }
}