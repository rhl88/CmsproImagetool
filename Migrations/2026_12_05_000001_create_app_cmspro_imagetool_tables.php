<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_imagetool_tasks')) {
            Schema::create('app_cmspro_imagetool_tasks', function (Blueprint $table) {
                $table->bigIncrements('id')->comment('主键ID');
                $table->string('status', 20)->default('scanned')->comment('状态：scanned/preflighted/running/done/failed/cancelled');
                $table->unsignedInteger('min_size_kb')->default(200)->comment('进入候选的最小体积（KB）');
                $table->unsignedTinyInteger('quality')->default(80)->comment('WebP 输出质量 0-100');
                $table->string('target_format', 10)->default('webp')->comment('目标格式');
                $table->unsignedTinyInteger('delete_original')->default(0)->comment('压缩后是否删除原图：0否 1是');
                $table->string('scan_scope', 20)->default('auto')->comment('引用扫描范围：auto/all');
                $table->unsignedInteger('total')->default(0)->comment('候选附件总数');
                $table->unsignedInteger('ready_count')->default(0)->comment('预检通过数量');
                $table->unsignedInteger('skipped_count')->default(0)->comment('预检跳过数量');
                $table->unsignedInteger('done_count')->default(0)->comment('已压缩成功数量');
                $table->unsignedInteger('failed_count')->default(0)->comment('压缩失败数量');
                $table->unsignedBigInteger('saved_bytes')->default(0)->comment('累计节省字节数');
                $table->json('options')->nullable()->comment('本次任务使用的策略快照');
                $table->text('error')->nullable()->comment('任务级错误信息');
                $table->timestamp('started_at')->nullable()->comment('开始执行时间');
                $table->timestamp('finished_at')->nullable()->comment('执行结束时间');
                $table->timestamp('create_time')->nullable()->comment('创建时间');
                $table->timestamp('update_time')->nullable()->comment('更新时间');

                $table->index('status');
                $table->index('create_time');
            });

            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `app_cmspro_imagetool_tasks` COMMENT '图片压缩任务表'");
            }
        }

        if (! Schema::hasTable('app_cmspro_imagetool_items')) {
            Schema::create('app_cmspro_imagetool_items', function (Blueprint $table) {
                $table->bigIncrements('id')->comment('主键ID');
                $table->unsignedBigInteger('task_id')->comment('所属任务ID');
                $table->unsignedBigInteger('attachment_id')->comment('附件ID');
                $table->string('app_id', 64)->nullable()->comment('附件所属应用ID，空为系统级');
                $table->string('name', 255)->default('')->comment('附件原始文件名');
                $table->string('disk', 20)->default('public_uploads')->comment('存储磁盘');
                $table->string('old_path', 500)->default('')->comment('压缩前相对路径');
                $table->string('old_url', 500)->default('')->comment('压缩前访问地址');
                $table->string('old_ext', 10)->default('')->comment('压缩前扩展名');
                $table->unsignedBigInteger('old_size')->default(0)->comment('压缩前字节数');
                $table->string('new_path', 500)->default('')->comment('压缩后相对路径');
                $table->string('new_url', 500)->default('')->comment('压缩后访问地址');
                $table->string('new_ext', 10)->default('')->comment('压缩后扩展名');
                $table->unsignedBigInteger('new_size')->default(0)->comment('压缩后字节数');
                $table->string('status', 20)->default('pending')->comment('状态：pending/ready/skipped/failed/done/rolled_back');
                $table->string('reason', 50)->default('')->comment('预检或执行结论码');
                $table->json('references')->nullable()->comment('预检发现的引用位置清单');
                $table->unsignedInteger('shared_count')->default(0)->comment('同一物理文件的其他附件记录数');
                $table->unsignedTinyInteger('original_deleted')->default(0)->comment('原图是否已删除：0否 1是');
                $table->text('error')->nullable()->comment('失败原因');
                $table->timestamp('executed_at')->nullable()->comment('执行完成时间');
                $table->timestamp('create_time')->nullable()->comment('创建时间');
                $table->timestamp('update_time')->nullable()->comment('更新时间');

                $table->index('task_id');
                $table->index('attachment_id');
                $table->index('status');
            });

            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `app_cmspro_imagetool_items` COMMENT '图片压缩任务明细表'");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_imagetool_items');
        Schema::dropIfExists('app_cmspro_imagetool_tasks');
    }
};
