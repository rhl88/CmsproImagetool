<?php

namespace App\Apps\CmsproImagetool\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminMenu;
use App\Models\AppModel;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * 图片压缩 · 后台设置
 *
 * 遵循应用开发文档「后台设置页面开发」规范：
 * 1. 白名单：只处理 ALLOWED_KEYS 中的键，禁止 $request->all() 直接落库；
 * 2. group_id 用 manifest 声明的真实分组 ID 解析，写 0 会触发唯一索引冲突；
 * 3. switch 未勾选时浏览器不提交，必须显式兜底为 '0'。
 *
 * 设置分为三组：
 * - 压缩参数 / 执行策略：后台服务端批量压缩策略（旧字段保持原校验语义，必填）；
 * - 前台工具：前台在线压缩页的默认格式 / 画质 / 尺寸开关 / 模式 / 比例 / 宽高（可选字段）；
 * - 访问设置：前台访问模式（路径前缀 / 子域名绑定 / 根路径）、路径前缀、绑定域名；
 *   保存时若变更访问模式或路径前缀，同步更新 manifest home_menus 声明的官网前台导航菜单链接。
 */
class SettingController extends Controller
{
    private const APP_ID = 'cmspro.imagetool';

    /**
     * manifest 中 home_menus 声明的官网前台导航菜单 code（访问设置变更时据此同步菜单链接）
     */
    private const HOME_MENU_CODE = 'imagetool_home';

    private const CONFIG_PREFIX = 'app_cmspro_imagetool_';

    private const ALLOWED_KEYS = [
        // 后台服务端批量压缩策略
        'min_size_kb',
        'quality',
        'delete_original',
        'max_pixels',
        'max_scan_items',
        'skip_webp',
        'keep_exif_orientation',
        'scan_scope',
        // 前台工具默认参数
        'front_format',
        'front_quality',
        'front_resize_enabled',
        'front_resize_mode',
        'front_scale',
        'front_width',
        'front_height',
        // 前台访问设置
        'access_mode',
        'access_path',
        'access_domain',
    ];

    /**
     * 旧版 switch 字段：未勾选时浏览器不提交，缺席时显式写 '0'（保持历史语义）
     */
    private const SWITCH_KEYS = [
        'delete_original',
        'skip_webp',
        'keep_exif_orientation',
    ];

    private const SCAN_SCOPES = ['auto', 'all'];

    private const ACCESS_MODES = ['path', 'domain', 'root'];

    private const FRONT_FORMATS = ['jpeg', 'png', 'avif', 'jxl', 'webp', 'gif', 'webp animated', 'apng'];

    private const FRONT_RESIZE_MODES = ['scale', 'custom'];

    private const PATH_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    private const DOMAIN_PATTERN = '/^(?=.{1,253}$)(localhost|([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})$/i';

    public function index()
    {
        $configs = [];

        foreach (self::ALLOWED_KEYS as $key) {
            $configs[$key] = $this->readConfigValue($key);
        }

        return view('cmspro.imagetool::Admin.settings.index', compact('configs'));
    }

    /**
     * GET /api/settings：返回当前全部设置值 + 根路径冲突信息（设置页切换访问模式时按需刷新）
     */
    public function settings()
    {
        $configs = [];

        foreach (self::ALLOWED_KEYS as $key) {
            $configs[$key] = $this->readConfigValue($key);
        }

        return ApiResponse::success([
            'configs' => $configs,
            'root_conflict' => $this->findRootPathConflict(),
        ]);
    }

    public function update(Request $request)
    {
        // 路径前缀先去掉首尾空白与斜杠再校验，允许用户填写 /pic-tool/ 这类写法
        if ($request->has('access_path')) {
            $rawPath = trim((string) $request->input('access_path'), " \t\n\r\0\x0B/");
            $request->merge(['access_path' => $rawPath === '' ? null : $rawPath]);
        }

        $validated = $request->validate([
            // ── 后台压缩策略（旧字段保持必填） ──
            'min_size_kb' => 'required|integer|min:0|max:102400',
            'quality' => 'required|integer|min:1|max:100',
            'max_pixels' => 'required|integer|min:10|max:100000',
            'max_scan_items' => 'required|integer|min:1|max:5000',
            'scan_scope' => 'required|string|in:'.implode(',', self::SCAN_SCOPES),
            'delete_original' => 'nullable',
            'skip_webp' => 'nullable',
            'keep_exif_orientation' => 'nullable',
            // ── 前台工具默认参数（可选：只提交了旧字段的调用方不受影响） ──
            'front_format' => 'sometimes|required|string|in:'.implode(',', self::FRONT_FORMATS),
            'front_quality' => 'sometimes|required|integer|min:50|max:100',
            'front_resize_enabled' => 'nullable',
            'front_resize_mode' => 'sometimes|required|string|in:'.implode(',', self::FRONT_RESIZE_MODES),
            'front_scale' => 'sometimes|required|integer|min:1|max:500',
            'front_width' => 'nullable|integer|min:0|max:9999',
            'front_height' => 'nullable|integer|min:0|max:9999',
            // ── 前台访问设置 ──
            'access_mode' => 'sometimes|required|string|in:'.implode(',', self::ACCESS_MODES),
            'access_path' => ['nullable', 'string', 'max:50', 'regex:'.self::PATH_PATTERN],
            'access_domain' => 'nullable|string|max:500',
        ], [
            'min_size_kb.required' => '请填写压缩体积阈值',
            'min_size_kb.integer' => '体积阈值必须为整数',
            'min_size_kb.min' => '体积阈值不能小于 0',
            'quality.required' => '请填写 WebP 质量',
            'quality.integer' => '质量必须为整数',
            'quality.min' => '质量不能小于 1',
            'quality.max' => '质量不能大于 100',
            'max_pixels.required' => '请填写最大像素数',
            'max_pixels.integer' => '最大像素数必须为整数',
            'max_scan_items.required' => '请填写单次扫描上限',
            'max_scan_items.integer' => '单次扫描上限必须为整数',
            'max_scan_items.min' => '单次扫描上限不能小于 1',
            'max_scan_items.max' => '单次扫描上限不能大于 5000',
            'scan_scope.required' => '请选择引用扫描范围',
            'scan_scope.in' => '引用扫描范围取值不合法',
            'front_format.in' => '默认格式取值不合法',
            'front_quality.integer' => '默认画质必须为整数',
            'front_quality.min' => '默认画质不能小于 50',
            'front_quality.max' => '默认画质不能大于 100',
            'front_resize_mode.in' => '缩放模式取值不合法',
            'front_scale.integer' => '默认比例必须为整数',
            'front_scale.min' => '默认比例不能小于 1',
            'front_scale.max' => '默认比例不能大于 500',
            'front_width.integer' => '默认宽度必须为整数',
            'front_width.min' => '默认宽度不能小于 0',
            'front_width.max' => '默认宽度不能大于 9999',
            'front_height.integer' => '默认高度必须为整数',
            'front_height.min' => '默认高度不能小于 0',
            'front_height.max' => '默认高度不能大于 9999',
            'access_mode.in' => '访问模式取值不合法',
            'access_path.regex' => '路径前缀只能包含字母、数字、短横线和下划线，且以字母或数字开头',
            'access_path.max' => '路径前缀不能超过 50 个字符',
            'access_domain.max' => '绑定域名不能超过 500 个字符',
        ]);

        // 旧 switch：未勾选时浏览器不提交，兜底写 '0'
        foreach (self::SWITCH_KEYS as $key) {
            $validated[$key] = $this->normalizeSwitch($validated[$key] ?? null);
        }

        // 新 switch：只有提交了才保存（支持只更新部分字段的调用方）
        if (array_key_exists('front_resize_enabled', $validated)) {
            $validated['front_resize_enabled'] = $this->normalizeSwitch($validated['front_resize_enabled']);
        }

        // 路径前缀：去掉首尾空白与斜杠
        if (array_key_exists('access_path', $validated)) {
            $validated['access_path'] = trim((string) $validated['access_path'], " \t\n\r\0\x0B/");
        }

        // 绑定域名：逐段校验并归一化（小写、去重、英文逗号连接）
        if (array_key_exists('access_domain', $validated)) {
            $domains = $this->parseDomains((string) $validated['access_domain']);

            if ($domains === null) {
                throw ValidationException::withMessages([
                    'access_domain' => '绑定域名格式不正确，请填写完整域名（如 pic.example.com），多个域名用英文逗号分隔',
                ]);
            }

            $validated['access_domain'] = implode(',', $domains);
        }

        // 访问模式跨字段校验
        if (array_key_exists('access_mode', $validated)) {
            $mode = (string) $validated['access_mode'];

            if ($mode === 'path') {
                $path = array_key_exists('access_path', $validated)
                    ? (string) $validated['access_path']
                    : trim($this->readConfigValue('access_path'), '/');

                if ($path === '') {
                    throw ValidationException::withMessages([
                        'access_path' => '访问模式为路径前缀时必须填写路径前缀',
                    ]);
                }

                $validated['access_path'] = $path;
            }

            if ($mode === 'domain') {
                $domain = array_key_exists('access_domain', $validated)
                    ? (string) $validated['access_domain']
                    : trim($this->readConfigValue('access_domain'));

                if ($domain === '') {
                    throw ValidationException::withMessages([
                        'access_domain' => '访问模式为子域名绑定时必须填写绑定域名',
                    ]);
                }
            }

            if ($mode === 'root') {
                $conflicts = $this->findRootPathConflict();

                if (! empty($conflicts)) {
                    $occupied = implode('、', array_map(
                        fn (array $c) => '「'.$c['app'].'」（'.$c['path'].'）',
                        $conflicts
                    ));

                    return response()->json(ApiResponse::error(
                        40002,
                        '根路径 / 已被其他应用占用：'.$occupied.'，请先将对方应用改为路径前缀或子域名绑定，或为图片压缩选择其他访问方式',
                        ['conflicts' => $conflicts]
                    ));
                }
            }
        }

        // 默认宽高：留空 / 0 统一存空串，其余存整数字符串
        foreach (['front_width', 'front_height'] as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $raw = $validated[$key];
            $validated[$key] = ($raw === null || $raw === '') ? '' : (string) max(0, (int) $raw);
        }

        $groupMap = $this->resolveConfigGroupMap();

        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $this->saveConfigItem($key, (string) $validated[$key], $groupMap);
        }

        // 访问方式 / 路径前缀变更后同步前台导航菜单链接，并清路由缓存让前台刷新即生效
        if (array_key_exists('access_mode', $validated) || array_key_exists('access_path', $validated)) {
            $this->syncHomeMenuPath();
        }

        Artisan::call('route:clear');
        Artisan::call('config:clear');

        return ApiResponse::success(null, '设置保存成功');
    }

    /**
     * 同步官网前台导航菜单的链接
     *
     * manifest 的 home_menus 只能声明静态默认前缀（/pic-compress）；管理员修改访问模式或路径前缀后，
     * 把本应用前台菜单（code=imagetool_home、terminal_type=home）的 path 同步为当前实际入口：
     * - 根路径模式 → '/'；
     * - 路径前缀 / 子域名模式 → '/'.前缀（子域名模式前台渲染时 menu_path() 会按 access_mode 自动改写为绑定域名 URL）。
     *
     * 菜单记录尚未由框架安装 / 升级流程注册时，更新影响 0 行，静默跳过。
     */
    protected function syncHomeMenuPath(): void
    {
        $mode = $this->readConfigValue('access_mode');
        $prefix = trim($this->readConfigValue('access_path'), '/');
        $path = ($mode === 'root' || $prefix === '') ? '/' : '/'.$prefix;

        AdminMenu::where('app_id', self::APP_ID)
            ->where('terminal_type', 'home')
            ->where('code', self::HOME_MENU_CODE)
            ->update(['path' => $path]);
    }

    /**
     * 检测站点根路径 / 是否已被其他已启用应用的前台路由占用
     *
     * 判定口径：
     * - 只看声明了 home_routes 且包含 '/' 的已启用应用；
     * - 对方访问模式为 root（含未声明访问设置的旧应用）才算占用根路径；
     * - 对方显式使用 path / domain 模式时，其 '/' 只是相对路由，不占用站点根路径。
     *
     * @return array<int, array{path:string, app_id:string, app:string, title:string}>
     */
    protected function findRootPathConflict(): array
    {
        $manifest = $this->readManifest();
        $myRoutes = $manifest['home_routes'] ?? [];

        if (! is_array($myRoutes) || ! isset($myRoutes['/'])) {
            return [];
        }

        $conflicts = [];
        $apps = AppModel::query()->enabled()->where('app_id', '!=', self::APP_ID)->get();

        foreach ($apps as $app) {
            $appManifest = is_array($app->manifest) ? $app->manifest : [];
            $routes = $appManifest['home_routes'] ?? [];

            if (! is_array($routes) || ! isset($routes['/'])) {
                continue;
            }

            if ($this->resolveAccessMode((string) $app->app_id, $appManifest) !== 'root') {
                continue;
            }

            $conflicts[] = [
                'path' => '/',
                'app_id' => (string) $app->app_id,
                'app' => (string) ($app->name ?: $app->app_id),
                'title' => is_string($routes['/']) ? $routes['/'] : '',
            ];
        }

        return $conflicts;
    }

    /**
     * 解析其他应用的访问模式
     *
     * 1. 优先读数据库配置项 app_{normalized}_access_mode；
     * 2. 未写库时回退其 manifest 中 access_settings 组的默认值；
     * 3. 既没有配置也没有声明访问设置的旧应用，视为固定占用根路径。
     *
     * @param  array<string, mixed>  $manifest
     */
    protected function resolveAccessMode(string $appId, array $manifest): string
    {
        $prefix = 'app_'.str_replace('.', '_', $appId).'_';
        $value = ConfigItem::where('code', $prefix.'access_mode')->value('value');

        if ($value !== null && $value !== '') {
            return (string) $value;
        }

        foreach (($manifest['config_groups'] ?? []) as $group) {
            if (($group['name'] ?? '') !== 'access_settings') {
                continue;
            }

            foreach (($group['items'] ?? []) as $item) {
                if (($item['name'] ?? '') === 'access_mode') {
                    return (string) ($item['value'] ?? 'path');
                }
            }
        }

        return 'root';
    }

    /**
     * 解析并校验域名列表
     *
     * @return array<int, string>|null 合法时返回规范化后的域名数组（可能为空），非法返回 null
     */
    protected function parseDomains(string $raw): ?array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return [];
        }

        $domains = [];

        foreach (preg_split('/[\s,，]+/u', $raw) ?: [] as $part) {
            $part = strtolower(trim($part));

            if ($part === '') {
                continue;
            }

            if (! preg_match(self::DOMAIN_PATTERN, $part)) {
                return null;
            }

            if (! in_array($part, $domains, true)) {
                $domains[] = $part;
            }
        }

        return $domains;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readManifest(): ?array
    {
        $manifestPath = base_path('app/Apps/CmsproImagetool/manifest.json');

        if (! is_file($manifestPath)) {
            return null;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        return is_array($manifest) ? $manifest : null;
    }

    protected function readConfigValue(string $key): string
    {
        $value = ConfigItem::where('code', self::CONFIG_PREFIX.$key)->value('value');

        if ($value !== null) {
            return (string) $value;
        }

        $default = config('apps.cmspro.imagetool.'.$key, '');

        if (is_bool($default)) {
            return $default ? '1' : '0';
        }

        return (string) $default;
    }

    /**
     * @param  array<string, int>  $groupMap
     */
    protected function saveConfigItem(string $key, string $value, array $groupMap): void
    {
        $code = self::CONFIG_PREFIX.$key;
        $item = ConfigItem::where('code', $code)->first();

        if ($item !== null) {
            $item->update(['value' => $value]);

            return;
        }

        $groupId = $groupMap[$key] ?? 0;

        if ($groupId <= 0) {
            Log::warning('[cmspro.imagetool][setting] 配置项所属分组未找到，跳过补建：'.$code);

            return;
        }

        ConfigItem::create([
            'group_id' => $groupId,
            'name' => $key,
            'code' => $code,
            'value' => $value,
            'type' => 'text',
            'sort' => 0,
            'status' => 1,
        ]);
    }

    /**
     * @return array<string, int>
     */
    protected function resolveConfigGroupMap(): array
    {
        $manifest = $this->readManifest();

        if ($manifest === null) {
            return [];
        }

        $normalizedAppId = str_replace('.', '_', self::APP_ID);
        $map = [];

        foreach ($manifest['config_groups'] ?? [] as $group) {
            $groupCode = 'app_'.$normalizedAppId.'_'.($group['name'] ?? '');
            $groupId = (int) ConfigGroup::where('code', $groupCode)->value('id');

            if ($groupId <= 0) {
                continue;
            }

            foreach ($group['items'] ?? [] as $item) {
                if (isset($item['name'])) {
                    $map[$item['name']] = $groupId;
                }
            }
        }

        return $map;
    }

    protected function normalizeSwitch(mixed $value): string
    {
        return in_array($value, ['on', 'true', true, 1, '1'], true) ? '1' : '0';
    }
}