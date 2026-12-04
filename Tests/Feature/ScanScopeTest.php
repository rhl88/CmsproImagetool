<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Models\CompressItem;
use App\Apps\CmsproImagetool\Services\PreflightService;
use App\Apps\CmsproImagetool\Services\TaskService;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\Attachment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * 引用扫描范围（scan_scope）端到端回归
 *
 * 修复前的缺陷：PreflightService::scanReferences() 把 $scope 写死为 'auto'，
 * preflightBatch() 拿到 $task 却不把 $task->scan_scope 传下去，
 * 导致「全部应用数据表」这个设置完全不生效——单元测试只测 resolveTables 所以是绿的。
 * 这里用两张不同应用的表验证 auto / all 的差异，卡住这条链路。
 */
class ScanScopeTest extends CmsproImagetoolTestCase
{
    /** 附件所属应用的表 */
    private const OWN_TABLE = 'app_test_demo_articles';

    /** 另一个应用的表，只有 all 范围才会扫到 */
    private const OTHER_TABLE = 'app_other_demo_pages';

    private string $uploadDir;

    private string $relativeDir;

    private TaskService $tasks;

    private PreflightService $preflight;

    private string $oldUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->relativeDir = '_imagetool_scope_'.uniqid();
        $this->uploadDir = public_path('uploads/'.$this->relativeDir);
        File::ensureDirectoryExists($this->uploadDir);

        Schema::create(self::OWN_TABLE, function (Blueprint $table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->text('content')->nullable();
        });

        Schema::create(self::OTHER_TABLE, function (Blueprint $table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->text('content')->nullable();
        });

        $this->tasks = app(TaskService::class);
        $this->preflight = app(PreflightService::class);

        $this->createAttachmentWithReferences();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::OWN_TABLE);
        Schema::dropIfExists(self::OTHER_TABLE);

        if (is_dir($this->uploadDir)) {
            File::deleteDirectory($this->uploadDir);
        }

        parent::tearDown();
    }

    public function test_auto范围只扫附件所属应用的表(): void
    {
        $tables = $this->preflightAndCollectTables('auto');

        $this->assertContains(self::OWN_TABLE, $tables, '应扫到附件所属应用的表');
        $this->assertNotContains(self::OTHER_TABLE, $tables, 'auto 范围不应扫到其它应用的表');
    }

    public function test_all范围扫到全部应用数据表(): void
    {
        $tables = $this->preflightAndCollectTables('all');

        $this->assertContains(self::OWN_TABLE, $tables, 'all 范围应扫到附件所属应用的表');
        $this->assertContains(self::OTHER_TABLE, $tables, 'all 范围必须扫到其它应用的表，否则设置未生效');
    }

    /**
     * 按指定范围建任务并跑完预检，返回命中引用涉及的表名
     *
     * @return array<int, string>
     */
    private function preflightAndCollectTables(string $scope): array
    {
        $created = $this->tasks->createTask([
            'min_size_kb' => 1,
            'quality' => 80,
            'delete_original' => 0,
            'scan_scope' => $scope,
        ]);

        $this->assertSame('', $created['error'], '扫描应成功');
        $this->assertNotNull($created['task']);
        $this->assertSame($scope, $created['task']->scan_scope, '任务应记录所选范围');

        $task = $created['task'];
        $guard = 0;
        do {
            $result = $this->preflight->preflightBatch($task, 10);
            $guard++;
        } while ($result['remain'] > 0 && $guard < 10);

        $item = CompressItem::where('task_id', $task->id)->first();
        $this->assertNotNull($item);
        $this->assertSame('ready', $item->status, '预检应通过，原因：'.$item->reason);
        $this->assertNotEmpty($item->references, '应扫描到业务表引用');

        return array_values(array_unique(array_column((array) $item->references, 'table')));
    }

    /**
     * 造一张真实 PNG 与附件记录，并在两张业务表里各写一条同 URL 引用
     */
    private function createAttachmentWithReferences(): void
    {
        $fileName = 'scope_'.uniqid().'.png';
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

        $this->oldUrl = (string) $attachment->url;

        DB::table(self::OWN_TABLE)->insert([
            'title' => '本应用引用',
            'content' => '<img src="'.$this->oldUrl.'">',
        ]);

        DB::table(self::OTHER_TABLE)->insert([
            'title' => '其它应用引用',
            'content' => '<img src="'.$this->oldUrl.'">',
        ]);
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
