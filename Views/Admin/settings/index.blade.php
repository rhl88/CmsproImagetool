<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>图片压缩设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        /* 表单标签统一防换行，保证各项标签对齐（it- 前缀避免样式冲突） */
        .it-settings-form .layui-form-label { white-space: nowrap; }
        /* Tab 内容与卡片边缘留出间距 */
        .it-settings-form .layui-tab-content { padding: 20px 0 5px; }
        /* 数字输入框收窄，避免占满整行 */
        .it-input-sm { width: 160px; }
        /* 字段说明：label 后问号图标，悬停用 layer.tips 展示，表单不再堆灰色小字 */
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        /* 底部操作条：与 NiurenInkblog 设置页一致的全宽 fixed 底栏 */
        .bottom-bar {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 99;
            height: 52px; background: var(--bg, #fff); border-top: 1px solid var(--border, #eee);
            text-align: right; line-height: 52px; padding-right: 20px;
            box-shadow: 0 -2px 8px rgba(0, 0, 0, 0.04);
        }
        .bottom-bar .layui-btn { margin-left: 10px; }
        .pear-container { padding-bottom: 64px; }
        /* 根路径冲突提示：红字展示占用根路径 / 的其他应用 */
        .it-conflict { color: #ff5722; line-height: 24px; padding: 4px 0; }
        .it-conflict b { font-weight: 600; }
    </style>
    @php
        // 前台工具默认值（后台未保存过时回退配置文件默认值，避免出现空白）
        $frontFormat = $configs['front_format'] ?? 'jpeg';
        $frontQuality = $configs['front_quality'] ?? '75';
        $frontResizeEnabled = ($configs['front_resize_enabled'] ?? '0') === '1';
        $frontResizeMode = $configs['front_resize_mode'] ?? 'scale';
        $frontScale = $configs['front_scale'] ?? '100';
        $frontWidth = $configs['front_width'] ?? '';
        $frontHeight = $configs['front_height'] ?? '';
        $accessMode = $configs['access_mode'] ?? 'path';
        $accessPath = $configs['access_path'] ?? 'pic-compress';
        $accessDomain = $configs['access_domain'] ?? '';
        $frontFormatOptions = [
            'jpeg' => 'JPG',
            'png' => 'PNG',
            'avif' => 'AVIF',
            'jxl' => 'JXL',
            'webp' => 'WEBP',
            'gif' => 'GIF',
            'webp animated' => '动态 WEBP',
            'apng' => 'APNG',
        ];
    @endphp
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">

<div class="layui-card">
    <div class="layui-card-header">图片压缩设置</div>
    <div class="layui-card-body">
        <form class="layui-form it-settings-form" lay-filter="settingForm" onsubmit="return false;">
            <div class="layui-tab layui-tab-brief" lay-filter="settingTabs">
                <ul class="layui-tab-title">
                    <li class="layui-this">压缩参数</li>
                    <li>执行策略</li>
                    <li>前台工具</li>
                    <li>访问设置</li>
                </ul>
                <div class="layui-tab-content">

                    {{-- 压缩参数 --}}
                    <div class="layui-tab-item layui-show">
                        <div class="layui-form-item">
                            <label class="layui-form-label">体积阈值<i class="layui-icon layui-icon-tips field-tips" data-tips="只有体积大于等于该值的图片才会进入压缩候选，小图标不会被无谓重编码"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="min_size_kb" name="min_size_kb"
                                           value="{{ $configs['min_size_kb'] ?? '' }}"
                                           min="0" max="102400" placeholder="请输入体积阈值"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                                <div class="layui-form-mid layui-word-aux">KB</div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">压缩质量<i class="layui-icon layui-icon-tips field-tips" data-tips="WebP 输出质量，默认 80，画质与体积较平衡；调到 90 以上体积会明显增长，70 以下细节损失可辨"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="quality" name="quality"
                                           value="{{ $configs['quality'] ?? '' }}"
                                           min="1" max="100" placeholder="请输入压缩质量"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                                <div class="layui-form-mid layui-word-aux">1 - 100</div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">最大像素数<i class="layui-icon layui-icon-tips field-tips" data-tips="超过该像素数的图片会被跳过，避免小内存机器上解码超大图时内存溢出"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="max_pixels" name="max_pixels"
                                           value="{{ $configs['max_pixels'] ?? '' }}"
                                           min="10" max="100000" placeholder="请输入最大像素数"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                                <div class="layui-form-mid layui-word-aux">万像素</div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">扫描上限<i class="layui-icon layui-icon-tips field-tips" data-tips="单次扫描最多生成的候选数，避免大站一次扫全表导致请求超时"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="max_scan_items" name="max_scan_items"
                                           value="{{ $configs['max_scan_items'] ?? '' }}"
                                           min="1" max="5000" placeholder="请输入扫描上限"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                                <div class="layui-form-mid layui-word-aux">张</div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">目标格式<i class="layui-icon layui-icon-tips field-tips" data-tips="当前版本固定输出 WebP，文件名主干与目录不变，仅扩展名改 .webp"></i></label>
                            <div class="layui-input-block">
                                <input type="text" id="target_format" value="WebP" class="layui-input layui-disabled it-input-sm"
                                       disabled>
                            </div>
                        </div>
                    </div>

                    {{-- 执行策略 --}}
                    <div class="layui-tab-item">
                        <div class="layui-form-item">
                            <label class="layui-form-label">跳过 WebP<i class="layui-icon layui-icon-tips field-tips" data-tips="已是 WebP 格式的图片不再重复压缩；WebP 再转 WebP 只会掉画质不掉体积，建议保持开启"></i></label>
                            <div class="layui-input-block">
                                <input type="checkbox" id="skip_webp" name="skip_webp" lay-skin="switch" lay-text="开启|关闭"
                                       {{ ($configs['skip_webp'] ?? '0') === '1' ? 'checked' : '' }}>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">拍摄方向<i class="layui-icon layui-icon-tips field-tips" data-tips="按 EXIF 校正手机竖拍照片的方向；重新编码会丢掉 EXIF，关闭后竖拍照片可能变成横躺"></i></label>
                            <div class="layui-input-block">
                                <input type="checkbox" id="keep_exif_orientation" name="keep_exif_orientation"
                                       lay-skin="switch" lay-text="开启|关闭"
                                       {{ ($configs['keep_exif_orientation'] ?? '0') === '1' ? 'checked' : '' }}>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">清理原图<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后压缩成功即删除原文件，节省磁盘但无法回滚；新建任务时仍可单独覆盖此项"></i></label>
                            <div class="layui-input-block">
                                <input type="checkbox" id="delete_original" name="delete_original"
                                       lay-skin="switch" lay-text="开启|关闭"
                                       {{ ($configs['delete_original'] ?? '0') === '1' ? 'checked' : '' }}>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">扫描范围<i class="layui-icon layui-icon-tips field-tips" data-tips="按应用定位只扫描附件 app_id 对应的应用数据表；附件没有 app_id 时退回全部扫描"></i></label>
                            <div class="layui-input-block">
                                <div style="width:260px;">
                                    <select id="scan_scope" name="scan_scope">
                                        <option value="auto" {{ ($configs['scan_scope'] ?? 'auto') === 'auto' ? 'selected' : '' }}>
                                            按附件所属应用定位（推荐）
                                        </option>
                                        <option value="all" {{ ($configs['scan_scope'] ?? 'auto') === 'all' ? 'selected' : '' }}>
                                            全部应用数据表（慢，兜底）
                                        </option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 前台工具：在线压缩页的默认格式 / 画质 / 尺寸设置默认值 --}}
                    <div class="layui-tab-item">
                        <div class="layui-form-item">
                            <label class="layui-form-label">默认格式<i class="layui-icon layui-icon-tips field-tips" data-tips="访客打开在线压缩工具时默认选中的输出格式；JPG、WebP、AVIF、JXL 受质量滑块影响，PNG / GIF / APNG 为无损或调色板输出"></i></label>
                            <div class="layui-input-block">
                                <div style="width:260px;">
                                    <select id="front_format" name="front_format">
                                        @foreach ($frontFormatOptions as $value => $label)
                                            <option value="{{ $value }}" {{ $frontFormat === $value ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">默认画质<i class="layui-icon layui-icon-tips field-tips" data-tips="在线压缩工具质量滑块的默认值，范围 50-100；数值越高画质越好、体积越大，推荐 75 左右"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="front_quality" name="front_quality"
                                           value="{{ $frontQuality }}"
                                           min="50" max="100" placeholder="50 - 100"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item">
                            <label class="layui-form-label">尺寸开关<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后，访客打开页面时「尺寸设置」默认处于打开状态，可直接按比例缩放或自定义宽高；关闭时访客需自行打开"></i></label>
                            <div class="layui-input-block">
                                <input type="checkbox" id="front_resize_enabled" name="front_resize_enabled"
                                       lay-skin="switch" lay-text="开启|关闭" lay-filter="frontResizeEnabled"
                                       {{ $frontResizeEnabled ? 'checked' : '' }}>
                            </div>
                        </div>

                        <div class="layui-form-item it-front-resize-item" @if (! $frontResizeEnabled) style="display:none" @endif>
                            <label class="layui-form-label">缩放模式<i class="layui-icon layui-icon-tips field-tips" data-tips="尺寸设置的默认调整方式：按比例缩放（整批图片统一按百分比缩放），或自定义尺寸（指定输出宽度与高度）"></i></label>
                            <div class="layui-input-block">
                                <div style="width:260px;">
                                    <select id="front_resize_mode" name="front_resize_mode">
                                        <option value="scale" {{ $frontResizeMode === 'scale' ? 'selected' : '' }}>按比例缩放</option>
                                        <option value="custom" {{ $frontResizeMode === 'custom' ? 'selected' : '' }}>自定义尺寸</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item it-front-resize-item" @if (! $frontResizeEnabled) style="display:none" @endif>
                            <label class="layui-form-label">默认比例<i class="layui-icon layui-icon-tips field-tips" data-tips="按比例缩放模式下的默认百分比，范围 1-500；100 表示保持原始尺寸，50 表示缩小到一半"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="front_scale" name="front_scale"
                                           value="{{ $frontScale }}"
                                           min="1" max="500" placeholder="1 - 500"
                                           lay-verify="required|number" autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item it-front-resize-item" @if (! $frontResizeEnabled) style="display:none" @endif>
                            <label class="layui-form-label">默认宽度<i class="layui-icon layui-icon-tips field-tips" data-tips="自定义尺寸模式下的默认宽度（像素），范围 0-9999；留空表示不预填，访客自行输入"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="front_width" name="front_width"
                                           value="{{ $frontWidth }}"
                                           min="0" max="9999" placeholder="留空表示不预填"
                                           autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item it-front-resize-item" @if (! $frontResizeEnabled) style="display:none" @endif>
                            <label class="layui-form-label">默认高度<i class="layui-icon layui-icon-tips field-tips" data-tips="自定义尺寸模式下的默认高度（像素），范围 0-9999；留空表示不预填，只填一边时前台会按原图比例自动计算另一边"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline it-input-sm">
                                    <input type="number" id="front_height" name="front_height"
                                           value="{{ $frontHeight }}"
                                           min="0" max="9999" placeholder="留空表示不预填"
                                           autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 访问设置：前台访问方式 --}}
                    <div class="layui-tab-item">
                        <div class="layui-form-item">
                            <label class="layui-form-label">访问模式<i class="layui-icon layui-icon-tips field-tips" data-tips="路径前缀：前台挂在 /路径前缀 下，与站点其他页面共存（推荐）；子域名绑定：前台独占指定域名根路径；根路径：前台占用站点根路径 /，仅当根路径未被其他应用占用时可用"></i></label>
                            <div class="layui-input-block">
                                <div style="width:260px;">
                                    <select id="access_mode" name="access_mode" lay-filter="accessMode">
                                        <option value="path" {{ $accessMode === 'path' ? 'selected' : '' }}>路径前缀（推荐）</option>
                                        <option value="domain" {{ $accessMode === 'domain' ? 'selected' : '' }}>子域名绑定</option>
                                        <option value="root" {{ $accessMode === 'root' ? 'selected' : '' }}>根路径</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item" id="access-path-item" @if ($accessMode !== 'path') style="display:none" @endif>
                            <label class="layui-form-label">路径前缀<i class="layui-icon layui-icon-tips field-tips" data-tips="访问模式为路径前缀时生效，如填 pic-compress 则前台地址为 https://站点域名/pic-compress；只能包含字母、数字、短横线和下划线，且以字母或数字开头"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline" style="width:260px;">
                                    <input type="text" id="access_path" name="access_path"
                                           value="{{ $accessPath }}"
                                           maxlength="50" placeholder="如 pic-compress"
                                           autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item" id="access-domain-item" @if ($accessMode !== 'domain') style="display:none" @endif>
                            <label class="layui-form-label">绑定域名<i class="layui-icon layui-icon-tips field-tips" data-tips="访问模式为子域名绑定时生效，填写完整域名（如 pic.example.com），多个域名用英文逗号分隔；请先将域名解析到本站并在服务器绑定该域名"></i></label>
                            <div class="layui-input-block">
                                <div class="layui-input-inline" style="width:320px;">
                                    <input type="text" id="access_domain" name="access_domain"
                                           value="{{ $accessDomain }}"
                                           maxlength="500" placeholder="如 pic.example.com，多个用英文逗号分隔"
                                           autocomplete="off" class="layui-input">
                                </div>
                            </div>
                        </div>

                        <div class="layui-form-item" id="root-conflict-item" style="display:none">
                            <label class="layui-form-label">访问冲突</label>
                            <div class="layui-input-block">
                                <div id="root-conflict" class="it-conflict"></div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        {{-- 底部操作条：全宽 fixed 底栏，按钮置于 form 内保证 data.field 可收集 --}}
        <div class="bottom-bar">
            <button type="reset" class="layui-btn layui-btn-primary">
                <i class="layui-icon layui-icon-refresh"></i> 清空
            </button>
            <button type="button" class="layui-btn layui-btn-normal" lay-submit lay-filter="save"
                    data-permission="cmspro.imagetool.setting">
                <i class="layui-icon layui-icon-ok"></i> 保存设置
            </button>
        </div>
    </form>
    </div>
</div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form;
    var layer = layui.layer;
    var $ = layui.jquery;

    var API = '/admin/cmspro/imagetool/api';

    // 规范 5.2.3 强制：页面初始化后显式渲染全部表单控件（开关 / 下拉），不依赖自动渲染
    form.render();

    /* 字段说明：悬停问号图标展示字段说明，离开即关闭；tips 文案来自 label 内 data-tips 属性 */
    $('.it-settings-form').on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 2000 }, function () {
                    window.location.href = '/admin/login';
                });
            },
            403: function () {
                layer.msg('无操作权限，请联系管理员授权', { icon: 2 });
            }
        }
    });

    // 统一解析失败响应：message 优先，其次取校验错误明细 data 的第一个字段
    function failMessage(xhr, fallback) {
        var body = xhr.responseJSON;
        if (!body) {
            try { body = JSON.parse(xhr.responseText); } catch (e) { body = null; }
        }
        if (body && body.message) {
            if (body.data && typeof body.data === 'object') {
                var first = Object.keys(body.data)[0];
                if (first && body.data[first] && body.data[first][0]) {
                    return body.data[first][0];
                }
            }
            return body.message;
        }
        return fallback;
    }

    // 无权限时直接隐藏保存按钮
    if (typeof window.hasPermission !== 'function' || !window.hasPermission('cmspro.imagetool.setting')) {
        $('button[data-permission="cmspro.imagetool.setting"]').hide();
    }

    // 原生 reset 只还原 input，Layui 渲染出的 switch/select 外观需重新渲染才会同步
    $('form.layui-form').on('reset', function () {
        setTimeout(function () {
            form.render();
            syncFrontResize();
            syncAccessMode();
        }, 0);
    });

    /* ===== 前台工具：尺寸开关控制「缩放模式 / 默认比例 / 默认宽度 / 默认高度」显隐 ===== */
    function syncFrontResize() {
        var on = $('#front_resize_enabled').is(':checked');
        $('.it-front-resize-item').toggle(on);
    }

    form.on('switch(frontResizeEnabled)', function () {
        syncFrontResize();
    });

    /* ===== 访问设置：按访问模式显示对应字段，切到根路径时检测冲突 ===== */
    var rootConflict = [];

    function renderRootConflict(list) {
        rootConflict = list || [];
        var $box = $('#root-conflict');
        var $item = $('#root-conflict-item');
        if (!rootConflict.length) {
            $box.html('');
            $item.hide();
            return;
        }
        var names = [];
        $.each(rootConflict, function (i, c) {
            names.push('「' + c.app + '」（' + c.path + (c.title ? ' · ' + c.title : '') + '）');
        });
        $box.html('根路径 / 已被以下应用占用：<br><b>' + names.join('<br>') + '</b><br>请先将对方应用改为路径前缀或子域名绑定，或为图片压缩选择其他访问方式。');
        $item.show();
    }

    function loadRootConflict(callback) {
        $.ajax({
            url: API + '/settings',
            type: 'GET',
            success: function (res) {
                var list = (res && res.data && res.data.root_conflict) ? res.data.root_conflict : [];
                renderRootConflict(list);
                if (typeof callback === 'function') { callback(list); }
            },
            error: function () {
                renderRootConflict([]);
                if (typeof callback === 'function') { callback([]); }
            }
        });
    }

    function syncAccessMode() {
        var mode = $('#access_mode').val();
        $('#access-path-item').toggle(mode === 'path');
        $('#access-domain-item').toggle(mode === 'domain');
        if (mode === 'root') {
            loadRootConflict();
        } else {
            $('#root-conflict-item').hide();
            $('#root-conflict').html('');
            rootConflict = [];
        }
    }

    form.on('select(accessMode)', function () {
        syncAccessMode();
    });

    // 页面初始化时同步一次显隐（防止后台已保存为根路径时未展示冲突）
    syncFrontResize();
    syncAccessMode();

    form.on('submit(save)', function (data) {
        // 访问模式为根路径且存在冲突时直接拦截保存
        if ($('#access_mode').val() === 'root' && rootConflict.length) {
            layer.msg('根路径 / 已被其他应用占用，请先处理冲突或改用其他访问方式', { icon: 2 });
            return false;
        }

        var btn = $(data.elem);
        var originalHtml = btn.html();

        // 收集表单字段；checkbox switch 未勾选时 Layui 不会提交，显式补 '0'
        var payload = $.extend({}, data.field);
        @foreach (['delete_original', 'skip_webp', 'keep_exif_orientation', 'front_resize_enabled'] as $switchKey)
        payload['{{ $switchKey }}'] = $('#' + '{{ $switchKey }}').is(':checked') ? '1' : '0';
        @endforeach

        btn.prop('disabled', true)
            .html('<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 保存中…');

        $.ajax({
            url: API + '/settings',
            type: 'PUT',
            data: payload,
            success: function (res) {
                btn.prop('disabled', false).html(originalHtml);
                if (res && res.code === 0) {
                    layer.msg(res.message || '保存成功', { icon: 1 });
                    return;
                }
                if (res && res.data && res.data.conflicts) {
                    renderRootConflict(res.data.conflicts);
                }
                var failText = (res && res.data && typeof res.data === 'object' && !Array.isArray(res.data) && !res.data.conflicts)
                    ? (function () {
                        var first = Object.keys(res.data)[0];
                        return first && res.data[first] && res.data[first][0] ? res.data[first][0] : null;
                    })()
                    : null;
                layer.msg(failText || (res && res.message) || '保存失败', { icon: 2, time: 3000 });
            },
            error: function (xhr) {
                btn.prop('disabled', false).html(originalHtml);
                layer.msg(failMessage(xhr, '保存失败'), { icon: 2 });
            }
        });

        return false;
    });
});
</script>
</body>
</html>
