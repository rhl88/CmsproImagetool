# CmsPro-图片压缩-扩展指南

> 文档版本：1.1.2 | 更新日期：2026-12-22
> 应用版本：1.1.2 | 应用 ID：`cmspro.imagetool` | 命名空间：`App\Apps\CmsproImagetool`

---

## 一、目录结构

```
app/Apps/CmsproImagetool/
├── manifest.json                     应用声明（菜单、配置组、权限、home_menus、home_routes）
├── ServiceProvider.php               后台路由 + 前台路由（按访问模式注册）+ 视图命名空间
├── Install.php                       安装 / 升级 / 卸载（执行 Migrations + 配置项三向同步）
├── icon.svg                          应用图标
├── .exportignore                     导出排除规则（.git/ 与 Tests/）
├── Assets/                           前台静态资源（安装 / 升级时发布到 public/apps/cmspro.imagetool）
│   ├── css/app.css                   前台主题样式（Tailwind 编译产物 + 极简页补充样式）
│   ├── img/favicon.svg               站点图标
│   └── js/
│       ├── app.js                    前台压缩工具脚本（无框架依赖，全部本地处理）
│       └── vendor/                   本地自托管编码器（@jsquash/avif、@jsquash/jxl、gifenc、upng-js、pako）
├── Config/
│   └── imagetool.php                 默认配置（config_items 缺失时的回退值）
├── Migrations/
│   └── 2026_12_05_000001_create_app_cmspro_imagetool_tables.php
├── Models/
│   ├── CompressTask.php              任务模型
│   └── CompressItem.php              明细模型
├── Routes/
│   ├── admin.php                     后台页面路由 + /api 前缀接口（按操作挂权限中间件）
│   └── home.php                      前台路由（仅一个工具页，外层 web 中间件）
├── Http/Middleware/
│   ├── EnsureAppPermission.php       应用级权限校验（走 AdminUser::hasPermission）
│   └── ForceJsonResponse.php         强制 Accept: application/json，保证校验失败返回 JSON
├── Controllers/
│   ├── Admin/
│   │   ├── TaskController.php        工作台、扫描、预检、执行、回滚
│   │   └── SettingController.php     设置页、读取接口与保存（含访问设置校验、根路径冲突检测与前台菜单链接同步）
│   └── Home/
│       └── ToolController.php        前台在线压缩工具页渲染（注入后台默认参数）
├── Services/
│   ├── CompressorService.php         GD 编解码与 WebP 输出
│   ├── ScannerService.php            候选筛选与目标路径推导
│   ├── PreflightService.php          预检与任务计数刷新
│   ├── TaskService.php               分批执行、单条执行、回滚
│   ├── ReferenceScanner.php          业务表引用扫描与替换
│   ├── DiskService.php               磁盘路径解析
│   ├── PublicSiteHeaderService.php   公开页顶部站点栏数据（主站菜单 + 前台账号状态）
│   └── SettingsService.php           配置读取（直查 config_items，含前台参数与访问设置键）
├── Support/
│   └── ExifOrientation.php
├── Views/
│   ├── Admin/
│   │   ├── tasks/index.blade.php     压缩工作台（三步式）
│   │   ├── tasks/logs.blade.php      任务记录
│   │   └── settings/index.blade.php  应用设置（压缩参数 / 执行策略 / 前台工具 / 访问设置）
│   ├── Partials/
│   │   ├── public-site-bar.blade.php       顶部站点栏（导航 + 账号登录/状态）
│   │   └── public-site-bar-style.blade.php 顶部站点栏样式
│   └── Home/
│       └── index.blade.php           前台在线压缩工具页
├── Tests/                            不随应用导出
└── doc/                              本文档所在目录
```

---

## 二、数据表

### 2.1 `app_cmspro_imagetool_tasks`

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint | 主键 |
| `status` | varchar(20) | `scanned` / `preflighted` / `running` / `done` / `cancelled` / `failed` |
| `min_size_kb` | int | 本次任务的体积阈值 |
| `quality` | tinyint | WebP 质量 |
| `target_format` | varchar(10) | 固定 `webp`，为将来扩展预留 |
| `delete_original` | tinyint | 0 保留原图 / 1 清理 |
| `scan_scope` | varchar(20) | `auto` / `all` |
| `total` | int | 候选总数 |
| `ready_count` / `skipped_count` / `done_count` / `failed_count` | int | 各状态计数，由 `PreflightService::refreshTaskCounters()` 维护 |
| `saved_bytes` | bigint | 累计节省字节 |
| `options` | json | 策略快照（`max_pixels`、`keep_exif_orientation`、`skip_webp`） |
| `error` | text | 任务级错误 |
| `started_at` / `finished_at` | timestamp | 起止时间 |
| `create_time` / `update_time` | timestamp | 框架时间字段（`Y-m-d H:i:s`） |

### 2.2 `app_cmspro_imagetool_items`

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint | 主键 |
| `task_id` | bigint | 所属任务 |
| `attachment_id` | bigint | `attachments.id` |
| `app_id` | varchar(64) | 附件所属应用，空表示系统级 |
| `name` / `disk` | varchar | 原始文件名与磁盘 |
| `old_path` / `old_url` / `old_ext` / `old_size` | — | 压缩前 |
| `new_path` / `new_url` / `new_ext` / `new_size` | — | 压缩后 |
| `status` | varchar(20) | `pending` / `ready` / `skipped` / `failed` / `done` / `rolled_back` |
| `reason` | varchar(50) | 结论码（见使用指南的原因码表） |
| `references` | json | 引用清单：`[{table, column, count, sample_ids}]` |
| `shared_count` | int | 同一物理文件的其他附件记录数 |
| `original_deleted` | tinyint | 原图是否已删除 |
| `error` | text | 失败明细 |
| `executed_at` | timestamp | 执行完成时间 |

---

## 三、服务层 API

### 3.1 CompressorService

```php
public const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'bmp'];

public function isAvailable(): bool;                  // GD + WebP 编码是否可用
public function diagnostics(): array;                 // gd/webp_encode/jpeg/png/bmp/memory_limit
public function supportsExtension(string $ext): bool;
public function compress(string $absolutePath, string $extension, array $options = []): array;
```

`compress()` 的 `$options`：

| 键 | 默认 | 说明 |
|----|------|------|
| `quality` | 80 | WebP 质量 |
| `max_pixels` | 40000000 | 像素上限，超过返回 `too-many-pixels` |
| `fix_orientation` | true | 是否按 EXIF 校正方向（仅 JPEG 生效） |

返回：

```php
[
    'ok' => bool,
    'temp' => string|null,      // 临时 WebP 路径，调用方负责 unlink
    'width' => int, 'height' => int,
    'bytes' => int,             // 压缩后体积
    'original_bytes' => int,
    'rotated' => bool,          // 是否做过方向变换
    'reason' => string,         // ok / unsupported-env / unsupported-format / file-missing
                                // decode-error / too-many-pixels / encode-error / no-gain
    'message' => string,
]
```

**约定**：`ok = true` 时 `temp` 一定有值且调用方必须负责清理；`ok = false` 时 `temp` 一定为 null。

### 3.2 ScannerService

```php
public function buildCandidates(int $minSizeBytes, array $options = []): array;
public function buildTargetPath(string $oldPath, string $oldUrl): array; // ['path'=>, 'url'=>]
```

`buildCandidates()` 返回可直接批量入库的明细数组，不做文件操作。`$options` 支持 `skip_webp`、`max_items`。

### 3.3 PreflightService

```php
public function preflightBatch(CompressTask $task, int $limit = 10): array;
public function refreshTaskCounters(CompressTask $task): void;
```

`preflightBatch()` 返回 `processed / remain / ready / skipped / failed`，供前端推进进度条。

### 3.4 TaskService

```php
public function createTask(array $input): array;                  // ['task'=>?CompressTask, 'error'=>string]
public function executeBatch(CompressTask $task, int $limit = 3): array;
public function rollbackItem(CompressItem $item): array;          // ['ok'=>bool, 'message'=>string]
public function cancelTask(CompressTask $task): void;
```

`executeBatch()` 返回 `processed / done / skipped / failed / remain / status / saved_bytes`。

### 3.5 ReferenceScanner

```php
public function resolveTables(?string $appId, string $scope = 'auto'): array;
public function scanUrls(array $urls, array $tables): array;
public function replaceUrl(string $table, string $column, string $oldUrl, string $newUrl): int;
public function allAppTables(): array;
public function textColumns(string $table): array;
public function flushCache(): void;
```

`scanUrls()` 返回 `url => [{table, column, count, sample_ids}]`。

`replaceUrl()` 同时处理 JSON 序列化时的斜杠转义形式（`\/uploads\/x.png`）。

### 3.6 DiskService

```php
public function isLocal(string $disk): bool;
public function root(string $disk): ?string;
public function absolute(string $disk, string $path): ?string;
public function exists(string $disk, string $path): bool;
```

### 3.7 SettingsService

```php
public function all(): array;
public function get(string $key, mixed $default = null): mixed;
public function int(string $key, int $default = 0): int;
public function bool(string $key, bool $default = false): bool;
public function string(string $key, string $default = ''): string;
public function flush(): void;
```

**为什么要这个服务**：框架只把少量系统级 `config_items` 合并进 `config()`（邮件、会话、域名、访问模式），应用自己的配置项必须直接查 `config_items`，否则后台设置页改了不生效。

---

## 四、路由与接口

前缀 `/admin/cmspro/imagetool`，外层中间件 `web` + `auth:admin`；写操作再按 manifest 声明的 4 条权限逐个校验（`EnsureAppPermission`），`/api` 整组挂 `ForceJsonResponse` 保证校验失败返回 JSON。

| 方法 | 路径 | 说明 | 权限 |
|------|------|------|------|
| GET | `/`、`/index` | 压缩工作台 | 登录即可 |
| GET | `/tasks` | 任务记录页 | 登录即可 |
| GET | `/settings` | 应用设置页 | `cmspro.imagetool.setting` |
| GET | `/api/env` | 环境诊断 + 家底统计 | 登录即可 |
| GET | `/api/tasks` | 任务列表（layui table 格式） | 登录即可 |
| GET | `/api/tasks/{id}` | 任务详情 | 登录即可 |
| GET | `/api/tasks/{id}/items` | 任务明细（layui table 格式） | 登录即可 |
| GET | `/api/settings` | 读取全部设置值 + 根路径冲突信息 `root_conflict` | `cmspro.imagetool.setting` |
| POST | `/api/scan` | 扫描候选并建任务 | `cmspro.imagetool.scan` |
| POST | `/api/preflight` | 预检一批（默认 10 条） | `cmspro.imagetool.scan` |
| POST | `/api/execute` | 执行一批（默认 3 条） | `cmspro.imagetool.execute` |
| POST | `/api/tasks/{id}/cancel` | 取消任务 | `cmspro.imagetool.execute` |
| POST | `/api/rollback` | 回滚单条 | `cmspro.imagetool.rollback` |
| PUT | `/api/settings` | 保存设置 | `cmspro.imagetool.setting` |

约定：

- 响应统一走 `App\Http\Responses\ApiResponse`：`{code, message, data, timestamp}`，`code = 0` 表示成功。
- layui table 列表接口例外，按表格协议返回 `{code, message, count, data}`，由 `TaskController::tableJson()` 统一封装。
- 分页参数统一 `page` + `per_page`（前端 `table.render` 用 `request.limitName` 对齐），后端不读 `limit`。
- 权限中间件为何不用框架的 `permission`：`CheckPermission` 按 `api/admin/` 前缀推导权限码，本应用前缀不匹配；框架也未注册 Gate，`can:` 不可用，因此应用自建 `EnsureAppPermission` 走 `AdminUser::hasPermission()`。

### 4.1 前台路由与访问模式

前台只有一个页面路由（`Routes/home.php`）：`GET /` → `Home\ToolController@index`，路由名 `cmspro.imagetool.home.index`，`manifest.json` 的 `home_routes` 声明为 `{"/": "在线图片压缩"}`。

`ServiceProvider::registerHomeRoutes()` 在应用启动时读取数据库配置项 `app_cmspro_imagetool_access_mode` 决定注册方式（安装前表不存在时静默回退默认值）：

| access_mode | 注册方式 | 说明 |
|-------------|----------|------|
| `path`（默认） | `Route::prefix(access_path)` | access_path 为空时回退 `pic-compress` |
| `domain` | `Route::domain(每个逗号分隔域名)` | access_domain 为空时不注册任何前台路由 |
| `root` | 直接挂在 `/` | 仅当未被其他已启用应用占用时才允许保存此模式 |

- 三种模式都只挂 `web` 中间件，游客可访问；
- 其他应用是否占用根路径的判定：只统计 `status = enabled`、`home_routes` 含 `/` 的应用；其访问模式优先读 `app_{normalized}_access_mode` 配置项，未写库时取其 manifest 中 `access_settings` 组 `access_mode` 默认值，两者都没有的旧应用视为固定占用根路径；
- 保存设置后调用 `route:clear` 与 `config:clear`，前台刷新即按新访问方式生效；
- 保存设置时若提交了 `access_mode` 或 `access_path`，`SettingController::syncHomeMenuPath()` 会同步把本应用前台菜单（`app_id=cmspro.imagetool`、`terminal_type=home`、`code=imagetool_home`）的 `path` 更新为当前入口：根路径模式写 `/`，路径前缀 / 子域名模式写 `/{access_path}`。子域名模式无需改写为完整 URL —— 前台视图经 `menu_path($menu->path, $menu)` 渲染时，会识别 `app_id` 对应配置的 `access_mode=domain` 与 `access_domain` 并自动生成绑定域名链接。

### 4.2 前台导航菜单（home_menus）

`manifest.json` 的 `home_menus` 声明官网前端导航菜单（扁平数组，每项必须有 `title` 与 `path`，`code` 一旦发布不轻易修改）：

```json
{
    "title": "图片压缩",
    "path": "/pic-compress",
    "code": "imagetool_home",
    "order": 60
}
```

- 应用安装 / 升级时由框架 `AppInstallerService` 的菜单同步逻辑按 `code` 写入 `admin_menus`（`terminal_type=home`，`visible=1`，`status=enabled`，`sort=order`），官网前端导航与后台「菜单管理 → 前台菜单」自动展示；
- 升级时框架按 manifest 同步 `name` / `icon` / `path` / `code`，保留管理员改过的排序、显示与否与启用状态；因此若管理员改过访问前缀，升级后菜单链接会被重置为 manifest 默认值 `/pic-compress`，重新保存一次访问设置即可同步回来；
- `path` 是静态默认值，与 `access_settings` 组 `access_path` 默认值 `pic-compress` 保持一致；若调整默认访问前缀，需同步修改 manifest 的 `access_path` 默认值与 `home_menus[0].path`（以及 `Config/imagetool.php` 的默认值）。

### 4.3 前台页面与默认参数

`Home\ToolController::index()` 通过 `SettingsService` 读取 `front_*` 配置并收敛为 `frontConfig`（非法格式回退 `jpeg`、画质收敛 50–100、比例收敛 1–500、宽高非正数视为留空），并调用 `PublicSiteHeaderService::build($request, Auth::guard('web')->user())` 生成 `siteBar`（主站导航 + 前台账号状态），与格式选项列表、站点名（`site_name`）、统计代码（`site_analytics`）、资源版本号（css/js 文件 mtime）、编码器根地址一起传给 `Views/Home/index.blade.php`。

前台脚本 `Assets/js/app.js` 启动时读取 `window.IMAGETOOL_CONFIG` 写入状态并同步控件，再绑定交互；`window.IMAGETOOL_ASSET_BASE` 指向 `public/apps/cmspro.imagetool/js/vendor`，AVIF / JXL / GIF / APNG 编码器全部从该本地路径动态 `import()`，不引用任何外部 CDN。

---

## 五、扩展点

### 5.1 增加新的源格式（例如 AVIF）

1. 在 `CompressorService::SOURCE_EXTENSIONS` 里加入扩展名；
2. 在 `CompressorService::decode()` 的 `switch` 里补一条解码分支；
3. 在 `PreflightService` 的格式校验里确认放行；
4. 补一条 `CompressorServiceTest` 用例。

### 5.2 支持云存储磁盘

`DiskService` 目前只对 local 驱动返回物理根路径。要支持 OSS/S3：

1. `isLocal()` 之外新增「先下载到临时目录 → 压缩 → 上传回去」的路径；
2. `TaskService::executeItem()` 里把 `$absolute` 的来源替换为临时文件；
3. 注意 `replaceUrl` 依赖 `old_url`，云存储 URL 通常带域名，扫描逻辑需要相应放宽匹配。

### 5.3 输出无损 WebP 或 PNG

`tasks.target_format` 字段已预留，但 `CompressorService` 目前固定调用 `imagewebp($img, $path, $quality)`。要做无损：

- 无损 WebP：`imagewebp($img, $path, 100)` 并对 `$quality` 语义另作解释；
- 输出 PNG：改用 `imagepng($img, $path, 9)`，同时同步改 `buildTargetPath()` 的扩展名与 `attachments.extension`。

### 5.4 让其他应用直接复用压缩能力

其它应用可以直接依赖本服务，不必自己实现：

```php
use App\Apps\CmsproImagetool\Services\CompressorService;

$compressor = app(CompressorService::class);
if (! $compressor->isAvailable()) {
    // 服务端不支持，退回前端压缩或原始上传
}

$result = $compressor->compress($absolutePath, 'png', ['quality' => 80]);
if ($result['ok']) {
    // 把 $result['temp'] 移到目标位置，然后 unlink
}
```

**注意**：

- 本应用未声明「被其他应用依赖」的服务契约，跨应用调用属于直接类引用，需自行保证已安装；
- 调用方必须清理 `temp` 文件，避免 `/tmp` 堆积；
- 修改扩展名会带来引用失效风险，跨应用调用时建议保持原扩展名（或同步替换引用）。

### 5.5 新增配置项

1. `manifest.json` 的 `config_groups[].items` 增加条目（字段长度按系统表列宽自检，标签文案 ≤5 个汉字）；
2. `Config/imagetool.php` 增加同名默认值；
3. `SettingsService::KEYS` 增加键名；
4. `SettingController::ALLOWED_KEYS` 与 `update()` 的 `validate()` 增加校验（旧字段保持必填，新字段用 `sometimes` / `nullable` 保持向后兼容）；
5. 视图 `Views/Admin/settings/index.blade.php` 增加表单项（字段说明只放 `field-tips` 的 `data-tips`）；
6. 升级时改 `manifest.json` 的 `version`：`Install::upgrade()` 重跑迁移并执行 `seedDefaultConfigs()` 三向同步（新增配置组 / 配置项写默认值，已存在只刷新结构保留已保存的 value，manifest 已移除的孤儿项与空组自动清理）；卸载时 `removeConfigs()` 全量清理。

### 5.6 前台输出格式与尺寸逻辑

- **新增输出格式**：`Home\ToolController::FORMATS` 加选项 → `Views/Home/index.blade.php` 格式单选组自动渲染 → `Assets/js/app.js` 的 `FORMATS` 白名单与 `encodeCanvas()` 增加编码分支 → `manifest.json` 中 `front_format` 的 options 与 `SettingController::FRONT_FORMATS` 同步追加；如需新编码器，把单线程版本放入 `Assets/js/vendor/` 并在 `CODECS` 中登记路径。
- **修改尺寸算法**：`app.js` 的 `computeTargetSize()` 是唯一入口，按比例缩放与自定义尺寸（含锁定宽高比、单边留空）都在此计算；`applyResizeUI()` 负责两种模式的显隐与锁定图标状态。

---

## 六、测试

```bash
cd /path/to/cmspro/code

# 全部应用测试
php artisan test app/Apps/CmsproImagetool/Tests

# 单文件
php artisan test app/Apps/CmsproImagetool/Tests/Feature/TaskFlowTest.php
```

| 测试文件 | 覆盖 |
|----------|------|
| `Tests/Unit/Support/ExifOrientationTest.php` | EXIF 方向解析（含损坏数据、非法值） |
| `Tests/Feature/CompressorServiceTest.php` | 真实 GD 压缩、像素上限、缺文件、错误格式 |
| `Tests/Feature/ReferenceScannerTest.php` | 表/列发现、引用命中、替换、JSON 斜杠转义、相似名不误伤 |
| `Tests/Feature/TaskFlowTest.php` | 端到端：扫描→预检→压缩→附件改 webp→业务表改 webp→回滚 |
| `Tests/Feature/TaskControllerTest.php` | 鉴权、页面渲染、设置落库、参数校验 |
| `Tests/Feature/PermissionTest.php` | 4 条权限：超管放行、无角色 403、仅扫描权限不可执行、设置权限、只读接口 |
| `Tests/Feature/FrontToolPageTest.php` | 前台工具页：游客访问、顶部站点栏（导航 / 登录注册 / 登录后账号状态）、静态资源本地化、后台默认参数注入、非法值回退 |
| `Tests/Feature/FrontAccessModeTest.php` | 访问模式路由注册：路径前缀（含斜杠归一化 / 空值回退 / 空前缀）、多域名绑定、未填域名不注册、根路径 |
| `Tests/Feature/SettingAccessSettingsTest.php` | 设置页四个 Tab 字段、前台参数与访问设置保存 / 校验、域名归一化、根路径冲突拦截与放行、设置权限 |
| `Tests/Feature/InstallConfigSeedTest.php` | 安装三向同步写入 3 组 18 项配置、升级保留已保存值并补新增项 / 清理孤儿项、卸载清理 |

测试运行在 `sqlite :memory:`（由 `phpunit.xml` 锁定），**不要**用 `--no-configuration` 或直调 `vendor/bin/phpunit`，否则清库类 Trait 会作用到真实数据库。

---

## 七、注意事项

1. **`attachments.extension` 决定 URL 与路径**：压缩后三处必须同步改（`path`、`url`、`extension`），少改一处就会出现「文件在但打不开」。
2. **同一物理文件多记录**：改指向时必须把 `shared_count` 涉及的兄弟记录一起改。
3. **事务边界**：文件写入在事务外、数据库更新在事务内。事务失败要删掉刚写的新文件，否则留下孤儿文件。
4. **删除原图必须在事务提交之后**：事务回滚了但文件已删，将无法恢复。
5. **LIKE 转义用 `!`**：不要改回反斜杠——MySQL 的字面量与 SQLite 的默认行为不一致，会导致 JSON 转义形式的地址替换失败。
6. **迁移里的 `ALTER TABLE ... COMMENT` 必须判驱动**：SQLite 不支持该语法，会中断后续建表。
7. **前台静态资源发布**：`Assets/` 目录由框架安装 / 升级时发布到 `public/apps/cmspro.imagetool`，前台页面用 `asset('apps/cmspro.imagetool/...')` 引用；不要在前台视图里写死绝对路径或引用外部 CDN。
8. **`Assets/js/vendor/` 编码器升级**：只保留单线程（无 `_mt`）WASM 变体避免 COOP/COEP 依赖；引入后需确认文件内无任何 CDN 域名或 `/npm/` 绝对路径，并同步 `Assets/js/vendor/README.md` 的来源表。
9. **`.exportignore` 排除目录必须带尾部 `/`**（`.git/`、`Tests/`），否则目录模式会退化为文件模式导致排除失效；发布前用 `unzip -l 导出包.zip | grep '\.git/'` 实物验证。
10. **设置页的 `front_resize_enabled` 开关**：Layui 未勾选的 checkbox 不会进入 `data.field`，视图提交前已显式补 `'0'`；后端 `update()` 对该键采用「提交了才保存」语义，保持只提交旧字段的调用方兼容。
