<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>图片压缩工作台</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .it-step-title { font-size: 14px; font-weight: 600; color: #1f2d3d; }
        .it-step-title .num {
            display: inline-block; width: 20px; height: 20px; line-height: 20px;
            text-align: center; border-radius: 50%; background: #16baaa; color: #fff;
            font-size: 12px; margin-right: 6px;
        }
        .it-env { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
        .it-env-item {
            flex: 0 0 auto; padding: 8px 14px; border-radius: 4px; background: #f7f9fa;
            border: 1px solid #eef0f2; font-size: 13px; color: #576b95;
        }
        .it-env-item b { color: #1f2d3d; font-weight: 600; }
        .it-env-item.bad { background: #fff1f0; border-color: #ffd6d4; color: #d93026; }
        .it-env-item.warn { background: #fffbe6; border-color: #ffefb3; color: #b8860b; }
        .it-stats { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        .it-stat {
            flex: 1 1 160px; padding: 14px 16px; border-radius: 6px; background: #fff;
            border: 1px solid #eef0f2; box-shadow: 0 1px 2px rgba(0,0,0,.02);
        }
        .it-stat .label { font-size: 12px; color: #8c98a4; }
        .it-stat .value { font-size: 20px; font-weight: 600; color: #1f2d3d; margin-top: 4px; }
        .it-stat .value small { font-size: 12px; font-weight: 400; color: #8c98a4; margin-left: 4px; }
        .it-progress-wrap { margin: 12px 0; }
        .it-progress-text { font-size: 12px; color: #8c98a4; margin-top: 6px; }
        .it-badge {
            display: inline-block; padding: 1px 8px; border-radius: 10px;
            font-size: 12px; line-height: 18px;
        }
        .it-badge.pending { background: #f2f3f5; color: #6b7684; }
        .it-badge.ready { background: #e8f3ff; color: #1668dc; }
        .it-badge.skipped { background: #fff7e6; color: #d48806; }
        .it-badge.failed { background: #fff1f0; color: #d93026; }
        .it-badge.done { background: #e8ffea; color: #12a150; }
        .it-badge.rolled_back { background: #f2f3f5; color: #6b7684; }
        .it-ref { font-size: 12px; color: #576b95; cursor: help; }
        .it-warn {
            padding: 10px 14px; border-radius: 4px; background: #fffbe6;
            border: 1px solid #ffe58f; color: #876800; font-size: 13px; margin-bottom: 12px;
        }
        .it-danger {
            padding: 10px 14px; border-radius: 4px; background: #fff1f0;
            border: 1px solid #ffccc7; color: #a8071a; font-size: 13px; margin-bottom: 12px;
        }
        .it-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .it-toolbar .spacer { flex: 1; }
        .it-muted { color: #8c98a4; font-size: 12px; }
    </style>
</head>
<body>
<div class="pear-container">

    <div class="layui-card">
        <div class="layui-card-header">
            <span class="it-step-title"><span class="num">1</span>环境与压缩参数</span>
        </div>
        <div class="layui-card-body">
            <div class="it-env" id="envBox">
                <span class="it-muted">正在检测环境…</span>
            </div>

            <div class="it-stats" id="statsBox"></div>

            <div class="layui-form" lay-filter="paramForm">
                <div class="layui-form-item">
                    <div class="layui-inline">
                        <label class="layui-form-label">体积阈值</label>
                        <div class="layui-input-inline" style="width:130px;">
                            <input type="number" name="min_size_kb" id="minSizeKb" value="200" min="0" class="layui-input">
                        </div>
                        <div class="layui-form-mid layui-word-aux">KB 以上才压缩</div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">WebP 质量</label>
                        <div class="layui-input-inline" style="width:100px;">
                            <input type="number" name="quality" id="quality" value="80" min="1" max="100" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">扫描范围</label>
                        <div class="layui-input-inline" style="width:190px;">
                            <select name="scan_scope" id="scanScope">
                                <option value="auto">按附件所属应用定位</option>
                                <option value="all">全部应用数据表</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <div class="layui-inline">
                        <label class="layui-form-label">选项</label>
                        <div class="layui-input-inline" style="width:auto;">
                            <input type="checkbox" name="skip_webp" lay-skin="primary" title="跳过已是 WebP 的图片" checked>
                            <input type="checkbox" name="keep_exif_orientation" lay-skin="primary" title="校正手机拍摄方向" checked>
                            <input type="checkbox" name="delete_original" lay-skin="primary" title="压缩成功后清理原图">
                        </div>
                    </div>
                </div>
                <div class="layui-form-item" style="margin-bottom:0;">
                    <div class="it-toolbar">
                        <button type="button" class="layui-btn" id="btnScan">
                            <i class="fa fa-search"></i> 扫描候选
                        </button>
                        <span class="it-muted">扫描只读附件表，不会改动任何文件</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="layui-card" id="stepPreflight" style="display:none;">
        <div class="layui-card-header">
            <span class="it-step-title"><span class="num">2</span>预检</span>
        </div>
        <div class="layui-card-body">
            <div id="preflightNotice"></div>
            <div class="it-toolbar" style="margin-bottom:12px;">
                <button type="button" class="layui-btn layui-btn-normal" id="btnPreflight">
                    <i class="fa fa-shield"></i> 开始预检
                </button>
                <span class="it-muted" id="preflightHint">预检会逐个检查文件、目标路径冲突，并按应用 ID 扫描业务数据里的图片引用</span>
            </div>
            <div class="it-progress-wrap" id="preflightProgressWrap" style="display:none;">
                <div class="layui-progress layui-progress-big" lay-showpercent="true" lay-filter="preflightProgress">
                    <div class="layui-progress-bar layui-bg-blue" lay-percent="0%"></div>
                </div>
                <div class="it-progress-text" id="preflightProgressText"></div>
            </div>
        </div>
    </div>

    <div class="layui-card" id="stepExecute" style="display:none;">
        <div class="layui-card-header">
            <span class="it-step-title"><span class="num">3</span>执行压缩</span>
        </div>
        <div class="layui-card-body">
            <div id="executeNotice"></div>
            <div class="it-toolbar" style="margin-bottom:12px;">
                <button type="button" class="layui-btn layui-btn-danger" id="btnExecute">
                    <i class="fa fa-compress"></i> 开始压缩
                </button>
                <button type="button" class="layui-btn layui-btn-primary" id="btnStop" style="display:none;">暂停</button>
                <button type="button" class="layui-btn layui-btn-primary" id="btnCancel">取消任务</button>
                <span class="spacer"></span>
                <span class="it-muted" id="executeSummary"></span>
            </div>
            <div class="it-progress-wrap" id="executeProgressWrap" style="display:none;">
                <div class="layui-progress layui-progress-big" lay-showpercent="true" lay-filter="execProgress">
                    <div class="layui-progress-bar layui-bg-green" lay-percent="0%"></div>
                </div>
                <div class="it-progress-text" id="executeProgressText"></div>
            </div>
        </div>
    </div>

    <div class="layui-card" id="stepItems" style="display:none;">
        <div class="layui-card-header">
            <span class="it-step-title">压缩明细</span>
        </div>
        <div class="layui-card-body">
            <table id="itemTable" lay-filter="itemTable"></table>
        </div>
    </div>

</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery', 'element'], function () {
    var table = layui.table;
    var form = layui.form;
    var layer = layui.layer;
    var element = layui.element;
    var $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    var API = '/admin/cmspro/imagetool/api';
    var currentTaskId = 0;
    var preflightRunning = false;
    var executeRunning = false;
    var stopRequested = false;
    var tableIns = null;

    function fmtSize(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    // ==================== 环境与家底 ====================
    function loadEnv() {
        $.get(API + '/env', function (res) {
            if (res.code !== 0) { return; }
            var d = res.data;
            var diag = d.diagnostics;

            var items = [
                ['GD 扩展', diag.gd, diag.gd],
                ['WebP 编码', diag.webp_encode, diag.webp_encode],
                ['JPEG 解码', diag.jpeg, diag.jpeg],
                ['PNG 解码', diag.png, diag.png],
                ['BMP 解码', diag.bmp, diag.bmp],
                ['EXIF 扩展', diag.exif_extension, null, diag.exif_extension ? '' : '未安装（应用自解析方向）'],
                ['内存上限', true, null, diag.memory_limit]
            ];

            var html = items.map(function (it) {
                var label = it[0], ok = it[1], isBool = it[2], extra = it[3];
                var cls = '';
                if (isBool === false) cls = 'bad';
                else if (extra && String(extra).indexOf('未安装') === 0) cls = 'warn';
                var val = isBool === false ? '不可用' : (isBool === true ? (extra || '可用') : (extra || ''));
                if (extra && String(extra).indexOf('未安装') === 0) val = extra;
                return '<div class="it-env-item ' + cls + '">' + label + '：<b>' + val + '</b></div>';
            }).join('');

            $('#envBox').html(html);

            var stats = d.stats;
            $('#statsBox').html(
                statCard('图片附件', stats.image_total, '张', fmtSize(stats.image_bytes))
                + statCard('超阈值候选', stats.candidate_total, '张', fmtSize(stats.candidate_bytes))
                + statCard('应用数据表', d.app_tables, '张', '引用扫描范围')
            );

            $('#minSizeKb').val(d.defaults.min_size_kb);
            $('#quality').val(d.defaults.quality);
            $('#scanScope').val(d.defaults.scan_scope);
            $('input[name=delete_original]').prop('checked', d.defaults.delete_original === 1);
            $('input[name=skip_webp]').prop('checked', d.defaults.skip_webp === 1);
            $('input[name=keep_exif_orientation]').prop('checked', d.defaults.keep_exif_orientation === 1);
            form.render();
        });
    }

    function statCard(label, value, unit, sub) {
        return '<div class="it-stat"><div class="label">' + label + '</div>'
            + '<div class="value">' + value + '<small>' + unit + '</small></div>'
            + '<div class="label" style="margin-top:6px;">' + (sub || '') + '</div></div>';
    }

    // ==================== 步骤 1：扫描 ====================
    $('#btnScan').on('click', function () {
        var btn = $(this).prop('disabled', true).text('扫描中…');

        $.post(API + '/scan', {
            min_size_kb: $('#minSizeKb').val(),
            quality: $('#quality').val(),
            scan_scope: $('#scanScope').val(),
            skip_webp: $('input[name=skip_webp]').prop('checked') ? 1 : 0,
            delete_original: $('input[name=delete_original]').prop('checked') ? 1 : 0
        }, function (res) {
            btn.prop('disabled', false).html('<i class="fa fa-search"></i> 扫描候选');

            if (res.code !== 0) {
                layer.msg(res.message || '扫描失败', { icon: 2 });
                return;
            }

            currentTaskId = res.data.task_id;
            layer.msg(res.message || '扫描完成', { icon: 1 });

            $('#stepPreflight').show();
            $('#stepExecute').show();
            $('#stepItems').show();
            $('#preflightHint').text('共 ' + res.data.total + ' 个候选，点击开始预检');
            $('#executeNotice').html('');
            $('#executeSummary').text('尚未开始');
            renderItemTable();
            loadItems();
        }).fail(function () {
            btn.prop('disabled', false).html('<i class="fa fa-search"></i> 扫描候选');
            layer.msg('扫描请求失败', { icon: 2 });
        });
    });

    // ==================== 步骤 2：预检（分批） ====================
    $('#btnPreflight').on('click', function () {
        if (preflightRunning || !currentTaskId) { return; }
        preflightRunning = true;
        $(this).prop('disabled', true).text('预检中…');
        $('#preflightProgressWrap').show();

        var total = 0, processed = 0;

        function step() {
            $.post(API + '/preflight', { task_id: currentTaskId, limit: 10 }, function (res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '预检失败', { icon: 2 });
                    finish();
                    return;
                }

                processed += res.data.processed;
                total = processed + res.data.remain;

                var percent = total > 0 ? Math.min(100, Math.round(processed / total * 100)) : 100;
                element.progress('preflightProgress', percent + '%');
                $('#preflightProgressText').text(
                    '已预检 ' + processed + ' / ' + total + '，可压缩 ' + res.data.ready + '，跳过 ' + res.data.skipped
                );
                loadItems();

                if (res.data.remain > 0) {
                    setTimeout(step, 60);
                    return;
                }

                $('#preflightHint').text('预检完成：可压缩 ' + res.data.ready + ' 项，跳过 ' + res.data.skipped + ' 项');
                updateExecuteNotice(res.data.ready);
                finish();
            }).fail(function () {
                layer.msg('预检请求失败，可重试', { icon: 2 });
                finish();
            });
        }

        function finish() {
            preflightRunning = false;
            $('#btnPreflight').prop('disabled', false).html('<i class="fa fa-shield"></i> 开始预检');
        }

        step();
    });

    function updateExecuteNotice(readyCount) {
        var deleteOriginal = $('input[name=delete_original]').prop('checked');
        var html = '';

        if (readyCount <= 0) {
            $('#executeNotice').html('<div class="it-warn">没有可压缩的项，请检查阈值或查看明细里的跳过原因。</div>');
            $('#btnExecute').prop('disabled', true);
            return;
        }

        $('#btnExecute').prop('disabled', false);
        $('#executeSummary').text('可执行 ' + readyCount + ' 项');

        if (deleteOriginal) {
            html += '<div class="it-danger"><i class="fa fa-exclamation-triangle"></i> '
                + '已开启「压缩成功后清理原图」：压缩完成后原图片会被删除，届时无法回滚。</div>';
        } else {
            html += '<div class="it-warn">原图将保留，占双份空间，但每条都可以随时回滚。</div>';
        }

        html += '<div class="it-warn">压缩会把图片地址后缀从 .png/.jpg 改成 .webp，'
            + '明细里列出的业务数据引用会同步替换；未被扫描到的引用（如写在 CSS、模板里的硬编码路径）会失效，请自行确认。</div>';

        $('#executeNotice').html(html);
    }

    // ==================== 步骤 3：执行（分批） ====================
    $('#btnExecute').on('click', function () {
        if (executeRunning || !currentTaskId) { return; }

        var deleteOriginal = $('input[name=delete_original]').prop('checked');
        var tip = deleteOriginal
            ? '将压缩所有通过预检的图片，并在成功后删除原图（不可回滚）。确定继续？'
            : '将压缩所有通过预检的图片，原图保留，可随时回滚。确定继续？';

        layer.confirm(tip, { icon: 3, title: '确认执行压缩' }, function (index) {
            layer.close(index);
            runExecute();
        });
    });

    $('#btnStop').on('click', function () { stopRequested = true; $(this).prop('disabled', true).text('正在停止…'); });

    function runExecute() {
        executeRunning = true;
        stopRequested = false;
        $('#btnExecute').prop('disabled', true).text('压缩中…');
        $('#btnStop').show().prop('disabled', false).text('暂停');
        $('#executeProgressWrap').show();

        var doneCount = 0, failedCount = 0, skippedCount = 0;

        function step() {
            if (stopRequested) {
                finish('已暂停，可继续执行');
                return;
            }

            $.post(API + '/execute', { task_id: currentTaskId, limit: 3 }, function (res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '执行失败', { icon: 2 });
                    finish();
                    return;
                }

                var d = res.data;
                doneCount += d.done;
                failedCount += d.failed;
                skippedCount += d.skipped;

                var total = doneCount + failedCount + skippedCount + d.remain;
                var percent = total > 0 ? Math.round((doneCount + failedCount + skippedCount) / total * 100) : 100;

                element.progress('execProgress', percent + '%');
                $('#executeProgressText').text(
                    '成功 ' + doneCount + '，跳过 ' + skippedCount + '，失败 ' + failedCount
                    + '，剩余 ' + d.remain + '，累计节省 ' + fmtSize(d.saved_bytes)
                );
                $('#executeSummary').text('累计节省 ' + fmtSize(d.saved_bytes));
                loadItems();

                if (d.remain > 0 && d.status !== 'cancelled') {
                    setTimeout(step, 80);
                    return;
                }

                finish(d.status === 'done' ? '全部完成' : '已结束');
                layer.msg('压缩结束，累计节省 ' + fmtSize(d.saved_bytes), { icon: 1 });
            }).fail(function () {
                layer.msg('执行请求失败，可点击继续重试', { icon: 2 });
                finish();
            });
        }

        function finish(text) {
            executeRunning = false;
            $('#btnExecute').prop('disabled', false).html('<i class="fa fa-compress"></i> 继续压缩');
            $('#btnStop').hide();
            if (text) { $('#executeSummary').text(text); }
        }

        step();
    }

    $('#btnCancel').on('click', function () {
        if (!currentTaskId) { return; }
        layer.confirm('取消后本任务剩余项不再处理，已完成的不受影响。确定取消？', { icon: 3 }, function (index) {
            layer.close(index);
            $.post(API + '/tasks/' + currentTaskId + '/cancel', {}, function (res) {
                layer.msg(res.message || '已取消', { icon: res.code === 0 ? 1 : 2 });
                stopRequested = true;
            });
        });
    });

    // ==================== 明细表 ====================
    function renderItemTable() {
        if (tableIns) { return; }

        tableIns = table.render({
            elem: '#itemTable',
            url: API + '/tasks/' + currentTaskId + '/items',
            page: true,
            limit: 15,
            limits: [15, 30, 50, 100],
            height: 'full-120',
            cols: [[
                { field: 'id', title: 'ID', width: 70 },
                { field: 'name', title: '附件', minWidth: 180 },
                { field: 'app_id', title: '应用', width: 150 },
                {
                    field: 'old_ext', title: '格式', width: 110,
                    templet: function (d) { return d.old_ext + ' → ' + d.new_ext; }
                },
                {
                    field: 'old_size', title: '体积', width: 150,
                    templet: function (d) {
                        if (d.status === 'done' && d.new_size > 0) {
                            return fmtSize(d.old_size) + ' → ' + fmtSize(d.new_size)
                                + ' <span style="color:#12a150;">-' + d.saved_percent + '%</span>';
                        }
                        return fmtSize(d.old_size);
                    }
                },
                {
                    field: 'reference_total', title: '引用', width: 90,
                    templet: function (d) {
                        if (!d.references || !d.references.length) {
                            return '<span class="it-muted">无</span>';
                        }
                        var detail = d.references.map(function (r) {
                            return r.table + '.' + r.column + ' × ' + r.count;
                        }).join('\n');
                        return '<span class="it-ref" title="' + detail + '">' + d.reference_total + ' 处</span>';
                    }
                },
                {
                    field: 'status', title: '状态', width: 100,
                    templet: function (d) {
                        var map = {
                            pending: ['pending', '待预检'], ready: ['ready', '可压缩'],
                            skipped: ['skipped', '已跳过'], failed: ['failed', '失败'],
                            done: ['done', '已完成'], rolled_back: ['rolled_back', '已回滚']
                        };
                        var item = map[d.status] || ['pending', d.status];
                        return '<span class="it-badge ' + item[0] + '">' + item[1] + '</span>';
                    }
                },
                {
                    field: 'reason', title: '说明', minWidth: 200,
                    templet: function (d) {
                        var text = d.error || d.reason || '';
                        if (d.shared_count > 0) {
                            text += (text ? '；' : '') + '与其他 ' + d.shared_count + ' 条附件记录共用同一文件';
                        }
                        if (d.original_deleted === 1) {
                            text += (text ? '；' : '') + '原图已清理';
                        }
                        return '<span style="font-size:12px;color:#6b7684;">' + text + '</span>';
                    }
                },
                {
                    title: '操作', width: 90, fixed: 'right',
                    templet: function (d) {
                        if (d.status === 'done' && d.original_deleted !== 1) {
                            return '<a class="layui-btn layui-btn-xs layui-btn-primary" lay-event="rollback">回滚</a>';
                        }
                        return '';
                    }
                }
            ]]
        });

        table.on('tool(itemTable)', function (obj) {
            if (obj.event === 'rollback') {
                layer.confirm('把这条附件改回原图地址，并同步把已替换的业务引用改回去？', { icon: 3 }, function (index) {
                    layer.close(index);
                    $.post(API + '/rollback', { item_id: obj.data.id }, function (res) {
                        layer.msg(res.message || (res.code === 0 ? '已回滚' : '回滚失败'), { icon: res.code === 0 ? 1 : 2 });
                        if (res.code === 0) { loadItems(); }
                    });
                });
            }
        });
    }

    function loadItems() {
        if (!tableIns) { return; }
        tableIns.reload({ page: { curr: tableIns.config.page.curr || 1 } });
    }

    loadEnv();
});
</script>
</body>
</html>
