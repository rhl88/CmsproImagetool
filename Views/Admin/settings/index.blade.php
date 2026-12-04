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
        .it-form-wrap { padding: 20px 24px 80px; }
        .it-tip { font-size: 12px; color: #8c98a4; line-height: 20px; margin-top: 4px; }
        .it-footer {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 99;
            padding: 12px 24px; background: #fff; border-top: 1px solid #eef0f2;
            text-align: right; box-shadow: 0 -2px 8px rgba(0,0,0,.03);
        }
        .it-group-title {
            font-size: 13px; font-weight: 600; color: #1f2d3d;
            padding-bottom: 10px; margin-bottom: 14px; border-bottom: 1px solid #eef0f2;
        }
        .layui-form-label { width: 130px; }
        .layui-input-block { margin-left: 160px; }
    </style>
</head>
<body>
<div class="it-form-wrap">
    <div class="layui-form" lay-filter="settingForm">
        <div class="it-group-title">压缩参数</div>

        <div class="layui-form-item">
            <label class="layui-form-label">体积阈值</label>
            <div class="layui-input-inline" style="width:160px;">
                <input type="number" name="min_size_kb" value="{{ $configs['min_size_kb'] }}"
                       min="0" max="102400" lay-verify="required|number" class="layui-input">
            </div>
            <div class="layui-form-mid layui-word-aux">KB</div>
            <div class="it-tip">只有体积大于等于该值的图片才会进入压缩候选，小图标不会被无谓重编码。</div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">WebP 质量</label>
            <div class="layui-input-inline" style="width:160px;">
                <input type="number" name="quality" value="{{ $configs['quality'] }}"
                       min="1" max="100" lay-verify="required|number" class="layui-input">
            </div>
            <div class="layui-form-mid layui-word-aux">1 - 100</div>
            <div class="it-tip">75 是通用推荐的画质与体积平衡点；90 以上体积会明显膨胀。</div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">最大像素数</label>
            <div class="layui-input-inline" style="width:160px;">
                <input type="number" name="max_pixels" value="{{ $configs['max_pixels'] }}"
                       min="10" max="100000" lay-verify="required|number" class="layui-input">
            </div>
            <div class="layui-form-mid layui-word-aux">万像素</div>
            <div class="it-tip">超过该像素数的图片会被跳过，避免小内存机器上解码超大图时内存溢出。</div>
        </div>

        <div class="it-group-title" style="margin-top:26px;">执行策略</div>

        <div class="layui-form-item">
            <label class="layui-form-label">跳过已是 WebP</label>
            <div class="layui-input-block">
                <input type="checkbox" name="skip_webp" lay-skin="switch" lay-text="开启|关闭"
                       {{ $configs['skip_webp'] === '1' ? 'checked' : '' }}>
                <div class="it-tip">WebP 再转 WebP 只会掉画质不掉体积，建议保持开启。</div>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">校正拍摄方向</label>
            <div class="layui-input-block">
                <input type="checkbox" name="keep_exif_orientation" lay-skin="switch" lay-text="开启|关闭"
                       {{ $configs['keep_exif_orientation'] === '1' ? 'checked' : '' }}>
                <div class="it-tip">重新编码会丢掉 EXIF，手机竖拍照片可能变成横躺。开启后按原始方向做像素变换。</div>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">清理原始图片</label>
            <div class="layui-input-block">
                <input type="checkbox" name="delete_original" lay-skin="switch" lay-text="开启|关闭"
                       {{ $configs['delete_original'] === '1' ? 'checked' : '' }}>
                <div class="it-tip" style="color:#d93026;">
                    开启后压缩成功即删除原文件，节省磁盘但无法回滚。新建任务时仍可单独覆盖此项。
                </div>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">引用扫描范围</label>
            <div class="layui-input-block">
                <select name="scan_scope">
                    <option value="auto" {{ $configs['scan_scope'] === 'auto' ? 'selected' : '' }}>
                        按附件所属应用定位（推荐）
                    </option>
                    <option value="all" {{ $configs['scan_scope'] === 'all' ? 'selected' : '' }}>
                        全部应用数据表（慢，兜底）
                    </option>
                </select>
                <div class="it-tip">
                    「按应用定位」只扫描该附件 app_id 对应的应用数据表；附件没有 app_id 时会退回全部扫描。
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

<div class="it-footer">
    <button type="button" class="layui-btn layui-btn-primary" id="btnReset">重置</button>
    <button type="button" class="layui-btn" id="btnSave">
        <i class="fa fa-save"></i> 保存设置
    </button>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form;
    var layer = layui.layer;
    var $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    $('#btnSave').on('click', function () {
        var btn = $(this).prop('disabled', true);

        var data = {
            min_size_kb: $('input[name=min_size_kb]').val(),
            quality: $('input[name=quality]').val(),
            max_pixels: $('input[name=max_pixels]').val(),
            scan_scope: $('select[name=scan_scope]').val(),
            delete_original: $('input[name=delete_original]').prop('checked') ? '1' : '0',
            skip_webp: $('input[name=skip_webp]').prop('checked') ? '1' : '0',
            keep_exif_orientation: $('input[name=keep_exif_orientation]').prop('checked') ? '1' : '0'
        };

        $.ajax({
            url: '/admin/cmspro/imagetool/api/settings',
            type: 'PUT',
            data: data,
            success: function (res) {
                btn.prop('disabled', false);
                layer.msg(res.message || (res.code === 0 ? '保存成功' : '保存失败'), { icon: res.code === 0 ? 1 : 2 });
            },
            error: function (xhr) {
                btn.prop('disabled', false);
                var msg = '保存失败';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                } else if (xhr.responseJSON && xhr.responseJSON.errors) {
                    msg = Object.values(xhr.responseJSON.errors)[0][0] || msg;
                }
                layer.msg(msg, { icon: 2 });
            }
        });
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
