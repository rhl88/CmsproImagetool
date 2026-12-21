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
        /* ---------- 步骤 tab ---------- */
        .it-steps { background: transparent; }
        .it-steps > .layui-tab-title {
            display: flex; align-items: center;
            background: #fff; border-radius: 6px 6px 0 0;
            padding: 0 18px; border-bottom: 1px solid #e6e6e6;
        }
        .it-steps > .layui-tab-title li {
            height: 54px; line-height: 54px; padding: 0 22px 0 0;
            font-size: 14px; color: #5f5f5f; transition: color .2s;
        }
        .it-steps > .layui-tab-title li + li { padding-left: 22px; }
        .it-steps > .layui-tab-title li::after { left: 0; right: 0; }
        .it-steps > .layui-tab-title li.layui-this { color: #1f1f1f; font-weight: 600; }
        .it-steps > .layui-tab-title li.layui-this::after { background: var(--global-primary-color); height: 3px; }
        .it-steps > .layui-tab-title li.it-locked { pointer-events: none; opacity: .45; }

        .it-num {
            display: inline-block; width: 22px; height: 22px; line-height: 22px;
            text-align: center; border-radius: 50%; background: #e6e6e6;
            color: #5f5f5f; font-size: 12px; font-weight: 600;
            margin-right: 8px; vertical-align: -1px; transition: color .2s, background-color .2s, border-color .2s;
        }
        .layui-tab-title li.layui-this .it-num { background: var(--global-primary-color); color: #fff; }
        .layui-tab-title li.it-done .it-num { background: rgba(22,183,119,.12); color: #16b777; }
        .layui-tab-title .it-badge-count {
            display: inline-block; min-width: 18px; height: 18px; line-height: 18px;
            padding: 0 5px; margin-left: 6px; border-radius: 9px;
            background: rgba(255,87,34,.08); color: #ff5722; font-size: 11px; font-weight: 600;
            vertical-align: 1px;
        }
        .it-lock-tip { margin-left: auto; font-size: 12px; color: #5f5f5f; font-weight: 400; }

        .it-steps > .layui-tab-content { padding: 0; background: transparent; }
        .it-steps > .layui-tab-content > .layui-tab-item { padding: 0; }
        /* 每个步骤内容用 layui-card 承载，视觉与原来的整块白底一致 */
        .it-steps .layui-card { margin-bottom: 0; border-radius: 0 0 6px 6px; box-shadow: 0 1px 3px rgba(0,0,0,.03); }
        .it-steps .layui-card-body { min-height: 420px; padding: 20px 22px 24px; }
        .it-steps .layui-card-body.no-pad { padding: 0; min-height: 0; }
        .it-num .layui-icon { font-size: 12px; }

        /* ---------- 环境与统计 ---------- */
        .it-env { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .it-env-item {
            padding: 8px 14px; border-radius: 4px; background: whitesmoke;
            border: 1px solid #e6e6e6; font-size: 13px; color: #5f5f5f;
        }
        .it-env-item b { color: #1f1f1f; font-weight: 600; }
        .it-env-item.bad { background: rgba(255,87,34,.08); border-color: #e6e6e6; color: #ff5722; }
        .it-env-item.warn { background: rgba(255,184,0,.12); border-color: #e6e6e6; color: #ffb800; }

        .it-stats { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
        .it-stat {
            flex: 1 1 150px; padding: 14px 16px; border-radius: 6px; background: #fff;
            border: 1px solid #e6e6e6;
        }
        .it-stat .label { font-size: 12px; color: #5f5f5f; }
        .it-stat .value { font-size: 20px; font-weight: 600; color: #1f1f1f; margin-top: 4px; display: flex; align-items: baseline; flex-wrap: wrap; }
        .it-stat .value small { font-size: 12px; font-weight: 400; color: #5f5f5f; margin-left: 4px; }
        .it-stat .value .sub { font-size: 12px; font-weight: 400; color: #5f5f5f; margin-left: 10px; }

        /* ---------- 通用块 ---------- */
        .it-step-head { font-size: 14px; font-weight: 600; color: #1f1f1f; margin-bottom: 14px; }
        .it-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .it-toolbar .spacer { flex: 1; }
        .it-muted { color: #5f5f5f; font-size: 12px; }
        .it-warn {
            padding: 10px 14px; border-radius: 4px; background: rgba(255,184,0,.12);
            border: 1px solid #e6e6e6; color: #ffb800; font-size: 13px; margin-bottom: 12px;
        }
        .it-danger {
            padding: 10px 14px; border-radius: 4px; background: rgba(255,87,34,.08);
            border: 1px solid #e6e6e6; color: #ff5722; font-size: 13px; margin-bottom: 12px;
        }
        .it-progress-wrap { margin: 16px 0 4px; max-width: 720px; }
        .it-progress-text { font-size: 12px; color: #5f5f5f; margin-top: 8px; }
        .it-empty { padding: 40px 0; text-align: center; color: #5f5f5f; font-size: 13px; }

        .it-badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 12px; line-height: 18px; }
        .it-badge.pending { background: whitesmoke; color: #5f5f5f; }
        .it-badge.ready { background: rgba(30,159,255,.1); color: #1e9fff; }
        .it-badge.skipped { background: rgba(255,184,0,.12); color: #ffb800; }
        .it-badge.failed { background: rgba(255,87,34,.08); color: #ff5722; }
        .it-badge.done { background: rgba(22,183,119,.12); color: #16b777; }
        .it-badge.rolled_back { background: whitesmoke; color: #5f5f5f; }
        .it-ref { font-size: 12px; color: #5f5f5f; cursor: help; border-bottom: 1px dashed #e6e6e6; }

        /* ---------- 明细表附件列（与附件管理页保持一致的缩略图样式） ---------- */
        .it-att { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .it-att > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .it-preview {
            flex: 0 0 auto; width: 32px; height: 32px; object-fit: cover;
            border-radius: 4px; border: 1px solid #e6e6e6; background: whitesmoke; cursor: zoom-in;
        }
        .it-file-icon {
            flex: 0 0 auto; width: 32px; height: 32px; display: flex;
            align-items: center; justify-content: center;
            border-radius: 4px; background: whitesmoke; color: #999; font-size: 18px;
        }
        .it-size-cell { white-space: nowrap; }
        .it-size-cell .save { color: #16b777; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">

    <div class="layui-tab layui-tab-brief it-steps" lay-filter="stepTabs">
        <ul class="layui-tab-title">
            <li class="layui-this" lay-id="param">
                <span class="it-num">1</span>参数与扫描
            </li>
            <li lay-id="preflight" class="it-locked">
                <span class="it-num">2</span>预检
            </li>
            <li lay-id="execute" class="it-locked">
                <span class="it-num">3</span>执行压缩
            </li>
            <li lay-id="items" class="it-locked">
                <span class="it-num">4</span>压缩明细
                <span class="it-badge-count" id="itemCountBadge" style="display:none;">0</span>
            </li>
            <span class="it-lock-tip" id="lockTip">先扫描候选，后续步骤才会解锁</span>
        </ul>

        <div class="layui-tab-content">

            <!-- ============ 步骤 1：参数与扫描 ============ -->
            <div class="layui-tab-item layui-show">
                <div class="layui-card"><div class="layui-card-body">
                <div class="it-step-head">运行环境</div>
                <div class="it-env" id="envBox">
                    <span class="it-muted">正在检测环境…</span>
                </div>

                <div class="it-step-head">站点图片家底</div>
                <div class="it-stats" id="statsBox"></div>

                <div class="it-step-head">压缩参数</div>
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
                            <label class="layui-form-label">压缩质量</label>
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
                            <button type="button" class="layui-btn" id="btnScan" data-permission="cmspro.imagetool.scan">
                                <i class="fa fa-search"></i> 扫描候选
                            </button>
                            <span class="it-muted">扫描只读附件表，不会改动任何文件</span>
                        </div>
                    </div>
                </div>
                </div></div>
            </div>

            <!-- ============ 步骤 2：预检 ============ -->
            <div class="layui-tab-item">
                <div class="layui-card"><div class="layui-card-body">
                <div class="it-step-head">预检</div>
                <div id="preflightNotice"></div>

                <div class="it-toolbar" style="margin-bottom:6px;">
                    <button type="button" class="layui-btn layui-btn-normal" id="btnPreflight" data-permission="cmspro.imagetool.scan">
                        <i class="fa fa-shield"></i> 开始预检
                    </button>
                    <button type="button" class="layui-btn layui-btn-primary" id="btnToExecute" style="display:none;">
                        下一步：执行压缩 <i class="fa fa-arrow-right"></i>
                    </button>
                    <span class="it-muted" id="preflightHint">预检会逐个检查文件、目标路径冲突，并按应用 ID 扫描业务数据里的图片引用</span>
                </div>

                <div class="it-progress-wrap" id="preflightProgressWrap" style="display:none;">
                    <div class="layui-progress layui-progress-big" lay-showpercent="true" lay-filter="preflightProgress">
                        <div class="layui-progress-bar layui-bg-blue" lay-percent="0%"></div>
                    </div>
                    <div class="it-progress-text" id="preflightProgressText"></div>
                </div>

                <div class="it-empty" id="preflightEmpty">本步骤尚未执行</div>
                </div></div>
            </div>

            <!-- ============ 步骤 3：执行压缩 ============ -->
            <div class="layui-tab-item">
                <div class="layui-card"><div class="layui-card-body">
                <div class="it-step-head">执行压缩</div>
                <div id="executeNotice"></div>

                <div class="it-toolbar" style="margin-bottom:6px;">
                    <button type="button" class="layui-btn layui-btn-danger layui-btn-disabled" id="btnExecute" data-permission="cmspro.imagetool.execute" disabled>
                        <i class="fa fa-compress"></i> 开始压缩
                    </button>
                    <button type="button" class="layui-btn layui-btn-primary" id="btnStop" data-permission="cmspro.imagetool.execute" style="display:none;">暂停</button>
                    <button type="button" class="layui-btn layui-btn-primary" id="btnCancel" data-permission="cmspro.imagetool.execute">取消任务</button>
                    <button type="button" class="layui-btn layui-btn-primary" id="btnToItems" style="display:none;">
                        查看明细 <i class="fa fa-arrow-right"></i>
                    </button>
                    <span class="spacer"></span>
                    <span class="it-muted" id="executeSummary">尚未开始</span>
                </div>

                <div class="it-progress-wrap" id="executeProgressWrap" style="display:none;">
                    <div class="layui-progress layui-progress-big" lay-showpercent="true" lay-filter="execProgress">
                        <div class="layui-progress-bar layui-bg-green" lay-percent="0%"></div>
                    </div>
                    <div class="it-progress-text" id="executeProgressText"></div>
                </div>

                <div class="it-empty" id="executeEmpty">请先完成预检，再执行压缩</div>
                </div></div>
            </div>

            <!-- ============ 步骤 4：压缩明细 ============ -->
            <div class="layui-tab-item">
                <div class="layui-card"><div class="layui-card-body no-pad">
                <table id="itemTable" lay-filter="itemTable"></table>
                </div></div>
            </div>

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

    // 按权限隐藏按钮：没有权限的按钮直接不渲染，避免点了才报 403
    function hidePermButtons() {
        $('button[data-permission]').each(function () {
            var code = $(this).data('permission');
            if (typeof window.hasPermission !== 'function' || !window.hasPermission(code)) {
                $(this).hide();
            }
        });
    }

    // 统一解析失败响应：优先取后端 JSON 的 message，取不到再用兜底文案
    function failMessage(xhr, fallback) {
        try {
            var body = JSON.parse(xhr.responseText);
            if (body && body.message) { return body.message; }
        } catch (e) { /* 非 JSON 响应，用兜底文案 */ }
        return fallback;
    }

    var API = '/admin/cmspro/imagetool/api';
    var taskId = 0;
    var preflightRunning = false;
    var executeRunning = false;
    var stopRequested = false;
    var tableIns = null;

    // ==================== 工具 ====================
    function fmtSize(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    function statCard(label, value, unit, sub) {
        return '<div class="it-stat"><div class="label">' + label + '</div>'
            + '<div class="value">' + value + '<small>' + unit + '</small>'
            + (sub ? '<span class="sub">' + sub + '</span>' : '')
            + '</div></div>';
    }

    // ==================== 步骤控制 ====================
    var TAB_IDS = ['param', 'preflight', 'execute', 'items'];

    function gotoStep(index) {
        element.tabChange('stepTabs', TAB_IDS[index]);
    }

    function markStepDone(index) {
        var li = $('.it-steps > .layui-tab-title li').eq(index);
        li.addClass('it-done').find('.it-num').html('<i class="layui-icon layui-icon-ok"></i>');
    }

    function unlockSteps() {
        $('.it-steps > .layui-tab-title li').removeClass('it-locked');
        $('#lockTip').hide();
    }

    function showItemCount(total) {
        var badge = $('#itemCountBadge');
        if (total > 0) { badge.text(total).show(); } else { badge.hide(); }
    }

    // 锁定态点击：pointer-events 已禁用，这里只兜底提示
    element.on('tab(stepTabs)', function (data) {
        if (data.index === 3) {
            ensureItemTable();
        }
    });

    // ==================== 步骤 1：环境与家底 ====================
    function loadEnv() {
        var loading = layer.load(2);
        $.get(API + '/env', function (res) {
            layer.close(loading);
            if (res.code !== 0) { return; }
            var d = res.data;
            var diag = d.diagnostics;

            var items = [
                ['GD 扩展', diag.gd, diag.gd],
                ['WebP 编码', diag.webp_encode, diag.webp_encode],
                ['JPEG 解码', diag.jpeg, diag.jpeg],
                ['PNG 解码', diag.png, diag.png],
                ['BMP 解码', diag.bmp, diag.bmp],
                ['EXIF 扩展', diag.exif_extension, null, diag.exif_extension ? '已安装' : '未安装（应用自解析方向）'],
                ['内存上限', true, null, diag.memory_limit]
            ];

            var html = items.map(function (it) {
                var label = it[0], ok = it[1], isBool = it[2], extra = it[3];
                var cls = '';
                if (isBool === false) { cls = 'bad'; }
                else if (extra && String(extra).indexOf('未安装') === 0) { cls = 'warn'; }
                var val = isBool === false ? '不可用' : (extra || '可用');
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
        }).fail(function (xhr) {
            layer.close(loading);
            $('#envBox').html('<span class="it-env-item bad">环境检测失败：'
                + escapeHtml(failMessage(xhr, '请刷新页面重试')) + '</span>');
        });
    }

    // ==================== 扫描 ====================
    // 读取并校验扫描参数，非法时提示并返回 null
    function readScanParams() {
        var minSize = parseInt($('#minSizeKb').val(), 10);
        if (isNaN(minSize) || minSize < 0 || minSize > 102400) {
            layer.msg('体积阈值需为 0-102400 的整数', { icon: 2 });
            return null;
        }

        var quality = parseInt($('#quality').val(), 10);
        if (isNaN(quality) || quality < 1 || quality > 100) {
            layer.msg('WebP 质量需在 1-100 之间', { icon: 2 });
            return null;
        }

        return {
            min_size_kb: minSize,
            quality: quality,
            scan_scope: $('#scanScope').val(),
            skip_webp: $('input[name=skip_webp]').prop('checked') ? 1 : 0,
            delete_original: $('input[name=delete_original]').prop('checked') ? 1 : 0
        };
    }

    $('#btnScan').on('click', function () {
        var params = readScanParams();
        if (!params) { return; }

        var btn = $(this).prop('disabled', true).html('扫描中…');
        var loading = layer.load(2);

        $.post(API + '/scan', params, function (res) {
            layer.close(loading);
            btn.prop('disabled', false).html('<i class="fa fa-search"></i> 扫描候选');

            if (res.code !== 0) {
                layer.msg(res.message || '扫描失败', { icon: 2 });
                return;
            }

            taskId = res.data.task_id;
            showItemCount(res.data.total);
            markStepDone(0);
            unlockSteps();

            // 新任务换了 task_id，已渲染的明细表必须切到新地址
            if (tableIns) {
                tableIns.reload({ url: API + '/tasks/' + taskId + '/items', page: { curr: 1 } });
            }

            $('#preflightHint').text('共 ' + res.data.total + ' 个候选，点击「开始预检」逐项检查');
            $('#preflightEmpty').hide();
            $('#executeNotice').html('');
            $('#executeSummary').text('尚未开始');

            layer.msg('已生成 ' + res.data.total + ' 个候选', { icon: 1 });
            gotoStep(1);
        }).fail(function (xhr) {
            layer.close(loading);
            btn.prop('disabled', false).html('<i class="fa fa-search"></i> 扫描候选');
            layer.msg(failMessage(xhr, '扫描请求失败'), { icon: 2 });
        });
    });

    // ==================== 步骤 2：预检 ====================
    $('#btnPreflight').on('click', function () {
        if (preflightRunning || !taskId) { return; }
        preflightRunning = true;
        $(this).prop('disabled', true).html('预检中…');
        $('#preflightProgressWrap').show();
        $('#preflightEmpty').hide();

        var total = 0, processed = 0;

        function step() {
            $.post(API + '/preflight', { task_id: taskId, limit: 10 }, function (res) {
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

                if (res.data.remain > 0) {
                    setTimeout(step, 60);
                    return;
                }

                $('#preflightHint').text('预检完成：可压缩 ' + res.data.ready + ' 项，跳过 ' + res.data.skipped + ' 项');
                markStepDone(1);
                updateExecuteNotice(res.data.ready);
                finish();

                if (res.data.ready > 0) {
                    $('#btnToExecute').show();
                }
            }).fail(function (xhr) {
                layer.msg(failMessage(xhr, '预检请求失败，可重试'), { icon: 2 });
                finish();
            });
        }

        function finish() {
            preflightRunning = false;
            $('#btnPreflight').prop('disabled', false).html('<i class="fa fa-shield"></i> 重新预检');
        }

        step();
    });

    $('#btnToExecute').on('click', function () { gotoStep(2); });

    function updateExecuteNotice(readyCount) {
        var deleteOriginal = $('input[name=delete_original]').prop('checked');
        var html = '';

        if (readyCount <= 0) {
            $('#executeNotice').html('<div class="it-warn">没有可压缩的项，请回到「压缩明细」查看跳过原因，或调整阈值重新扫描。</div>');
            $('#btnExecute').prop('disabled', true);
            $('#executeEmpty').hide();
            return;
        }

        $('#btnExecute').prop('disabled', false).removeClass('layui-btn-disabled');
        $('#executeSummary').text('可执行 ' + readyCount + ' 项');
        $('#executeEmpty').hide();

        if (deleteOriginal) {
            html += '<div class="it-danger"><i class="fa fa-exclamation-triangle"></i> '
                + '已开启「压缩成功后清理原图」：压缩完成后原图片会被删除，届时无法回滚。</div>';
        } else {
            html += '<div class="it-warn">原图将保留，会占双份空间，但每条都可以随时回滚。</div>';
        }

        html += '<div class="it-warn">压缩会把图片地址后缀从 .png/.jpg 改成 .webp，'
            + '预检列出的业务数据引用会同步替换；写在模板、CSS、JS 里的硬编码路径不会替换，会失效。</div>';

        $('#executeNotice').html(html);
    }

    // ==================== 步骤 3：执行 ====================
    $('#btnExecute').on('click', function () {
        if (executeRunning || !taskId) { return; }

        var deleteOriginal = $('input[name=delete_original]').prop('checked');
        var tip = deleteOriginal
            ? '将压缩所有通过预检的图片，并在成功后删除原图（不可回滚）。确定继续？'
            : '将压缩所有通过预检的图片，原图保留，可随时回滚。确定继续？';

        layer.confirm(tip, { icon: 3, title: '确认执行压缩' }, function (index) {
            layer.close(index);
            runExecute();
        });
    });

    $('#btnStop').on('click', function () {
        stopRequested = true;
        $(this).prop('disabled', true).text('正在停止…');
    });

    function runExecute() {
        executeRunning = true;
        stopRequested = false;
        $('#btnExecute').prop('disabled', true).html('压缩中…');
        $('#btnStop').show().prop('disabled', false).text('暂停');
        $('#executeProgressWrap').show();
        $('#executeEmpty').hide();

        var doneCount = 0, failedCount = 0, skippedCount = 0, batchTick = 0;

        function step() {
            if (stopRequested) {
                finish('已暂停，可继续压缩');
                return;
            }

            $.post(API + '/execute', { task_id: taskId, limit: 3 }, function (res) {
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
                // 执行中不必每批都重载表格，每 3 批刷新一次即可
                batchTick++;
                if (tableIns && batchTick % 3 === 0) { tableIns.reload(); }

                // 没有 ready 项却还有剩余（例如中途停止预检留下的 pending），
                // 继续请求只会空转，必须在这里停下
                if (d.processed === 0 && d.remain > 0) {
                    finish('剩余 ' + d.remain + ' 项尚未预检，请回到预检步骤补完');
                    layer.msg('剩余项未预检，已停止执行', { icon: 0 });
                    return;
                }

                if (d.remain > 0 && d.status !== 'cancelled') {
                    setTimeout(step, 80);
                    return;
                }

                finish(d.status === 'done' ? '全部完成' : '已结束');
                markStepDone(2);
                $('#btnToItems').show();
                layer.msg('压缩结束，累计节省 ' + fmtSize(d.saved_bytes), { icon: 1 });
            }).fail(function (xhr) {
                layer.msg(failMessage(xhr, '执行请求失败，可点击继续重试'), { icon: 2 });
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

    $('#btnToItems').on('click', function () { gotoStep(3); });

    $('#btnCancel').on('click', function () {
        if (!taskId) { return; }
        layer.confirm('取消后本任务剩余项不再处理，已完成的不受影响。确定取消？', { icon: 3 }, function (index) {
            layer.close(index);
            $.post(API + '/tasks/' + taskId + '/cancel', {}, function (res) {
                layer.msg(res.message || '已取消', { icon: res.code === 0 ? 1 : 2 });
                stopRequested = true;
            });
        });
    });

    // ==================== 步骤 4：明细 ====================
    function ensureItemTable() {
        if (!taskId) { return; }

        if (tableIns) {
            tableIns.resize();
            return;
        }

        tableIns = table.render({
            elem: '#itemTable',
            url: API + '/tasks/' + taskId + '/items',
            page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [15, 30, 50, 100] },
            request: { pageName: 'page', limitName: 'per_page' },
            skin: false,
            height: 520,
            text: { none: '暂无明细，请先扫描候选' },
            parseData: function (res) {
                return {
                    code: res.code === 0 ? 0 : 1,
                    msg: res.message || res.msg || '',
                    count: res.count || 0,
                    data: res.data || []
                };
            },
            cols: [[
                { field: 'id', title: 'ID', width: 70 },
                {
                    field: 'name', title: '附件', minWidth: 240,
                    templet: function (d) {
                        // 已完成的用新地址（webp），其余用原图；预检阶段 new_url 指向的文件尚未生成，不能预览
                        var src = (d.status === 'done' && d.new_url) ? d.new_url : d.old_url;
                        var thumb = src
                            ? '<img src="' + escapeHtml(src) + '" class="it-preview"'
                              + ' onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\';"'
                              + '><div class="it-file-icon" style="display:none;"><i class="layui-icon layui-icon-picture"></i></div>'
                            : '<div class="it-file-icon"><i class="layui-icon layui-icon-file"></i></div>';

                        return '<div class="it-att">' + thumb
                            + '<span title="' + escapeHtml(d.name) + '">' + escapeHtml(d.name) + '</span></div>';
                    }
                },
                { field: 'app_id', title: '应用', width: 150 },
                {
                    field: 'old_ext', title: '格式', width: 100,
                    templet: function (d) { return d.old_ext + ' → ' + d.new_ext; }
                },
                {
                    field: 'old_size', title: '体积', width: 215,
                    templet: function (d) {
                        if (d.status === 'done' && d.new_size > 0) {
                            return '<span class="it-size-cell">' + fmtSize(d.old_size) + ' → ' + fmtSize(d.new_size)
                                + ' <span class="save">-' + d.saved_percent + '%</span></span>';
                        }
                        return '<span class="it-size-cell">' + fmtSize(d.old_size) + '</span>';
                    }
                },
                {
                    field: 'reference_total', title: '引用', width: 85,
                    templet: function (d) {
                        if (!d.references || !d.references.length) {
                            return '<span class="it-muted">无</span>';
                        }
                        var detail = d.references.map(function (r) {
                            return r.table + '.' + r.column + ' × ' + r.count;
                        }).join('\n');
                        return '<span class="it-ref" title="' + escapeHtml(detail) + '">' + d.reference_total + ' 处</span>';
                    }
                },
                {
                    field: 'status', title: '状态', width: 95,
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
                    field: 'reason', title: '说明', minWidth: 210,
                    templet: function (d) {
                        var text = d.error || d.reason || '';
                        if (d.shared_count > 0) {
                            text += (text ? '；' : '') + '与其他 ' + d.shared_count + ' 条附件记录共用同一文件';
                        }
                        if (d.original_deleted === 1) {
                            text += (text ? '；' : '') + '原图已清理';
                        }
                        return '<span style="font-size:12px;color:#5f5f5f;">' + escapeHtml(text) + '</span>';
                    }
                }
            ]]
        });
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // 点击缩略图放大预览（委托绑定，兼容表格重载）
    $(document).on('click', '.it-preview', function () {
        var $img = $(this);
        var name = $img.closest('.it-att').find('span').attr('title') || '图片预览';

        layer.open({
            type: 1,
            title: escapeHtml(name),
            area: ['auto', 'auto'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: '<div style="padding:10px;text-align:center;"><img src="' + escapeHtml($img.attr('src'))
                + '" style="max-width:calc(100vw - 120px);max-height:calc(100vh - 160px);display:block;margin:0 auto;"></div>'
        });
    });

    hidePermButtons();
    loadEnv();
});
</script>
</body>
</html>
