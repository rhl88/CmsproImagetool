<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Models\Attachment;

/**
 * 候选扫描：从 attachments 表挑出需要压缩的图片
 *
 * 只做「挑」和「算新路径」，不落库、不压缩。真正的检查在 PreflightService。
 */
class ScannerService
{
    public function __construct(protected CompressorService $compressor)
    {
    }

    /**
     * 按体积阈值与格式白名单筛出候选附件
     *
     * @param  int  $minSizeBytes  最小体积（字节），小于该值不进候选
     * @param  array<string, mixed>  $options  skip_webp / max_items
     * @return array<int, array<string, mixed>> 待入库的明细数据
     */
    public function buildCandidates(int $minSizeBytes, array $options = []): array
    {
        $skipWebp = (bool) ($options['skip_webp'] ?? true);
        $maxItems = max(1, (int) ($options['max_items'] ?? 300));

        $extensions = $this->compressor::SOURCE_EXTENSIONS;
        if (! $skipWebp) {
            // 允许重压 WebP 时把它也放进候选；重压无收益会在压缩阶段返回 no-gain
            $extensions[] = 'webp';
        }

        $attachments = Attachment::query()
            ->where('category', 'image')
            ->where('status', 1)
            ->where('size', '>=', $minSizeBytes)
            ->whereIn('extension', $extensions)
            ->orderByDesc('size')
            ->limit($maxItems)
            ->get();

        $candidates = [];

        foreach ($attachments as $attachment) {
            $target = $this->buildTargetPath((string) $attachment->path, (string) $attachment->url);

            $candidates[] = [
                'attachment_id' => (int) $attachment->id,
                'app_id' => $attachment->app_id ?: null,
                'name' => (string) $attachment->name,
                'disk' => (string) ($attachment->disk ?: 'public_uploads'),
                'old_path' => (string) $attachment->path,
                'old_url' => (string) ($attachment->url ?? ''),
                'old_ext' => strtolower((string) $attachment->extension),
                'old_size' => (int) $attachment->size,
                'new_path' => $target['path'],
                'new_url' => $target['url'],
                'new_ext' => 'webp',
                'new_size' => 0,
                'status' => 'pending',
                'reason' => '',
                'references' => null,
                'shared_count' => 0,
                'original_deleted' => 0,
            ];
        }

        return $candidates;
    }

    /**
     * 由原路径推导压缩后的目标路径
     *
     * 默认保持目录与文件名主干、只把扩展名换成 webp（xxx.png → xxx.webp），
     * 这样引用替换可预测；目标已存在时的改名在预检阶段处理。
     *
     * @return array{path: string, url: string}
     */
    public function buildTargetPath(string $oldPath, string $oldUrl): array
    {
        $info = pathinfo($oldPath);
        $directory = $info['dirname'] ?? '.';
        $baseName = $info['filename'] ?? $oldPath;
        $fileName = $baseName.'.webp';
        $newPath = ($directory !== '.' && $directory !== '') ? $directory.'/'.$fileName : $fileName;

        if ($oldUrl !== '') {
            $urlInfo = pathinfo($oldUrl);
            $urlDir = $urlInfo['dirname'] ?? '';
            $newUrl = ($urlDir !== '.' && $urlDir !== '') ? $urlDir.'/'.$fileName : $fileName;
        } else {
            $newUrl = '/uploads/'.$newPath;
        }

        return ['path' => $newPath, 'url' => $newUrl];
    }
}
