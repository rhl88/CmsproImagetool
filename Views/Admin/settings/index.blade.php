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
    </style>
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
        setTimeout(function () { form.render(); }, 0);
    });

    form.on('submit(save)', function (data) {
        var btn = $(data.elem);
        var originalHtml = btn.html();
        btn.prop('disabled', true)
            .html('<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 保存中…');

        $.ajax({
            url: API + '/settings',
            type: 'PUT',
            data: data.field,
            success: function (res) {
                btn.prop('disabled', false).html(originalHtml);
                layer.msg(res.message || (res.code === 0 ? '保存成功' : '保存失败'), { icon: res.code === 0 ? 1 : 2 });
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
