<?php

namespace App\Apps\CmsproImagetool\Models;

use App\Models\Attachment;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompressItem extends BaseModel
{
    protected $table = 'app_cmspro_imagetool_items';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'task_id',
        'attachment_id',
        'app_id',
        'name',
        'disk',
        'old_path',
        'old_url',
        'old_ext',
        'old_size',
        'new_path',
        'new_url',
        'new_ext',
        'new_size',
        'status',
        'reason',
        'references',
        'shared_count',
        'original_deleted',
        'error',
        'executed_at',
    ];

    protected $casts = [
        'references' => 'array',
        'old_size' => 'integer',
        'new_size' => 'integer',
        'shared_count' => 'integer',
        'original_deleted' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
        'executed_at' => 'datetime:Y-m-d H:i:s',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(CompressTask::class, 'task_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'attachment_id');
    }

    /**
     * 节省比例（0-100 的整数），无收益或未压缩时返回 0
     */
    public function savedPercent(): int
    {
        if ($this->old_size <= 0 || $this->new_size <= 0 || $this->new_size >= $this->old_size) {
            return 0;
        }

        return (int) round((1 - $this->new_size / $this->old_size) * 100);
    }
}
