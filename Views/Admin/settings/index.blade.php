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
        html, body { height: 100%; margin: 0; overflow: hidden; }
        *, *::before, *::after { box-sizing: border-box; }

        /* 表单页标准布局：内容区滚动 + 底部固定高度按钮栏（非 fixed 定位） */
        .layui-form { height: 100%; }
        .layui-form > .layui-row {
            height: calc(100vh - 52px);
            overflow-y: auto;
            padding: 15px;
            margin: 0;
        }

        .bottom {
            height: 52px;
            background: #fff;
            border-top: 1px solid #e6e6e6;
            text-align: right;
        }
        .bottom .button-container {
            display: inline-block;
            line-height: 52px;
            padding-right: 15px;
        }
        .bottom .button-container button { margin-left: 10px; }

        .it-group-title {
            font-size: 13px; font-weight: 600; color: #1f1f1f;
            padding-bottom: 10px; margin-bottom: 14px; border-bottom: 1px solid #e6e6e6;
        }
        .it-tip { font-size: 12px; color: #5f5f5f; line-height: 20px; margin-top: 4px; }
        .it-switch-tip { margin-left: 10px; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<form class="layui-form" lay-filter="settingForm">
    <div class="layui-row">
        <div class="layui-col-md12">
            <div class="layui-card-body layui-row">
                <div class="layui-col-md12">
                    <div class="it-group-title">压缩参数</div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">体积阈值</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="number" name="min_size_kb" value="{{ $configs['min_size_kb'] ?? '' }}"
                                   min="0" max="102400" lay-verify="required|number" class="layui-input">
                        </div>
                        <div class="layui-form-mid layui-word-aux">KB</div>
                        <div class="it-tip">只有体积大于等于该值的图片才会进入压缩候选，小图标不会被无谓重编码。</div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">WebP 质量</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="number" name="quality" value="{{ $configs['quality'] ?? '' }}"
                                   min="1" max="100" lay-verify="required|number" class="layui-input">
                        </div>
                        <div class="layui-form-mid layui-word-aux">1 - 100</div>
                        <div class="it-tip">默认 80，画质与体积较平衡；调到 90 以上体积会明显增长，70 以下细节损失可辨。</div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">最大像素数</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="number" name="max_pixels" value="{{ $configs['max_pixels'] ?? '' }}"
                                   min="10" max="100000" lay-verify="required|number" class="layui-input">
                        </div>
                        <div class="layui-form-mid layui-word-aux">万像素</div>
                        <div class="it-tip">超过该像素数的图片会被跳过，避免小内存机器上解码超大图时内存溢出。</div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">单次扫描上限</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="number" name="max_scan_items" value="{{ $configs['max_scan_items'] ?? '' }}"
                                   min="1" max="5000" lay-verify="required|number" class="layui-input">
                        </div>
                        <div class="layui-form-mid layui-word-aux">张</div>
                        <div class="it-tip">单次扫描最多生成的候选数，避免大站一次扫全表导致请求超时。</div>
                    </div>

                    <div class="it-group-title" style="margin-top:26px;">执行策略</div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">跳过已是 WebP</label>
                        <div class="layui-input-block">
                            <input type="checkbox" name="skip_webp" lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['skip_webp'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip">WebP 再转 WebP 只会掉画质不掉体积，建议保持开启。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">校正拍摄方向</label>
                        <div class="layui-input-block">
                            <input type="checkbox" name="keep_exif_orientation" lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['keep_exif_orientation'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip">重新编码会丢掉 EXIF，手机竖拍照片可能变成横躺。开启后按原始方向做像素变换。</div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">清理原始图片</label>
                        <div class="layui-input-block">
                            <input type="checkbox" name="delete_original" lay-skin="switch" lay-text="开启|关闭"
                                   {{ ($configs['delete_original'] ?? '0') === '1' ? 'checked' : '' }}>
                            <div class="it-tip" style="color:#ff5722;">
                                开启后压缩成功即删除原文件，节省磁盘但无法回滚。新建任务时仍可单独覆盖此项。
                            </div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">引用扫描范围</label>
                        <div class="layui-input-block">
                            <select name="scan_scope">
                                <option value="auto" {{ ($configs['scan_scope'] ?? 'auto') === 'auto' ? 'selected' : '' }}>
                                    按附件所属应用定位（推荐）
                                </option>
                                <option value="all" {{ ($configs['scan_scope'] ?? 'auto') === 'all' ? 'selected' : '' }}>
                                    全部应用数据表（慢，兜底）
                                </option>
                            </select>
                            <div class="it-tip">
                                按应用定位只扫描附件 app_id 对应的应用数据表；附件没有 app_id 时退回全部扫描。
                            </div>
                        </div>
                    </div>

                    <div class="layui-form-item">
                        <label class="layui-form-label">压缩目标格式</label>
                        <div class="layui-input-block">
                            <input type="text" value="WebP" class="layui-input layui-disabled" disabled style="width:160px;">
                            <div class="it-tip">当前版本固定输出 WebP，文件名主干与目录不变，仅扩展名改 .webp。</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bottom">
        <div class="button-container">
            <button type="button" class="layui-btn layui-btn-primary" id="btnReset">重置</button>
            <button type="submit" class="layui-btn" lay-submit lay-filter="save"
                    data-permission="cmspro.imagetool.setting">
                <i class="fa fa-save"></i> 保存设置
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

    form.on('submit(save)', function (data) {
        var btn = $(data.elem).prop('disabled', true);

        $.ajax({
            url: API + '/settings',
            type: 'PUT',
            data: data.field,
            success: function (res) {
                btn.prop('disabled', false);
                layer.msg(res.message || (res.code === 0 ? '保存成功' : '保存失败'), { icon: res.code === 0 ? 1 : 2 });
            },
            error: function (xhr) {
                btn.prop('disabled', false);
                layer.msg(failMessage(xhr, '保存失败'), { icon: 2 });
            }
        });

        return false;
    });

    $('#btnReset').on('click', function () {
        layer.confirm('放弃本次修改并重新载入已保存的设置？', { icon: 3 }, function (index) {
            layer.close(index);
            location.reload();
        });
    });
});
</script>
</body>
</html>
