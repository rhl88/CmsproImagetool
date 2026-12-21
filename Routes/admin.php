<?php

use App\Apps\CmsproImagetool\Controllers\Admin\SettingController;
use App\Apps\CmsproImagetool\Controllers\Admin\TaskController;
use App\Apps\CmsproImagetool\Http\Middleware\EnsureAppPermission;
use App\Apps\CmsproImagetool\Http\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 后台路由
|--------------------------------------------------------------------------
| 前缀 /admin/cmspro/imagetool，外层中间件 web + auth:admin（见 ServiceProvider）。
| 页面路由只做登录校验；写操作按 manifest 声明的 4 条权限分别校验。
*/

// 页面路由：工作台（/ 与 /index 指向同一页面，菜单子项用 /index）
Route::get('/', [TaskController::class, 'index']);
Route::get('/index', [TaskController::class, 'index']);
Route::get('/tasks', [TaskController::class, 'tasks']);
Route::get('/settings', [SettingController::class, 'index'])
    ->middleware(EnsureAppPermission::class.':cmspro.imagetool.setting');

/*
|--------------------------------------------------------------------------
| API 路由
|--------------------------------------------------------------------------
| 整组挂 ForceJsonResponse：把 Accept 强制为 application/json，
| 保证 validate() 失败返回 422 JSON 而不是 302 重定向（常见问题第 1 章）。
*/
Route::prefix('api')->middleware([ForceJsonResponse::class])->group(function () {
    // 只读：环境诊断、任务与明细查询
    Route::get('/env', [TaskController::class, 'apiEnv']);
    Route::get('/tasks', [TaskController::class, 'apiTaskList']);
    Route::get('/tasks/{id}', [TaskController::class, 'apiTaskDetail']);
    Route::get('/tasks/{id}/items', [TaskController::class, 'apiTaskItems']);

    // 扫描候选与预检
    Route::post('/scan', [TaskController::class, 'apiScan'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.scan');
    Route::post('/preflight', [TaskController::class, 'apiPreflight'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.scan');

    // 执行压缩与取消任务
    Route::post('/execute', [TaskController::class, 'apiExecute'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.execute');
    Route::post('/tasks/{id}/cancel', [TaskController::class, 'apiTaskCancel'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.execute');

    // 回滚压缩
    Route::post('/rollback', [TaskController::class, 'apiRollback'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.rollback');

    // 应用设置：读取（含根路径冲突检测）与保存
    Route::get('/settings', [SettingController::class, 'settings'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.setting');
    Route::put('/settings', [SettingController::class, 'update'])
        ->middleware(EnsureAppPermission::class.':cmspro.imagetool.setting');
});
