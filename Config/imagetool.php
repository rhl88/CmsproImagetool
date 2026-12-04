<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 默认压缩策略
    |--------------------------------------------------------------------------
    | 这里的值只是兜底：真正生效的优先级为
    | 系统配置（apps.cmspro.imagetool.*） > 本文件默认值。
    */

    // 进入压缩候选的最小体积（KB）
    'min_size_kb' => 200,

    // WebP 输出质量 0-100
    'quality' => 80,

    // 压缩成功后是否删除原图
    'delete_original' => false,

    // 允许解码的最大像素数（万），超过直接跳过，避免 GD 吃满内存
    'max_pixels' => 4000,

    // 已是 WebP 的附件是否重复压缩
    'skip_webp' => true,

    // 是否按 EXIF 方向校正像素
    'keep_exif_orientation' => true,

    // 引用扫描范围：auto（按 app_id 定位）/ all（全部应用表）
    'scan_scope' => 'auto',

    // 可参与压缩的源格式（GD 能解码且转 WebP 有收益的）
    'source_extensions' => ['jpg', 'jpeg', 'jfif', 'png', 'bmp'],

    // 单批执行张数，避免请求超时
    'batch_size' => 3,

    // 单次扫描最多生成的候选数，防止误操作压垮磁盘
    'max_scan_items' => 300,
];
