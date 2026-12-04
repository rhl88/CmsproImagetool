<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Services\ReferenceScanner;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 业务数据引用扫描测试
 *
 * 这是整个应用风险最高的一段：要在任意应用的数据表里找出图片 URL 并原地替换。
 * 测的是「表/列发现、URL 命中、替换、转义」四件事，SQL 必须同时兼容
 * MySQL（生产）与 SQLite（测试内存库）。
 */
class ReferenceScannerTest extends CmsproImagetoolTestCase
{
    private const DEMO_TABLE = 'app_test_demo_articles';

    private ReferenceScanner $scanner;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create(self::DEMO_TABLE, function (Blueprint $table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->string('cover')->nullable();
            $table->integer('view_count')->default(0);
        });

        $this->scanner = app(ReferenceScanner::class);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::DEMO_TABLE);

        parent::tearDown();
    }

    public function test_按应用id定位到对应的应用表(): void
    {
        $tables = $this->scanner->resolveTables('test.demo');

        $this->assertContains(self::DEMO_TABLE, $tables);
        $this->assertNotContains('attachments', $tables, '应用表清单不应包含框架表');
    }

    public function test_应用id不匹配时定位不到该表(): void
    {
        $tables = $this->scanner->resolveTables('cmspro.other');

        $this->assertNotContains(self::DEMO_TABLE, $tables);
    }

    public function test_范围设为all时返回全部应用表(): void
    {
        $tables = $this->scanner->resolveTables('test.demo', 'all');

        $this->assertContains(self::DEMO_TABLE, $tables);
    }

    public function test_能识别字段类型并排除数值列(): void
    {
        $columns = $this->scanner->textColumns(self::DEMO_TABLE);

        $this->assertContains('content', $columns);
        $this->assertContains('cover', $columns);
        $this->assertNotContains('view_count', $columns, '整型列不应参与文本扫描');
    }

    public function test_扫描命中正文与封面里的同一张图(): void
    {
        $url = '/uploads/demo/2026/12/01/photo.png';

        DB::table(self::DEMO_TABLE)->insert([
            ['title' => 'A', 'content' => '<p>图：'.$url.'</p>', 'cover' => $url],
            ['title' => 'B', 'content' => '无关内容', 'cover' => ''],
        ]);

        $result = $this->scanner->scanUrls([$url], [self::DEMO_TABLE]);

        $this->assertArrayHasKey($url, $result);
        $refs = $result[$url];
        $this->assertNotEmpty($refs);

        $byColumn = [];
        foreach ($refs as $ref) {
            $byColumn[$ref['column']] = $ref['count'];
        }

        $this->assertSame(1, $byColumn['content'] ?? 0);
        $this->assertSame(1, $byColumn['cover'] ?? 0);
    }

    public function test_未引用的图片返回空清单(): void
    {
        DB::table(self::DEMO_TABLE)->insert([
            ['title' => 'A', 'content' => '<p>没图片</p>', 'cover' => ''],
        ]);

        $result = $this->scanner->scanUrls(['/uploads/demo/none.png'], [self::DEMO_TABLE]);

        $this->assertSame([], $result['/uploads/demo/none.png']);
    }

    public function test_替换后正文与封面的地址同步变为webp(): void
    {
        $old = '/uploads/demo/2026/12/01/photo.png';
        $new = '/uploads/demo/2026/12/01/photo.webp';

        DB::table(self::DEMO_TABLE)->insert([
            'title' => 'A',
            'content' => '<img src="'.$old.'">',
            'cover' => $old,
        ]);

        $affected = $this->scanner->replaceUrl(self::DEMO_TABLE, 'content', $old, $new);
        $this->assertSame(1, $affected);

        $affected = $this->scanner->replaceUrl(self::DEMO_TABLE, 'cover', $old, $new);
        $this->assertSame(1, $affected);

        $row = DB::table(self::DEMO_TABLE)->first();
        $this->assertStringContainsString($new, $row->content);
        $this->assertStringNotContainsString($old, $row->content);
        $this->assertSame($new, $row->cover);
    }

    public function test_替换同时处理json中的斜杠转义形式(): void
    {
        $old = '/uploads/demo/2026/12/01/photo.png';
        $new = '/uploads/demo/2026/12/01/photo.webp';

        DB::table(self::DEMO_TABLE)->insert([
            'title' => 'A',
            'content' => '{"src":"\\/uploads\\/demo\\/2026\\/12\\/01\\/photo.png"}',
            'cover' => '',
        ]);

        $this->scanner->replaceUrl(self::DEMO_TABLE, 'content', $old, $new);

        $row = DB::table(self::DEMO_TABLE)->first();
        $this->assertStringContainsString('photo.webp', $row->content);
        $this->assertStringNotContainsString('photo.png', $row->content);
    }

    public function test_替换不会误伤相似文件名(): void
    {
        $old = '/uploads/demo/a.png';
        $new = '/uploads/demo/a.webp';

        DB::table(self::DEMO_TABLE)->insert([
            ['title' => 'A', 'content' => '/uploads/demo/aa.png', 'cover' => ''],
            ['title' => 'B', 'content' => '/uploads/demo/a.png', 'cover' => ''],
        ]);

        $this->scanner->replaceUrl(self::DEMO_TABLE, 'content', $old, $new);

        $rows = DB::table(self::DEMO_TABLE)->orderBy('id')->get();
        $this->assertSame('/uploads/demo/aa.png', $rows[0]->content, '相似文件名不应被替换');
        $this->assertSame($new, $rows[1]->content);
    }

    public function test_替换相同地址时不做任何改动(): void
    {
        DB::table(self::DEMO_TABLE)->insert([
            'title' => 'A', 'content' => '/uploads/demo/a.png', 'cover' => '',
        ]);

        $affected = $this->scanner->replaceUrl(self::DEMO_TABLE, 'content', '/uploads/demo/a.png', '/uploads/demo/a.png');

        $this->assertSame(0, $affected);
    }
}
