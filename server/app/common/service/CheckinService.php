<?php
declare(strict_types=1);

namespace app\common\service;

use app\common\integration\yiban\OrgProviderInterface;
use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinTaskSlot;
use app\common\model\User;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\facade\Db;

/**
 * 打卡核心逻辑
 *
 * 打卡能不能提交，取决于四件事，按顺序判：
 *   1. 任务存在且已启用
 *   2. 今天在任务起止日期内、且是打卡日（自定义周几）
 *   3. 用户在任务的允许打卡范围内
 *   4. 所选时段属于本任务、今天还没打过、当前时间在时段内
 */
class CheckinService
{
    /**
     * 今天的时段及我的打卡状态
     *
     * @return array<int, array{id:int,name:string,start_time:string,end_time:string,checked:bool,in_window:bool}>
     */
    public static function todaySlots(CheckinTask $task, int $userId, ?string $date = null): array
    {
        $today = $date ?: date('Y-m-d');
        $slots = CheckinTaskSlot::ofTask((int) $task->getKey());
        $checked = CheckinRecord::checkedSlotIds((int) $task->getKey(), $userId, $today);
        $now = date('H:i');

        $list = [];
        foreach ($slots as $slot) {
            $id = (int) $slot['id'];
            $list[] = [
                'id'         => $id,
                'name'       => (string) $slot['name'],
                'start_time' => (string) $slot['start_time'],
                'end_time'   => (string) $slot['end_time'],
                'checked'    => in_array($id, $checked, true),
                'in_window'  => self::isInWindow($slot, $now),
            ];
        }

        return $list;
    }

    /** 当前时间是否落在时段内（支持跨零点时段，如 22:00-02:00） */
    public static function isInWindow(array|CheckinTaskSlot $slot, string $now): bool
    {
        $slot  = is_array($slot) ? $slot : $slot->toArray();
        $start = (string) $slot['start_time'];
        $end   = (string) $slot['end_time'];

        if ($start <= $end) {
            return $now >= $start && $now <= $end;
        }
        // 跨零点：22:00 之后或 02:00 之前都算
        return $now >= $start || $now <= $end;
    }

    /**
     * 用户是否在任务的允许打卡范围内
     *
     * 未设置范围 = 全校可打。真实机构树未接入时退化为「全校」，
     * 与 PRD「支持按易班组织机构设置范围」的预留一致。
     */
    public static function inScope(CheckinTask $task, User $user): bool
    {
        $scopeIds = $task->scopeOrgIds();
        if ($scopeIds === []) {
            return true;
        }

        $provider = IntegrationService::org();
        /** @var OrgProviderInterface $provider */
        $userOrgId = trim((string) $user->getData('yb_org_id'));

        // 机构树没同步时，按学院名精确匹配兜底，避免全校都打不了卡
        if (!$provider->isAvailable()) {
            $names = Db::name('yb_org')->whereIn('yb_org_id', $scopeIds)->column('name');
            $college = trim((string) $user->getData('college'));
            if ($college !== '' && in_array($college, array_map('strval', $names), true)) {
                return true;
            }
            // 没有学院信息的用户：范围内选了具体学院，就不放行
            return $userOrgId !== '' && $provider->inScope($userOrgId, $scopeIds);
        }

        return $provider->inScope($userOrgId, $scopeIds);
    }

    /**
     * 校验并提交一次打卡
     *
     * @param array{slot_id:int, content:string, images:array} $input
     * @return array 打卡记录（已补上用户与时段信息）
     */
    public static function submit(CheckinTask $task, User $user, array $input): array
    {
        $taskId = (int) $task->getKey();
        $userId = (int) $user->getKey();
        $today  = date('Y-m-d');

        if ((int) $task->getData('status') !== CheckinTask::STATUS_ENABLED) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND, '打卡任务未发布');
        }

        if (!$task->isCheckinDay($today)) {
            if ($task->phase($today) !== 'ongoing') {
                throw new ApiException(ApiCode::TASK_CLOSED);
            }
            throw new ApiException(ApiCode::NOT_WEEKDAY, '今天不是这个任务的打卡日');
        }

        if (!self::inScope($task, $user)) {
            throw new ApiException(ApiCode::OUT_OF_SCOPE);
        }

        $slotId = (int) ($input['slot_id'] ?? 0);
        $slot   = CheckinTaskSlot::where('id', $slotId)->where('task_id', $taskId)->find();
        if (!$slot) {
            throw new ApiException(ApiCode::SLOT_INVALID);
        }

        $content = trim((string) ($input['content'] ?? ''));
        $images  = array_values(array_filter((array) ($input['images'] ?? []), 'is_string'));
        $images  = array_map(static fn ($p) => ltrim($p, '/'), $images);
        $images  = array_slice($images, 0, self::maxImages());

        if ($content === '' && $images === []) {
            throw new ApiException(ApiCode::CONTENT_EMPTY);
        }
        if ($content === '' && self::contentRequired()) {
            throw new ApiException(ApiCode::CONTENT_EMPTY, '请填写打卡内容');
        }

        if (!self::isInWindow($slot, date('H:i'))) {
            throw new ApiException(
                ApiCode::NOT_IN_WINDOW,
                sprintf('「%s」的打卡时间是 %s-%s，当前不在时段内', $slot['name'], $slot['start_time'], $slot['end_time'])
            );
        }

        $exists = CheckinRecord::where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('slot_id', $slotId)
            ->where('checkin_date', $today)
            ->find();
        if ($exists) {
            throw new ApiException(ApiCode::ALREADY_CHECKED);
        }

        $record = CheckinRecord::create([
            'task_id'      => $taskId,
            'slot_id'      => $slotId,
            'user_id'      => $userId,
            'checkin_date' => $today,
            'content'      => $content,
            'images'       => $images,
        ]);

        // 冗余计数：次数 +1，人数按去重后的实际人数重算（人少，代价可以忽略）
        $participantCount = (int) Db::name('checkin_records')
            ->where('task_id', $taskId)->count('DISTINCT user_id');
        Db::name('checkin_tasks')->where('id', $taskId)->update([
            'record_count'      => Db::raw('record_count + 1'),
            'participant_count' => $participantCount,
        ]);

        IntegrationService::active()->report($userId, (string) $user->getData('yb_user_id'), 'checkin', 'record', (int) $record->getKey());

        // 重新读一次，带上数据库默认值（like_count 等）
        $record = CheckinRecord::find((int) $record->getKey());

        return self::recordPayload($record, $slot, $task);
    }

    /** 单条打卡记录的输出结构（社区、详情共用） */
    public static function recordPayload(CheckinRecord $record, ?CheckinTaskSlot $slot = null, ?CheckinTask $task = null): array
    {
        $user = User::find((int) $record->getData('user_id'));
        $slot ??= CheckinTaskSlot::find((int) $record->getData('slot_id'));

        $images = $record->getData('images');
        $images = is_array($images)
            ? array_map(static fn ($p) => '/' . ltrim((string) $p, '/'), $images)
            : [];

        return [
            'id'          => (int) $record->getKey(),
            'task_id'     => (int) $record->getData('task_id'),
            'content'     => (string) $record->getData('content'),
            'images'      => $images,
            'like_count'  => (int) $record->getData('like_count'),
            'created_at'  => (string) $record->getData('created_at'),
            'checkin_date' => (string) $record->getData('checkin_date'),
            'slot_name'   => $slot ? (string) $slot->getData('name') : '',
            'user'        => $user ? [
                'id'         => (int) $user->getKey(),
                'real_name'  => (string) $user->getData('real_name') ?: (string) $user->getData('nickname'),
                'nickname'   => (string) $user->getData('nickname'),
                'avatar'     => (string) $user->getData('avatar'),
                'gender'     => (int) $user->getData('gender'),
                'college'    => (string) $user->getData('college'),
                'class_name' => (string) $user->getData('class_name'),
            ] : null,
        ];
    }

    public static function maxImages(): int
    {
        $value = (int) (new ConfigService())->get('max_images', '9');
        return $value > 0 ? $value : 9;
    }

    /** 打卡是否必须填写文字（开关在后台「打卡设置」） */
    public static function contentRequired(): bool
    {
        return (new ConfigService())->get('content_required', '0') === '1';
    }
}
