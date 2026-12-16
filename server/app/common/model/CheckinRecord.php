<?php
declare(strict_types=1);

namespace app\common\model;

class CheckinRecord extends BaseModel
{
    protected $name = 'checkin_records';

    protected $json = ['images'];

    protected $jsonAssoc = true;

    /** 某用户在某任务的累计打卡次数 */
    public static function countOfUser(int $taskId, int $userId): int
    {
        return (int) self::where('task_id', $taskId)->where('user_id', $userId)->count();
    }

    /** 某用户今天在该任务的打卡次数 */
    public static function countOfUserToday(int $taskId, int $userId, string $date): int
    {
        return (int) self::where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('checkin_date', $date)
            ->count();
    }

    /** 某用户今天在该任务已打卡的时段 ID */
    public static function checkedSlotIds(int $taskId, int $userId, string $date): array
    {
        return array_map('intval', self::where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('checkin_date', $date)
            ->column('slot_id'));
    }
}
