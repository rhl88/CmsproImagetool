<?php

namespace App\Apps\CmsproImagetool\Controllers\Home;

use App\Apps\CmsproImagetool\Services\PublicSiteHeaderService;
use App\Apps\CmsproImagetool\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 前台 · 在线图片压缩工具页
 *
 * 前台页面：顶部主站导航与前台账号登录/状态栏 + 图片压缩工具本体与使用说明，
 * 不加载站点页脚 / FAQ / 外链菜单。
 * 图片压缩全部在浏览器本地完成，服务端只负责渲染页面并从后台设置注入默认参数：
 * - 输出格式、默认画质、尺寸设置默认开关 / 模式 / 比例 / 宽高
 * - 页面底部输出系统统计代码 site_analytics（与其他前台应用一致）
 */
class ToolController extends Controller
{
    /**
     * 输出格式选项
     *
     * value 必须与 Assets/js/app.js 中的 FORMATS 常量保持一致；
     * id 用作单选框 DOM 标识（动态 WEBP 的 value 含空格，不能直接当 id）。
     */
    public const FORMATS = [
        ['value' => 'jpeg', 'label' => 'JPG', 'id' => 'jpeg'],
        ['value' => 'png', 'label' => 'PNG', 'id' => 'png'],
        ['value' => 'avif', 'label' => 'AVIF', 'id' => 'avif'],
        ['value' => 'jxl', 'label' => 'JXL', 'id' => 'jxl'],
        ['value' => 'webp', 'label' => 'WEBP', 'id' => 'webp'],
        ['value' => 'gif', 'label' => 'GIF', 'id' => 'gif'],
        ['value' => 'webp animated', 'label' => '动态 WEBP', 'id' => 'webp-animated'],
        ['value' => 'apng', 'label' => 'APNG', 'id' => 'apng'],
    ];

    /**
     * 渲染在线压缩工具页
     */
    public function index(Request $request, SettingsService $settings, PublicSiteHeaderService $siteHeader)
    {
        $allowedFormats = array_column(self::FORMATS, 'value');
        $format = (string) $settings->string('front_format', 'jpeg');
        if (! in_array($format, $allowedFormats, true)) {
            $format = 'jpeg';
        }

        $frontConfig = [
            'format' => $format,
            'quality' => max(50, min(100, $settings->int('front_quality', 75))),
            'resizeEnabled' => $settings->bool('front_resize_enabled', false),
            'resizeMode' => $settings->string('front_resize_mode', 'scale') === 'custom' ? 'custom' : 'scale',
            'scale' => max(1, min(500, $settings->int('front_scale', 100))),
            'width' => $this->normalizeDim($settings->get('front_width')),
            'height' => $this->normalizeDim($settings->get('front_height')),
        ];

        $appPath = base_path('app/Apps/CmsproImagetool');
        $assetVersion = (string) max(
            @filemtime($appPath.'/Assets/css/app.css') ?: 0,
            @filemtime($appPath.'/Assets/js/app.js') ?: 0
        );

        return view('cmspro.imagetool::Home.index', [
            'frontConfig' => $frontConfig,
            'formats' => self::FORMATS,
            'siteName' => (string) (ConfigItem::where('code', 'site_name')->value('value') ?: 'CmsPro'),
            'siteAnalytics' => (string) (ConfigItem::where('code', 'site_analytics')->value('value') ?: ''),
            'assetVersion' => $assetVersion,
            'assetBase' => asset('apps/cmspro.imagetool/js/vendor'),
            'siteBar' => $siteHeader->build($request, Auth::guard('web')->user()),
        ]);
    }

    /**
     * 默认宽高只输出正整数（空 / 0 / 非数字一律视为留空）
     */
    protected function normalizeDim(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '';
        }

        $number = (int) $value;

        return $number > 0 ? (string) min($number, 9999) : '';
    }
}