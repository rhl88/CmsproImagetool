# CmsPro-图片压缩-扩展指南

> 文档版本：1.0.1 | 更新日期：2026-12-04
> 应用版本：1.0.1 | 应用 ID：`cmspro.imagetool` | 命名空间：`App\Apps\CmsproImagetool`

---

## 一、目录结构

```
app/Apps/CmsproImagetool/
├── manifest.json                     应用声明（菜单、配置组、权限）
├── ServiceProvider.php               路由与视图命名空间注册
├── Install.php                       安装 / 升级 / 卸载（执行 Migrations）
├── icon.svg                          应用图标
├── .exportignore                     导出排除规则（.git/ 与 Tests/）
├── Config/
│   └── imagetool.php                 默认配置（config_items 缺失时的回退值）
├── Migrations/
│   └── 2026_12_05_000001_create_app_cmspro_imagetool_tables.php
├── Models/
│   ├── CompressTask.php              任务模型
│   └── CompressItem.php              明细模型
├── Routes/
│   └── admin.php                     页面路由 + /api 前缀接口（按操作挂权限中间件）
├── Http/Middleware/
│   ├── EnsureAppPermission.php       应用级权限校验（走 AdminUser::hasPermission）
│   └── ForceJsonResponse.php         强制 Accept: application/json，保证校验失败返回 JSON
├── Controllers/Admin/
│   ├── TaskController.php            工作台、扫描、预检、执行、回滚
│   └── SettingController.php         设置页与保存
├── Services/
│   ├── CompressorService.php         GD 编解码与 WebP 输出
│   ├── ExifOrientation.php（Support）EXIF 方向解析与像素变换
│   ├── ScannerService.php            候选筛选与目标路径推导
│   ├── PreflightService.php          预检与任务计数刷新
│   ├── TaskService.php               分批执行、单条执行、回滚
│   ├── ReferenceScanner.php          业务表引用扫描与替换
│   ├── DiskService.php               磁盘路径解析
│   └── SettingsService.php           配置读取（直查 config_items）
├── Support/
│   └── ExifOrientation.php
├── Views/Admin/
│   ├── tasks/index.blade.php         压缩工作台（三步式）
│   ├── tasks/logs.blade.php          任务记录
│   └── settings/index.blade.php      应用设置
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

1. `manifest.json` 的 `config_groups[].items` 增加条目；
2. `Config/imagetool.php` 增加同名默认值；
3. `SettingsService::KEYS` 增加键名；
4. `SettingController::ALLOWED_KEYS` 与 `update()` 的 `validate()` 增加校验；
5. 视图 `Views/Admin/settings/index.blade.php` 增加表单项；
6. 升级时改 `manifest.json` 的 `version`，`Install::upgrade()` 会重跑迁移。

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

测试运行在 `sqlite :memory:`（由 `phpunit.xml` 锁定），**不要**用 `--no-configuration` 或直调 `vendor/bin/phpunit`，否则清库类 Trait 会作用到真实数据库。

---

## 七、注意事项

1. **`attachments.extension` 决定 URL 与路径**：压缩后三处必须同步改（`path`、`url`、`extension`），少改一处就会出现「文件在但打不开」。
2. **同一物理文件多记录**：改指向时必须把 `shared_count` 涉及的兄弟记录一起改。
3. **事务边界**：文件写入在事务外、数据库更新在事务内。事务失败要删掉刚写的新文件，否则留下孤儿文件。
4. **删除原图必须在事务提交之后**：事务回滚了但文件已删，将无法恢复。
5. **LIKE 转义用 `!`**：不要改回反斜杠——MySQL 的字面量与 SQLite 的默认行为不一致，会导致 JSON 转义形式的地址替换失败。
6. **迁移里的 `ALTER TABLE ... COMMENT` 必须判驱动**：SQLite 不支持该语法，会中断后续建表。
