<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Apps\CmsproImagetool\Models\CompressItem;
use App\Apps\CmsproImagetool\Models\CompressTask;
use App\Models\Attachment;
use Illuminate\Support\Str;

/**
 * 预检：在真正压缩之前，把每一项能不能压、压完会牵连到谁，先查清楚
 *
 * 预检只读不写业务数据（只回填本应用的 items 表），任何一项不通过都不会被压缩。
 */
class PreflightService
{
    public function __construct(
        protected DiskService $disk,
        protected ReferenceScanner $references,
        protected CompressorService $compressor,
        protected ScannerService $scanner,
    ) {
    }

    /**
     * 处理一批待预检项
     *
     * @return array{processed: int, remain: int, ready: int, skipped: int}
     */
    public function preflightBatch(CompressTask $task, int $limit = 10): array
    {
        $items = CompressItem::query()
            ->where('task_id', $task->id)
            ->where('status', 'pending')
            ->orderByDesc('old_size')
            ->limit(max(1, $limit))
            ->get();

        if ($items->isEmpty()) {
            $this->refreshTaskCounters($task);

            return ['processed' => 0, 'remain' => $this->remain($task), 'ready' => 0, 'skipped' => 0];
        }

        $readyItems = [];
        $readyCount = 0;
        $skippedCount = 0;

        foreach ($items as $item) {
            $outcome = $this->inspect($item, $task);

            if ($outcome['status'] === 'ready') {
                $readyItems[] = $item;
                $readyCount++;
            } else {
                $skippedCount++;
            }

            $item->save();
        }

        // 引用扫描按 app_id 分组批量执行，避免每个附件都全表扫一遍
        $this->scanReferences($readyItems, (string) ($task->scan_scope ?: 'auto'));

        $this->refreshTaskCounters($task);

        return [
            'processed' => $items->count(),
            'remain' => $this->remain($task),
            'ready' => $readyCount,
            'skipped' => $skippedCount,
        ];
    }

    /**
     * 单项静态检查：环境、文件、目标冲突、共享记录
     *
     * @return array{status: string}
     */
    protected function inspect(CompressItem $item, CompressTask $task): array
    {
        if (! $this->compressor->isAvailable()) {
            return $this->markSkipped($item, 'unsupported-env', '服务端缺少 GD 或 WebP 编码能力');
        }

        if (! $this->disk->isLocal($item->disk)) {
            return $this->markSkipped($item, 'unsupported-disk', '仅支持本地磁盘，当前磁盘为 '.$item->disk);
        }

        $absolute = $this->disk->absolute($item->disk, $item->old_path);
        if ($absolute === null || ! is_file($absolute)) {
            return $this->markSkipped($item, 'file-missing', '原文件不存在：'.$item->old_path);
        }

        // 附件记录体积与实际文件差异过大时提示，但不阻断
        $actualSize = (int) filesize($absolute);
        if ($item->old_size > 0 && abs($actualSize - $item->old_size) > max(1024, $item->old_size * 0.1)) {
            $item->old_size = $actualSize;
        }

        // 同一物理文件被多条附件记录共用：压缩后这些记录必须一起改指向
        $item->shared_count = Attachment::query()
            ->where('disk', $item->disk)
            ->where('path', $item->old_path)
            ->where('id', '!=', $item->attachment_id)
            ->count();

        // 目标路径冲突：已有别的文件占用 xxx.webp，或本任务内另一个候选也指向同一目标，
        // 都改用随机名，避免互相覆盖
        $targetAbsolute = $this->disk->absolute($item->disk, $item->new_path);
        $conflict = ($targetAbsolute !== null && is_file($targetAbsolute))
            || CompressItem::query()
                ->where('task_id', $task->id)
                ->where('id', '!=', $item->id)
                ->where('disk', $item->disk)
                ->where('new_path', $item->new_path)
                ->exists();

        if ($conflict) {
            $replacement = $this->scanner->buildTargetPath(
                $this->withRandomName($item->old_path),
                $this->withRandomName($item->old_url)
            );
            $item->new_path = $replacement['path'];
            $item->new_url = $replacement['url'];
            $item->reason = 'target-renamed';
        } else {
            $item->reason = $item->reason === '' ? 'ok' : $item->reason;
        }

        $item->status = 'ready';
        $item->error = null;

        return ['status' => 'ready'];
    }

    /**
     * 批量扫描引用：同 app_id 的项合并成一次扫描
     *
     * @param  array<int, CompressItem>  $items
     * @param  string  $scope  扫描范围：auto=仅所属应用表，all=全部应用数据表
     */
    protected function scanReferences(array $items, string $scope = 'auto'): void
    {
        if ($items === []) {
            return;
        }

        $groups = [];

        foreach ($items as $item) {
            $groups[(string) ($item->app_id ?? '')][] = $item;
        }

        foreach ($groups as $appId => $groupItems) {
            $tables = $this->references->resolveTables($appId === '' ? null : $appId, $scope);
            $urls = array_values(array_filter(array_map(fn (CompressItem $i) => $i->old_url, $groupItems)));

            $found = $this->references->scanUrls($urls, $tables);

            foreach ($groupItems as $item) {
                $refs = $found[$item->old_url] ?? [];
                $item->references = $refs === [] ? null : $refs;

                // 没有任何引用并不意味着不能压，只是改后缀不会牵连业务数据；
                // 这里保留 ready，由界面提示「无引用，仅更新附件表」
                if ($item->reason === '') {
                    $item->reason = 'ok';
                }

                $item->save();
            }
        }
    }

    protected function markSkipped(CompressItem $item, string $reason, string $message): array
    {
        $item->status = 'skipped';
        $item->reason = $reason;
        $item->error = $message;

        return ['status' => 'skipped'];
    }

    /**
     * 把文件名主干换成随机串，用于目标路径冲突时的兜底命名
     */
    protected function withRandomName(string $path): string
    {
        $info = pathinfo($path);
        $directory = $info['dirname'] ?? '.';
        $extension = $info['extension'] ?? '';
        $fileName = Str::random(40).($extension !== '' ? '.'.$extension : '');

        return ($directory !== '.' && $directory !== '') ? $directory.'/'.$fileName : $fileName;
    }

    protected function remain(CompressTask $task): int
    {
        return CompressItem::query()
            ->where('task_id', $task->id)
            ->where('status', 'pending')
            ->count();
    }

    /**
     * 回写任务级统计
     */
    public function refreshTaskCounters(CompressTask $task): void
    {
        $counts = CompressItem::query()
            ->where('task_id', $task->id)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $task->total = (int) $counts->sum();
        $task->ready_count = (int) ($counts['ready'] ?? 0);
        $task->skipped_count = (int) ($counts['skipped'] ?? 0);
        $task->done_count = (int) ($counts['done'] ?? 0);
        $task->failed_count = (int) ($counts['failed'] ?? 0);

        if ($task->status === 'scanned' && $task->total > 0 && $this->remain($task) < $task->total) {
            $task->status = 'preflighted';
        }

        $task->save();
    }
}
