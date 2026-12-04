<?php

namespace App\Apps\CmsproImagetool\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 图片压缩 · 后台设置
 *
 * 遵循应用开发文档「后台设置页面开发」规范：
 * 1. 白名单：只处理 ALLOWED_KEYS 中的键，禁止 $request->all() 直接落库；
 * 2. group_id 用 manifest 声明的真实分组 ID 解析，写 0 会触发唯一索引冲突；
 * 3. switch 未勾选时浏览器不提交，必须显式兜底为 '0'。
 */
class SettingController extends Controller
{
    private const APP_ID = 'cmspro.imagetool';

    private const CONFIG_PREFIX = 'app_cmspro_imagetool_';

    private const ALLOWED_KEYS = [
        'min_size_kb',
        'quality',
        'delete_original',
        'max_pixels',
        'max_scan_items',
        'skip_webp',
        'keep_exif_orientation',
        'scan_scope',
    ];

    private const SWITCH_KEYS = [
        'delete_original',
        'skip_webp',
        'keep_exif_orientation',
    ];

    private const SCAN_SCOPES = ['auto', 'all'];

    public function index()
    {
        $configs = [];

        foreach (self::ALLOWED_KEYS as $key) {
            $configs[$key] = $this->readConfigValue($key);
        }

        return view('cmspro.imagetool::Admin.settings.index', compact('configs'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'min_size_kb' => 'required|integer|min:0|max:102400',
            'quality' => 'required|integer|min:1|max:100',
            'max_pixels' => 'required|integer|min:10|max:100000',
            'max_scan_items' => 'required|integer|min:1|max:5000',
            'scan_scope' => 'required|string|in:'.implode(',', self::SCAN_SCOPES),
            'delete_original' => 'nullable',
            'skip_webp' => 'nullable',
            'keep_exif_orientation' => 'nullable',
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
        ]);

        foreach (self::SWITCH_KEYS as $key) {
            $validated[$key] = $this->normalizeSwitch($validated[$key] ?? null);
        }

        $groupMap = $this->resolveConfigGroupMap();

        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $this->saveConfigItem($key, (string) $validated[$key], $groupMap);
        }

        return ApiResponse::success(null, '设置保存成功');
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
        $manifestPath = base_path('app/Apps/CmsproImagetool/manifest.json');

        if (! is_file($manifestPath)) {
            return [];
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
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
