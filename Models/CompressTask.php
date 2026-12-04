<?php

namespace App\Apps\CmsproImagetool\Models;

use App\Models\BaseModel;

class CompressTask extends BaseModel
{
    protected $table = 'app_cmspro_imagetool_tasks';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'status',
        'min_size_kb',
        'quality',
        'target_format',
        'delete_original',
        'scan_scope',
        'total',
        'ready_count',
        'skipped_count',
        'done_count',
        'failed_count',
        'saved_bytes',
        'options',
        'error',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'options' => 'array',
        'delete_original' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
        'started_at' => 'datetime:Y-m-d H:i:s',
        'finished_at' => 'datetime:Y-m-d H:i:s',
    ];
}
