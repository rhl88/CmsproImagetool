<?php

use App\Apps\CmsproImagetool\Controllers\Admin\SettingController;
use App\Apps\CmsproImagetool\Controllers\Admin\TaskController;
use Illuminate\Support\Facades\Route;

// 页面路由
// /index 与 / 指向同一工作台：菜单里子项需要独立于父级 path，
// 否则安装器会按 path 兜底匹配把父菜单更新成子菜单（父菜单消失）
Route::get('/', [TaskController::class, 'index']);
Route::get('/index', [TaskController::class, 'index']);
Route::get('/tasks', [TaskController::class, 'tasks']);
Route::get('/settings', [SettingController::class, 'index']);

// API 路由
Route::prefix('api')->group(function () {
    // 环境与候选扫描
    Route::get('/env', [TaskController::class, 'apiEnv']);
    Route::post('/scan', [TaskController::class, 'apiScan']);

    // 预检
    Route::post('/preflight', [TaskController::class, 'apiPreflight']);

    // 执行（分批）
    Route::post('/execute', [TaskController::class, 'apiExecute']);

    // 回滚
    Route::post('/rollback', [TaskController::class, 'apiRollback']);

    // 任务与明细
    Route::get('/tasks', [TaskController::class, 'apiTaskList']);
    Route::get('/tasks/{id}', [TaskController::class, 'apiTaskDetail']);
    Route::get('/tasks/{id}/items', [TaskController::class, 'apiTaskItems']);
    Route::post('/tasks/{id}/cancel', [TaskController::class, 'apiTaskCancel']);

    // 应用设置
    Route::put('/settings', [SettingController::class, 'update']);
});
