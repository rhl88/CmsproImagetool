<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\AdminUser;

/**
 * 应用级权限校验回归
 *
 * 框架的 permission 中间件只对 api/admin/ 前缀的 URI 推导权限码，
 * 本应用路由前缀不同，故由 EnsureAppPermission 直接走 AdminUser::hasPermission()。
 */
class PermissionTest extends CmsproImagetoolTestCase
{
    public function test_超管无需显式授权即可调用写接口(): void
    {
        $this->actingAdmin();

        // 没有候选时扫描接口返回业务错误码 42201，说明已通过权限层
        $this->postJson('/admin/cmspro/imagetool/api/scan', [])
            ->assertOk()
            ->assertJsonPath('code', 42201);
    }

    public function test_无权限用户访问扫描接口返回403(): void
    {
        $this->actingAdminWithoutRole();

        $this->postJson('/admin/cmspro/imagetool/api/scan', [])->assertForbidden();
    }

    public function test_仅授予扫描权限时可扫描但不能执行压缩(): void
    {
        $this->actingAdminWithPermissions(['cmspro.imagetool.scan']);

        $this->postJson('/admin/cmspro/imagetool/api/scan', [])
            ->assertOk()
            ->assertJsonPath('code', 42201);

        // 执行压缩需要 cmspro.imagetool.execute，未授予应被拒
        $this->postJson('/admin/cmspro/imagetool/api/execute', ['task_id' => 1])
            ->assertForbidden();
    }

    public function test_设置页面与保存接口需要设置权限(): void
    {
        $this->actingAdminWithoutRole();

        $this->get('/admin/cmspro/imagetool/settings')->assertForbidden();
        $this->putJson('/admin/cmspro/imagetool/api/settings', [])->assertForbidden();
    }

    public function test_只读接口不要求额外权限(): void
    {
        $this->actingAdminWithoutRole();

        // 只读接口仅需登录态，用于页面首屏加载
        $this->getJson('/admin/cmspro/imagetool/api/env')->assertOk();
        $this->getJson('/admin/cmspro/imagetool/api/tasks')->assertOk();
    }

    /**
     * 已登录但不是超管，且未挂任何角色
     */
    protected function actingAdminWithoutRole(): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'plain_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '普通管理员',
            'status' => 1,
        ]);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * 已登录，挂一个仅含指定权限码的角色
     *
     * @param  array<int, string>  $codes
     */
    protected function actingAdminWithPermissions(array $codes): AdminUser
    {
        $admin = $this->actingAdminWithoutRole();

        $role = AdminRole::create([
            'code' => 'imagetool_'.uniqid(),
            'name' => '压缩测试角色',
            'description' => '',
            'parent_id' => 0,
            'sort' => 0,
            'status' => 1,
        ]);

        foreach ($codes as $code) {
            $permission = AdminPermission::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $code,
                    'module' => 'cmspro.imagetool',
                    'app_id' => 'cmspro.imagetool',
                    'status' => 1,
                ]
            );

            $role->permissions()->attach($permission->id);
        }

        $admin->roles()->attach($role->id);

        return $admin;
    }
}
