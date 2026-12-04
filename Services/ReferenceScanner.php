<?php

namespace App\Apps\CmsproImagetool\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 附件 URL 引用发现与替换
 *
 * 附件压缩会把 xxx.png 变成 xxx.webp，附件表之外凡是存了这个 URL 的业务数据
 * 都会指向旧地址。本服务负责在执行前把这些引用找出来（预检），执行后原地替换。
 *
 * 扫描范围按「附件所属应用」收敛：附件带 app_id 时只扫该应用的 app_ 数据表，
 * 不带 app_id 时才退化为扫描全部应用数据表。系统表（admins、admin_menus 等）
 * 不纳入自动替换，避免误改框架配置。
 */
class ReferenceScanner
{
    /** 允许参与 LIKE 匹配的列类型关键字 */
    private const TEXT_TYPE_KEYWORDS = ['char', 'varchar', 'text', 'string'];

    /** 单次 LIKE 查询最多拼接的 URL 数量，防止 SQL 过长 */
    private const URL_CHUNK = 30;

    /** @var array<string, array<int, string>> 表名 => 字符字段清单 */
    private array $columnCache = [];

    /** @var array<string, array<int, string>> 表名 => 全部列名 */
    private array $nameCache = [];

    /** @var array<int, string>|null 全部应用数据表缓存 */
    private ?array $appTablesCache = null;

    /**
     * 解析本次扫描要覆盖的数据表
     *
     * @param  string|null  $appId  附件所属应用 ID
     * @param  string  $scope  auto / all
     * @return array<int, string>
     */
    public function resolveTables(?string $appId, string $scope = 'auto'): array
    {
        $all = $this->allAppTables();

        if ($scope === 'all' || $appId === null || $appId === '') {
            return $all;
        }

        $prefix = 'app_'.str_replace('.', '_', strtolower($appId)).'_';

        return array_values(array_filter($all, fn (string $table) => str_starts_with($table, $prefix)));
    }

    /**
     * 批量 URL 引用扫描
     *
     * @param  array<int, string>  $urls  待扫描的 URL 列表
     * @param  array<int, string>  $tables  候选表
     * @return array<string, array<int, array{table: string, column: string, count: int, sample_ids: array<int, int>}>>
     *                                                                                                                      url => 引用清单
     */
    public function scanUrls(array $urls, array $tables): array
    {
        $urls = array_values(array_unique(array_filter($urls, fn ($u) => is_string($u) && $u !== '')));
        $result = array_fill_keys($urls, []);

        if ($urls === [] || $tables === []) {
            return $result;
        }

        foreach ($tables as $table) {
            $columns = $this->textColumns($table);
            if ($columns === []) {
                continue;
            }

            // 先用整表一次查询筛掉「这张表根本没引用」的情况
            $matchedUrls = $this->matchUrlsInTable($table, $columns, $urls);
            if ($matchedUrls === []) {
                continue;
            }

            // 命中的表再逐字段定位，字段数通常个位数，代价很小
            foreach ($matchedUrls as $url) {
                foreach ($columns as $column) {
                    $count = $this->countByColumn($table, $column, $url);
                    if ($count <= 0) {
                        continue;
                    }

                    $result[$url][] = [
                        'table' => $table,
                        'column' => $column,
                        'count' => $count,
                        'sample_ids' => $this->sampleIds($table, $column, $url),
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * 把表里某字段的旧 URL 替换为新 URL
     *
     * 同时处理 JSON 序列化时的斜杠转义形式（\/uploads\/x.png），
     * 否则存成 JSON 的历史数据会漏改。
     *
     * @return int 实际影响行数
     */
    public function replaceUrl(string $table, string $column, string $oldUrl, string $newUrl): int
    {
        if ($oldUrl === '' || $newUrl === '' || $oldUrl === $newUrl) {
            return 0;
        }

        $affected = 0;
        $pairs = [[$oldUrl, $newUrl]];

        $escapedOld = str_replace('/', '\\/', $oldUrl);
        if ($escapedOld !== $oldUrl) {
            $pairs[] = [$escapedOld, str_replace('/', '\\/', $newUrl)];
        }

        foreach ($pairs as [$from, $to]) {
            $affected += DB::update(
                sprintf(
                    'UPDATE %s SET %s = REPLACE(%s, ?, ?) WHERE %s LIKE ? ESCAPE \'!\'',
                    $this->wrap($table),
                    $this->wrap($column),
                    $this->wrap($column),
                    $this->wrap($column)
                ),
                [$from, $to, $this->likePattern($from)]
            );
        }

        return $affected;
    }

    /**
     * 全部应用数据表（app_ 前缀），结果进程内缓存
     *
     * @return array<int, string>
     */
    public function allAppTables(): array
    {
        if ($this->appTablesCache !== null) {
            return $this->appTablesCache;
        }

        $tables = [];

        foreach (Schema::getTables() as $table) {
            $name = $table['name'] ?? null;
            if (is_string($name) && str_starts_with($name, 'app_')) {
                $tables[] = $name;
            }
        }

        sort($tables);

        return $this->appTablesCache = $tables;
    }

    /**
     * 取表的字符型字段（可存 URL 的字段）
     *
     * @return array<int, string>
     */
    public function textColumns(string $table): array
    {
        if (isset($this->columnCache[$table])) {
            return $this->columnCache[$table];
        }

        $columns = [];

        try {
            foreach (Schema::getColumns($table) as $column) {
                $name = $column['name'] ?? null;
                if (! is_string($name)) {
                    continue;
                }

                $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
                foreach (self::TEXT_TYPE_KEYWORDS as $keyword) {
                    if (str_contains($type, $keyword)) {
                        $columns[] = $name;
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            // 表结构异常时按「无字符字段」处理，不影响其它表
            $columns = [];
        }

        return $this->columnCache[$table] = $columns;
    }

    public function flushCache(): void
    {
        $this->columnCache = [];
        $this->nameCache = [];
        $this->appTablesCache = null;
    }

    /**
     * 一次查询判断这张表里是否出现任意一个 URL
     *
     * @param  array<int, string>  $columns
     * @param  array<int, string>  $urls
     * @return array<int, string> 命中的 URL
     */
    private function matchUrlsInTable(string $table, array $columns, array $urls): array
    {
        $matched = [];

        foreach (array_chunk($urls, self::URL_CHUNK) as $chunk) {
            $where = [];
            $bindings = [];

            foreach ($chunk as $url) {
                $where[] = $this->concatExpression($columns)." LIKE ? ESCAPE '!'";
                $bindings[] = $this->likePattern($url);
            }

            $sql = sprintf('SELECT COUNT(*) AS c FROM %s WHERE %s', $this->wrap($table), implode(' OR ', $where));

            try {
                $count = (int) (DB::selectOne($sql, $bindings)->c ?? 0);
            } catch (\Throwable $e) {
                continue;
            }

            if ($count <= 0) {
                continue;
            }

            // 有命中，逐个 URL 精确判断是哪一个（仍然只查这张表）
            foreach ($chunk as $url) {
                if ($this->countInTable($table, $columns, $url) > 0) {
                    $matched[] = $url;
                }
            }
        }

        return $matched;
    }

    /**
     * 单 URL 在整表内（跨所有字符字段）的命中行数
     *
     * @param  array<int, string>  $columns
     */
    private function countInTable(string $table, array $columns, string $url): int
    {
        $sql = sprintf(
            'SELECT COUNT(*) AS c FROM %s WHERE %s LIKE ? ESCAPE \'!\'',
            $this->wrap($table),
            $this->concatExpression($columns)
        );

        try {
            return (int) (DB::selectOne($sql, [$this->likePattern($url)])->c ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function countByColumn(string $table, string $column, string $url): int
    {
        $sql = sprintf('SELECT COUNT(*) AS c FROM %s WHERE %s LIKE ? ESCAPE \'!\'', $this->wrap($table), $this->wrap($column));

        try {
            return (int) (DB::selectOne($sql, [$this->likePattern($url)])->c ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 取少量样本行 ID，供预检界面展示「影响了哪几条」
     *
     * @return array<int, int>
     */
    private function sampleIds(string $table, string $column, string $url): array
    {
        if (! in_array('id', $this->columnNames($table), true)) {
            return [];
        }

        $sql = sprintf('SELECT %s AS id FROM %s WHERE %s LIKE ? ESCAPE \'!\' LIMIT 5', $this->wrap('id'), $this->wrap($table), $this->wrap($column));

        try {
            return array_map(fn ($row) => (int) $row->id, DB::select($sql, [$this->likePattern($url)]));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 表的所有列名（取样时判断有没有 id 主键）
     *
     * @return array<int, string>
     */
    private function columnNames(string $table): array
    {
        if (isset($this->nameCache[$table])) {
            return $this->nameCache[$table];
        }

        try {
            $names = array_map(
                fn ($column) => (string) ($column['name'] ?? ''),
                Schema::getColumns($table)
            );
        } catch (\Throwable $e) {
            $names = [];
        }

        return $this->nameCache[$table] = $names;
    }

    /**
     * 跨库兼容的多字段拼接表达式
     *
     * MySQL 用 CONCAT_WS，SQLite 没有这个函数，用 || 串联并兜住 NULL。
     *
     * @param  array<int, string>  $columns
     */
    private function concatExpression(array $columns): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $parts = array_map(fn ($c) => 'COALESCE('.$this->wrap($c).", '')", $columns);

            return '('.implode(" || '|' || ", $parts).')';
        }

        $wrapped = array_map(fn ($c) => $this->wrap($c), $columns);

        return "CONCAT_WS('|', ".implode(', ', $wrapped).')';
    }

    private function wrap(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    /**
     * 转义 LIKE 的通配符，避免 URL 里的 _ 被当成单字符通配
     *
     * 转义符刻意选 '!' 而不是反斜杠：MySQL 字符串字面量里 '\' 本身要被转义成 '\\'，
     * SQLite 的 LIKE 又默认没有转义符，两边写法对不上；'!' 在所有方言里都无需额外转义，
     * 配合 SQL 中显式的 ESCAPE '!' 可在 MySQL / SQLite 上获得完全一致的语义。
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * 构造 LIKE 模式串（两侧模糊匹配）
     */
    private function likePattern(string $value): string
    {
        return '%'.$this->escapeLike($value).'%';
    }
}
