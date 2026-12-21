<?php

use App\Apps\CmsproImagetool\Controllers\Home\ToolController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 前台路由（home 终端）
|--------------------------------------------------------------------------
| 访问方式由后台「访问设置」决定，ServiceProvider 按 access_mode 注册：
| - path：前缀 /{access_path}，默认 /pic-compress
| - domain：绑定域名根路径直达
| - root：站点根路径 /
| 仅挂 web 中间件，游客可访问，无需登录。
*/

Route::get('/', [ToolController::class, 'index'])->name('index');