<?php

namespace App\Apps\CmsproImagetool;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Install
{
    public function install(): void
    {
        $this->runMigrations();
    }

    public function uninstall(): void
    {
        $this->rollbackMigrations();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
    }

    protected function runMigrations(): void
    {
        $migrationFiles = glob(__DIR__.'/Migrations/*.php');

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! method_exists($migration, 'up')) {
                continue;
            }

            try {
                $migration->up();

                DB::table('migrations')->insert([
                    'migration' => $migrationName,
                    'batch' => (int) DB::table('migrations')->max('batch') + 1,
                ]);
            } catch (\Throwable $e) {
                Log::error('图片压缩应用迁移执行失败', [
                    'app' => 'cmspro.imagetool',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);

                // 静默吞掉会让安装以「成功」收场却缺表，必须向上抛出由安装器回滚
                throw $e;
            }
        }
    }

    protected function rollbackMigrations(): void
    {
        $migrationFiles = glob(__DIR__.'/Migrations/*.php');

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (! DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! method_exists($migration, 'down')) {
                continue;
            }

            try {
                $migration->down();

                DB::table('migrations')->where('migration', $migrationName)->delete();
            } catch (\Throwable $e) {
                Log::error('图片压缩应用迁移回滚失败', [
                    'app' => 'cmspro.imagetool',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        }
    }
}
