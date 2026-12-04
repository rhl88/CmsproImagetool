<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>压缩任务记录</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .it-badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 12px; line-height: 18px; }
        .it-badge.scanned { background: rgba(30,159,255,.1); color: #1e9fff; }
        .it-badge.running { background: rgba(255,184,0,.12); color: #ffb800; }
        .it-badge.done { background: rgba(22,183,119,.12); color: #16b777; }
        .it-badge.cancelled { background: whitesmoke; color: #5f5f5f; }
        .it-badge.failed { background: rgba(255,87,34,.08); color: #ff5722; }
        .it-save { color: #16b777; font-weight: 600; }
        .it-toolbar { display: flex; align-items: center; gap: 10px; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <!-- 搜索条件卡 -->
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="it-toolbar">
                <div class="layui-inline">
                    <label class="layui-form-label" style="width:auto;padding:9px 8px 9px 0;">任务状态</label>
                    <select id="statusFilter" class="layui-input" style="width:160px;height:38px;">
                        <option value="">全部状态</option>
                        <option value="scanned">已扫描</option>
                        <option value="running">执行中</option>
                        <option value="done">已完成</option>
                        <option value="cancelled">已取消</option>
                        <option value="failed">失败</option>
                    </select>
                </div>
                <button type="button" class="layui-btn layui-btn-primary" id="btnRefresh">
                    <i class="fa fa-refresh"></i> 刷新
                </button>
            </div>
        </div>
    </div>

    <!-- 数据表格卡 -->
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="taskTable" lay-filter="taskTable"></table>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'layer', 'jquery'], function () {
    var table = layui.table;
    var layer = layui.layer;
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

    var API = '/admin/cmspro/imagetool/api';

    function fmtSize(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    var tableIns = table.render({
        elem: '#taskTable',
        url: API + '/tasks',
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [15, 30, 50, 100] },
        request: { pageName: 'page', limitName: 'per_page' },
        skin: false,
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
                field: 'status', title: '状态', width: 100,
                templet: function (d) {
                    var map = { scanned: '已扫描', running: '执行中', done: '已完成', cancelled: '已取消', failed: '失败' };
                    return '<span class="it-badge ' + d.status + '">' + (map[d.status] || d.status) + '</span>';
                }
            },
            {
                field: 'min_size_kb', title: '条件', minWidth: 130,
                templet: function (d) { return '≥ ' + (d.min_size_kb || 0) + 'KB / Q' + (d.quality || 0); }
            },
            {
                field: 'total', title: '进度', width: 200,
                templet: function (d) {
                    return '共 ' + d.total + '，完成 <b style="color:#16b777;">' + d.done_count + '</b>'
                        + '，跳过 ' + d.skipped_count + '，失败 <b style="color:#ff5722;">' + d.failed_count + '</b>';
                }
            },
            {
                field: 'saved_bytes', title: '节省', width: 110,
                templet: function (d) { return '<span class="it-save">' + fmtSize(d.saved_bytes) + '</span>'; }
            },
            {
                field: 'delete_original', title: '清理原图', width: 100,
                templet: function (d) { return d.delete_original === 1 ? '是' : '否'; }
            },
            { field: 'create_time', title: '创建时间', width: 170 },
            { field: 'finished_at', title: '完成时间', width: 170 },
            {
                title: '操作', width: 100, fixed: 'right',
                templet: function () { return '<a class="layui-btn layui-btn-xs" lay-event="detail">明细</a>'; }
            }
        ]]
    });

    table.on('tool(taskTable)', function (obj) {
        if (obj.event !== 'detail') { return; }

        layer.open({
            type: 1,
            title: '任务 #' + obj.data.id + ' 明细',
            area: ['92%', '85%'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: '<div style="padding:14px;"><table id="detailTable"></table></div>',
            success: function () {
                table.render({
                    elem: '#detailTable',
                    url: API + '/tasks/' + obj.data.id + '/items',
                    page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 20, limits: [20, 50, 100] },
                    request: { pageName: 'page', limitName: 'per_page' },
                    skin: false,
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
                        { field: 'name', title: '附件', minWidth: 180 },
                        { field: 'app_id', title: '应用', width: 150 },
                        {
                            field: 'old_ext', title: '格式', width: 110,
                            templet: function (d) { return d.old_ext + ' → ' + d.new_ext; }
                        },
                        {
                            field: 'old_size', title: '体积', width: 170,
                            templet: function (d) {
                                if (d.status === 'done' && d.new_size > 0) {
                                    return fmtSize(d.old_size) + ' → ' + fmtSize(d.new_size)
                                        + ' <span class="it-save">-' + d.saved_percent + '%</span>';
                                }
                                return fmtSize(d.old_size);
                            }
                        },
                        {
                            field: 'status', title: '状态', width: 100,
                            templet: function (d) {
                                var map = {
                                    pending: '待预检', ready: '可压缩', skipped: '已跳过',
                                    failed: '失败', done: '已完成', rolled_back: '已回滚'
                                };
                                return (map[d.status] || d.status);
                            }
                        },
                        { field: 'reason', title: '说明', minWidth: 200 }
                    ]]
                });
            }
        });
    });

    $('#btnRefresh').on('click', function () {
        tableIns.reload({ where: { status: $('#statusFilter').val() }, page: { curr: 1 } });
    });

    $('#statusFilter').on('change', function () {
        tableIns.reload({ where: { status: $(this).val() }, page: { curr: 1 } });
    });
});
</script>
</body>
</html>
