<?php
declare(strict_types=1);

namespace app\common\model;

class CheckinTaskSlot extends BaseModel
{
    protected $name = 'checkin_task_slots';

    public static function ofTask(int $taskId): array
    {
        return self::where('task_id', $taskId)
            ->order('sort', 'asc')->order('id', 'asc')
            ->select()->toArray();
    }
}
