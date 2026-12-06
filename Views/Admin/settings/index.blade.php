<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>图片压缩设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        /* 应用设置页（视图规范 3.5）：整页滚动 + fixed 底部保存栏 */
        .settings-wrap {
            padding: 15px 15px 70px;
        }

        /* 底部固定保存栏：始终可见，52px 高、顶部 1px 浅灰分隔线、白底（视图规范 3.5） */
        .bottom-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 52px;
            background: #fff;
            border-top: 1px solid #e6e6e6;
            text-align: right;
            z-index: 999;
        }
        .bottom-bar .button-container {
            display: inline-block;
            line-height: 52px;
            padding-right: 15px;
        }
        .bottom-bar .button-container button {
            margin-left: 10px;
            min-width: 120px;
        }

        /* Tab 标题与内容间距微调（Layui tab-brief 默认样式之上） */
        .layui-tab-title { padding-left: 5px; }
        .layui-tab-content { padding: 15px 5px 0; }

        /* 表单标签单行显示，防止长标签换行；超长内容向左溢出，不覆盖 Layui 默认 width（视图规范 3.3） */
        .layui-form-label { white-space: nowrap; }

        /* 字段说明：清掉前面 float 的输入框与单位，另起一行并与输入框左对齐 */
        .it-tip {
            clear: both;
            margin-top: 5px;
            font-size: 12px;
            line-height: 20px;
            color: #5f5f5f;
        }
        .it-tip .fa {
            margin-right: 5px;
        }
        .it-tip.danger { color: #ff5722; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<form class="layui-form" lay-filter="settingForm" onsubmit="return false;">
    <div class="settings-wrap">
        <div class="layui-tab layui-tab-brief" lay-filter="settingTabs">
            <ul class="layui-tab-title">
                <li class="layui-this">压缩参数</li>
                <li>执行策略</li>
            </ul>
            <div class="layui-tab-content">

                <!-- Tab 1：压缩参数 -->
                <div class="layui-tab-item layui-show">
                    <div class="layui-form-item">
                        <label class="layui-form-label" for="min_size_kb">体积阈值</label>
                        <div class="layui-input-block">
                            <div class="layui-input-inline" style="width:160px;">
                                <input type="number" id="min_size_kb" name="min_size_kb"
                                       value="{{ $configs['min_size_kb'] ?? '' }}"
                                       min="0" max="102400" placeholder="请输入体积阈值"
                                       lay-verify="required|number" autocomplete="off" class="layui-input">
                            </div>
                            <div class="layui-form-mid layui-word-aux">KB</div>
                            <div class="it-tip">只有体积大于等于该值的图片才会进入压缩候选，小图标不会被无谓重编码。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="quality">压缩质量</label>
                        <div class="layui-input-block">
                            <div class="layui-input-inline" style="width:160px;">
                                <input type="number" id="quality" name="quality"
                                       value="{{ $configs['quality'] ?? '' }}"
                                       min="1" max="100" placeholder="请输入压缩质量"
                                       lay-verify="required|number" autocomplete="off" class="layui-input">
                            </div>
                            <div class="layui-form-mid layui-word-aux">1 - 100</div>
                            <div class="it-tip">WebP 输出质量，默认 80，画质与体积较平衡；调到 90 以上体积会明显增长，70 以下细节损失可辨。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="max_pixels">最大像素数</label>
                        <div class="layui-input-block">
                            <div class="layui-input-inline" style="width:160px;">
                                <input type="number" id="max_pixels" name="max_pixels"
                                       value="{{ $configs['max_pixels'] ?? '' }}"
                                       min="10" max="100000" placeholder="请输入最大像素数"
                                       lay-verify="required|number" autocomplete="off" class="layui-input">
                            </div>
                            <div class="layui-form-mid layui-word-aux">万像素</div>
                            <div class="it-tip">超过该像素数的图片会被跳过，避免小内存机器上解码超大图时内存溢出。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="max_scan_items">扫描上限</label>
                        <div class="layui-input-block">
                            <div class="layui-input-inline" style="width:160px;">
                                <input type="number" id="max_scan_items" name="max_scan_items"
                                       value="{{ $configs['max_scan_items'] ?? '' }}"
                                       min="1" max="5000" placeholder="请输入扫描上限"
                                       lay-verify="required|number" autocomplete="off" class="layui-input">
                            </div>
                            <div class="layui-form-mid layui-word-aux">张</div>
                            <div class="it-tip">单次扫描最多生成的候选数，避免大站一次扫全表导致请求超时。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="target_format">目标格式</label>
                        <div class="layui-input-block">
                            <input type="text" id="target_format" value="WebP" class="layui-input layui-disabled"
                                   disabled style="width:160px;">
                            <div class="it-tip">当前版本固定输出 WebP，文件名主干与目录不变，仅扩展名改 .webp。</div>
                        </div>
                    </div>
                </div>

                <!-- Tab 2：执行策略 -->
                <div class="layui-tab-item">
                    <div class="layui-form-item">
                        <label class="layui-form-label" for="skip_webp">跳过 WebP</label>
                        <div class="layui-input-block">
                            <input type="checkbox" id="skip_webp" name="skip_webp" lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['skip_webp'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip">已是 WebP 格式的图片不再重复压缩；WebP 再转 WebP 只会掉画质不掉体积，建议保持开启。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="keep_exif_orientation">拍摄方向</label>
                        <div class="layui-input-block">
                            <input type="checkbox" id="keep_exif_orientation" name="keep_exif_orientation"
                                   lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['keep_exif_orientation'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip">按 EXIF 校正手机竖拍照片的方向；重新编码会丢掉 EXIF，关闭后竖拍照片可能变成横躺。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="delete_original">清理原图</label>
                        <div class="layui-input-block">
                            <input type="checkbox" id="delete_original" name="delete_original"
                                   lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['delete_original'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip danger"><i class="fa fa-exclamation-triangle"></i>开启后压缩成功即删除原文件，节省磁盘但无法回滚。新建任务时仍可单独覆盖此项。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label" for="scan_scope">扫描范围</label>
                        <div class="layui-input-block">
                            <select id="scan_scope" name="scan_scope" style="width:260px;">
                                <option value="auto" {{ ($configs['scan_scope'] ?? 'auto') === 'auto' ? 'selected' : '' }}>
                                    按附件所属应用定位（推荐）
                                </option>
                                <option value="all" {{ ($configs['scan_scope'] ?? 'auto') === 'all' ? 'selected' : '' }}>
                                    全部应用数据表（慢，兜底）
                                </option>
                            </select>
                            <div class="it-tip">按应用定位只扫描附件 app_id 对应的应用数据表；附件没有 app_id 时退回全部扫描。</div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <div class="bottom-bar">
        <div class="button-container">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save"
                    data-permission="cmspro.imagetool.setting">
                <i class="layui-icon layui-icon-ok"></i> 保存设置
            </button>
            <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">
                <i class="layui-icon layui-icon-refresh"></i> 清空
            </button>
        </div>
    </div>
</form>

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
