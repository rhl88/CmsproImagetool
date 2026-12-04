<?php

namespace App\Apps\CmsproImagetool\Controllers\Admin;

use App\Apps\CmsproImagetool\Models\CompressItem;
use App\Apps\CmsproImagetool\Models\CompressTask;
use App\Apps\CmsproImagetool\Services\CompressorService;
use App\Apps\CmsproImagetool\Services\PreflightService;
use App\Apps\CmsproImagetool\Services\ReferenceScanner;
use App\Apps\CmsproImagetool\Services\SettingsService;
use App\Apps\CmsproImagetool\Services\TaskService;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class TaskController extends Controller
{
    public function __construct(
        protected CompressorService $compressor,
        protected PreflightService $preflight,
        protected ReferenceScanner $references,
        protected TaskService $tasks,
        protected SettingsService $settings,
    ) {
    }

    /**
     * 压缩工作台
     */
    public function index()
    {
        return view('cmspro.imagetool::Admin.tasks.index');
    }

    /**
     * 任务记录
     */
    public function tasks()
    {
        return view('cmspro.imagetool::Admin.tasks.logs');
    }

    /**
     * 环境诊断与家底统计
     */
    public function apiEnv(Request $request)
    {
        $minSizeKb = max(0, (int) $request->input('min_size_kb', $this->settings->int('min_size_kb', 200)));
        $minSizeBytes = $minSizeKb * 1024;

        $imageQuery = Attachment::query()->where('category', 'image')->where('status', 1);

        $candidates = (clone $imageQuery)
            ->where('size', '>=', $minSizeBytes)
            ->whereIn('extension', CompressorService::SOURCE_EXTENSIONS);

        return ApiResponse::success([
            'diagnostics' => $this->compressor->diagnostics(),
            'defaults' => [
                'min_size_kb' => $minSizeKb,
                'quality' => $this->settings->int('quality', 80),
                'delete_original' => $this->settings->bool('delete_original') ? 1 : 0,
                'skip_webp' => $this->settings->bool('skip_webp', true) ? 1 : 0,
                'scan_scope' => $this->settings->string('scan_scope', 'auto'),
                'batch_size' => (int) config('apps.cmspro.imagetool.batch_size', 3),
                'keep_exif_orientation' => $this->settings->bool('keep_exif_orientation', true) ? 1 : 0,
            ],
            'stats' => [
                'image_total' => (clone $imageQuery)->count(),
                'image_bytes' => (int) (clone $imageQuery)->sum('size'),
                'candidate_total' => (clone $candidates)->count(),
                'candidate_bytes' => (int) (clone $candidates)->sum('size'),
            ],
            'app_tables' => count($this->references->allAppTables()),
        ]);
    }

    /**
     * 扫描候选并创建任务
     */
    public function apiScan(Request $request)
    {
        @set_time_limit(180);

        $result = $this->tasks->createTask($request->only([
            'min_size_kb',
            'quality',
            'delete_original',
            'scan_scope',
            'skip_webp',
        ]));

        if (! $result['task']) {
            return ApiResponse::error(42201, $result['error']);
        }

        return ApiResponse::success([
            'task_id' => $result['task']->id,
            'total' => $result['task']->total,
        ], '已生成 '.$result['task']->total.' 个候选，请执行预检');
    }

    /**
     * 分批预检
     */
    public function apiPreflight(Request $request): array
    {
        @set_time_limit(300);

        $task = CompressTask::find((int) $request->input('task_id'));
        if (! $task) {
            return ApiResponse::error(40401, '任务不存在');
        }

        if (in_array($task->status, ['running', 'done', 'cancelled'], true)) {
            return ApiResponse::error(42202, '任务已开始执行或已结束，不能继续预检');
        }

        $limit = max(1, min(50, (int) $request->input('limit', 10)));
        $result = $this->preflight->preflightBatch($task, $limit);

        return ApiResponse::success([
            'processed' => $result['processed'],
            'remain' => $result['remain'],
            'ready' => $task->ready_count,
            'skipped' => $task->skipped_count,
            'status' => $task->status,
        ], '预检完成');
    }

    /**
     * 分批执行压缩
     */
    public function apiExecute(Request $request): array
    {
        @set_time_limit(300);

        $task = CompressTask::find((int) $request->input('task_id'));
        if (! $task) {
            return ApiResponse::error(40401, '任务不存在');
        }

        if ($task->status === 'cancelled') {
            return ApiResponse::error(42203, '任务已取消');
        }

        if ($task->status === 'scanned') {
            return ApiResponse::error(42204, '任务尚未预检，请先完成预检');
        }

        $limit = max(1, min(10, (int) $request->input('limit', 3)));
        $result = $this->tasks->executeBatch($task, $limit);

        return ApiResponse::success($result);
    }

    /**
     * 回滚单条
     */
    public function apiRollback(Request $request): array
    {
        $item = CompressItem::find((int) $request->input('item_id'));
        if (! $item) {
            return ApiResponse::error(40402, '压缩记录不存在');
        }

        $result = $this->tasks->rollbackItem($item);

        return $result['ok']
            ? ApiResponse::success(['item_id' => $item->id], $result['message'])
            : ApiResponse::error(42205, $result['message']);
    }

    /**
     * 取消任务
     */
    public function apiTaskCancel(Request $request, $id): array
    {
        $task = CompressTask::find($id);
        if (! $task) {
            return ApiResponse::error(40401, '任务不存在');
        }

        $this->tasks->cancelTask($task);

        return ApiResponse::success(null, '任务已取消');
    }

    /**
     * 任务列表（layui table）
     */
    public function apiTaskList(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->input('page', 1));
        // 分页参数统一读 per_page，与前端 table.render 的 request.limitName 对齐（常见问题第 13 章）
        $limit = max(1, min(100, (int) $request->input('per_page', 15)));
        $status = trim((string) $request->input('status', ''));

        $query = CompressTask::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id');

        $total = $query->count();
        $list = $query->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->tableJson($list->toArray(), $total);
    }

    /**
     * 任务详情
     */
    public function apiTaskDetail($id): array
    {
        $task = CompressTask::find($id);
        if (! $task) {
            return ApiResponse::error(40401, '任务不存在');
        }

        $summary = CompressItem::query()
            ->where('task_id', $task->id)
            ->selectRaw('status, COUNT(*) AS c, COALESCE(SUM(old_size), 0) AS total_bytes')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return ApiResponse::success([
            'task' => $task,
            'summary' => $summary,
        ]);
    }

    /**
     * 任务明细（layui table）
     */
    public function apiTaskItems(Request $request, $id): JsonResponse
    {
        $task = CompressTask::find($id);
        if (! $task) {
            return $this->tableJson([], 0, '任务不存在', 1);
        }

        $page = max(1, (int) $request->input('page', 1));
        // 分页参数统一读 per_page，与前端 table.render 的 request.limitName 对齐（常见问题第 13 章）
        $limit = max(1, min(100, (int) $request->input('per_page', 15)));
        $status = trim((string) $request->input('status', ''));

        $query = CompressItem::query()
            ->where('task_id', $task->id)
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id');

        $total = $query->count();
        $list = $query->offset(($page - 1) * $limit)->limit($limit)->get();

        $rows = $list->map(function (CompressItem $item) {
            return [
                'id' => $item->id,
                'attachment_id' => $item->attachment_id,
                'app_id' => $item->app_id ?: '系统',
                'name' => $item->name,
                'old_url' => $item->old_url,
                'new_url' => $item->new_url,
                'old_ext' => $item->old_ext,
                'new_ext' => $item->new_ext,
                'old_size' => (int) $item->old_size,
                'new_size' => (int) $item->new_size,
                'saved_percent' => $item->savedPercent(),
                'status' => $item->status,
                'reason' => $item->reason,
                'error' => $item->error,
                'shared_count' => (int) $item->shared_count,
                'original_deleted' => (int) $item->original_deleted,
                'reference_total' => is_array($item->references) ? array_sum(array_column($item->references, 'count')) : 0,
                'references' => $item->references,
                // 手工组装的数组不经过模型的 toArray()，Carbon 需在此显式格式化，避免输出 ISO 8601
                'executed_at' => $item->executed_at?->format('Y-m-d H:i:s'),
            ];
        });

        return $this->tableJson($rows->toArray(), $total);
    }

    /**
     * layui table 协议响应
     *
     * layui 表格要求顶层 `count` + `data`，与 ApiResponse 的
     * {code,message,data,timestamp} 结构不兼容，无法直接复用；
     * 此处统一封装，避免各处散写 response()->json。
     */
    protected function tableJson(array $rows, int $count, string $message = 'success', int $code = 0): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'count' => $count,
            'data' => $rows,
        ]);
    }
}
