<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Models\CompressItem;
use App\Apps\CmsproImagetool\Models\CompressTask;
use App\Apps\CmsproImagetool\Services\PreflightService;
use App\Apps\CmsproImagetool\Services\TaskService;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\Attachment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * 端到端流程测试：扫描 → 预检 → 压缩 → 回滚
 *
 * 这是唯一能证明「整个应用真的能用」的测试：真文件、真 GD 编码、
 * 真附件表、真业务表引用，一路走到 URL 变成 .webp 再回滚回来。
 */
class TaskFlowTest extends CmsproImagetoolTestCase
{
    private const DEMO_TABLE = 'app_test_demo_pages';

    private const IMAGE_EXTENSIONS = ['png'];

    private string $uploadDir;

    private string $relativeDir;

    private TaskService $tasks;

    private PreflightService $preflight;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uploadDir = public_path('uploads/_imagetool_test_'.uniqid());
        $this->relativeDir = '_imagetool_test_'.uniqid();

        // 目录名要与附件 path 前缀一致，便于断言
        $this->uploadDir = public_path('uploads/'.$this->relativeDir);
        File::ensureDirectoryExists($this->uploadDir);

        Schema::create(self::DEMO_TABLE, function (Blueprint $table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->text('content')->nullable();
        });

        $this->tasks = app(TaskService::class);
        $this->preflight = app(PreflightService::class);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::DEMO_TABLE);

        if (is_dir($this->uploadDir)) {
            File::deleteDirectory($this->uploadDir);
        }

        parent::tearDown();
    }

    public function test_完整流程压缩并把附件与业务引用改为webp(): void
    {
        [$attachment, $sourcePath] = $this->createAttachment();

        $oldUrl = $attachment->url;
        $newUrl = str_replace('.png', '.webp', $oldUrl);

        DB::table(self::DEMO_TABLE)->insert([
            'title' => '引用页',
            'content' => '<img src="'.$oldUrl.'">',
        ]);

        // ---------- 扫描 ----------
        $created = $this->tasks->createTask(['min_size_kb' => 1, 'quality' => 80, 'delete_original' => 0]);
        $this->assertSame('', $created['error'], '扫描应成功');
        $this->assertNotNull($created['task']);

        $task = $created['task'];
        $this->assertSame(1, $task->total);
        $this->assertSame('scanned', $task->status);

        // ---------- 预检 ----------
        $guard = 0;
        do {
            $result = $this->preflight->preflightBatch($task, 10);
            $guard++;
        } while ($result['remain'] > 0 && $guard < 10);

        $item = CompressItem::where('task_id', $task->id)->first();
        $this->assertNotNull($item);
        $this->assertSame('ready', $item->status, '预检应判定可压缩，原因：'.$item->reason);
        $this->assertSame($newUrl, $item->new_url);
        $this->assertNotEmpty($item->references, '应扫描到业务表引用');

        // ---------- 执行 ----------
        $executed = $this->tasks->executeBatch($task, 5);
        $this->assertSame(1, $executed['done']);
        $this->assertSame(0, $executed['failed']);

        $item = $item->fresh();
        $this->assertSame('done', $item->status);
        $this->assertGreaterThan(0, (int) $item->new_size);
        $this->assertLessThan((int) $item->old_size, (int) $item->new_size);

        // ---------- 磁盘 ----------
        $newAbsolute = public_path('uploads/'.ltrim($item->new_path, '/'));
        $this->assertFileExists($newAbsolute, 'WebP 文件应已落盘');
        $this->assertFileExists($sourcePath, '默认保留原图，原 PNG 应还在');

        $info = getimagesize($newAbsolute);
        $this->assertNotFalse($info);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);

        // ---------- 附件记录 ----------
        $attachment = $attachment->fresh();
        $this->assertSame('webp', $attachment->extension);
        $this->assertSame($newUrl, $attachment->url);
        $this->assertStringEndsWith('.webp', $attachment->path);
        $this->assertSame((int) $item->new_size, (int) $attachment->size);
        $this->assertSame('image', $attachment->category);

        // ---------- 业务表引用 ----------
        $row = DB::table(self::DEMO_TABLE)->first();
        $this->assertStringContainsString($newUrl, $row->content);
        $this->assertStringNotContainsString($oldUrl, $row->content);

        // ---------- 任务收尾 ----------
        $task = $task->fresh();
        $this->assertSame('done', $task->status);
        $this->assertSame(1, (int) $task->done_count);
        $this->assertGreaterThan(0, (int) $task->saved_bytes);

        // ---------- 回滚 ----------
        $rollback = $this->tasks->rollbackItem($item->fresh());
        $this->assertTrue($rollback['ok'], '回滚应成功：'.($rollback['message'] ?? ''));

        $attachment = $attachment->fresh();
        $this->assertSame('png', $attachment->extension);
        $this->assertSame($oldUrl, $attachment->url);

        $row = DB::table(self::DEMO_TABLE)->first();
        $this->assertStringContainsString($oldUrl, $row->content);
        $this->assertStringNotContainsString($newUrl, $row->content);
    }

    public function test_开启清理原图后压缩成功会删除原文件(): void
    {
        [$attachment, $sourcePath] = $this->createAttachment();

        $created = $this->tasks->createTask(['min_size_kb' => 1, 'quality' => 80, 'delete_original' => 1]);
        $this->assertNotNull($created['task']);
        $task = $created['task'];

        $this->preflight->preflightBatch($task, 10);
        $this->tasks->executeBatch($task, 5);

        $item = CompressItem::where('task_id', $task->id)->first();
        $this->assertSame('done', $item->status);
        $this->assertSame(1, (int) $item->original_deleted);
        $this->assertFileDoesNotExist($sourcePath, '开启清理后原 PNG 应被删除');
        $this->assertFileExists(public_path('uploads/'.ltrim($item->new_path, '/')));
    }

    public function test_阈值高于图片体积时不产生候选(): void
    {
        $this->createAttachment();

        $created = $this->tasks->createTask(['min_size_kb' => 100000, 'quality' => 80]);

        $this->assertNull($created['task']);
        $this->assertStringContainsString('没有符合条件', $created['error']);
    }

    public function test_不支持的格式不会进入候选(): void
    {
        // 造一条 svg 附件记录（有文件但格式不支持）
        $relative = $this->relativeDir.'/vector.svg';
        file_put_contents(public_path('uploads/'.$relative), '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        Attachment::create([
            'name' => 'vector.svg',
            'path' => $relative,
            'url' => '/uploads/'.$relative,
            'mime_type' => 'image/svg+xml',
            'extension' => 'svg',
            'size' => 4096,
            'disk' => 'public_uploads',
            'category' => 'image',
            'app_id' => 'test.demo',
            'status' => 1,
        ]);

        $created = $this->tasks->createTask(['min_size_kb' => 1, 'quality' => 80]);

        $this->assertNull($created['task'], 'svg 不应进入压缩候选');
    }

    /**
     * 建一张真实噪声 PNG 与对应附件记录
     *
     * @return array{0: Attachment, 1: string}
     */
    private function createAttachment(): array
    {
        $fileName = 'photo_'.uniqid().'.png';
        $relative = $this->relativeDir.'/'.$fileName;
        $absolute = public_path('uploads/'.$relative);

        $this->makeNoisePng($absolute, 600, 450);

        $attachment = Attachment::create([
            'name' => $fileName,
            'path' => $relative,
            'url' => '/uploads/'.$relative,
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => (int) filesize($absolute),
            'disk' => 'public_uploads',
            'category' => 'image',
            'app_id' => 'test.demo',
            'status' => 1,
        ]);

        return [$attachment, $absolute];
    }

    private function makeNoisePng(string $path, int $width, int $height): void
    {
        $image = imagecreatetruecolor($width, $height);

        $palette = [];
        for ($i = 0; $i < 256; $i++) {
            $palette[$i] = imagecolorallocate($image, $i, ($i * 7) % 256, ($i * 13) % 256);
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($image, $x, $y, $palette[random_int(0, 255)]);
            }
        }

        imagepng($image, $path, 6);
        imagedestroy($image);
    }
}
