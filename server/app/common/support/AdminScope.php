<?php
declare(strict_types=1);

namespace app\common\support;

use app\common\model\Admin;
use app\common\model\CheckinTask;

/**
 * 后台数据可见范围
 *
 * 两级发布下，所有列表查询都要过一层：
 *   校级账号（org_id=''）    → 不加条件，全校可见
 *   院级账号（org_id=计院）  → 只能看 owner_org_id = 计院 的任务
 *
 * 删除任务只有校级能做（PRD 明确：打卡任务一旦删除，记录一并删除，不可恢复）。
 */
final class AdminScope
{
    private function __construct(
        private readonly string $orgId,
        private readonly bool $schoolLevel,
        private readonly bool $manager,
    ) {
    }

    public static function of(?Admin $admin = null): self
    {
        $admin ??= CurrentAdmin::get();
        if (!$admin) {
            return new self('', false, false);
        }
        return new self($admin->orgId(), $admin->isSchoolLevel(), $admin->isManager());
    }

    public function isSchoolLevel(): bool
    {
        return $this->schoolLevel;
    }

    public function orgId(): string
    {
        return $this->orgId;
    }

    public function canManage(): bool
    {
        return $this->manager;
    }

    /**
     * 给任务查询加范围条件
     */
    public function scopeTasks($query): void
    {
        if (!$this->schoolLevel) {
            $query->where('owner_org_id', $this->orgId);
        }
    }

    /**
     * 院级管理员能看的任务 ID 列表（给记录 / 统计类查询用）
     *
     * 校级返回 null，表示不加限制。
     * 院级没有任务时返回空数组，调用方要用 whereIn([]) 而不是退化成「不限」。
     *
     * @return array<int,int>|null
     */
    public function taskIdsInScope(): ?array
    {
        if ($this->schoolLevel) {
            return null;
        }
        return array_map('intval', CheckinTask::where('owner_org_id', $this->orgId)->column('id'));
    }

    /** 能否查看某个任务的数据 */
    public function canManageTask(?CheckinTask $task): bool
    {
        if (!$task) {
            return false;
        }
        if ($this->schoolLevel) {
            return true;
        }
        return (string) $task->getData('owner_org_id') === $this->orgId;
    }

    /**
     * 能否【修改内容】
     *
     * 校级活动只有校级能改，院级活动只有本院能改 ——
     * 校级也不越权去改院级任务的内容，避免责任不清。
     */
    public function canEditTask(?CheckinTask $task): bool
    {
        if (!$task || !$this->canManage()) {
            return false;
        }

        $owner = (string) $task->getData('owner_org_id');

        if ($owner === '') {
            return $this->schoolLevel;
        }

        return !$this->schoolLevel && $owner === $this->orgId;
    }

    /**
     * 能否【启用/停用】
     *
     * 校级可以停用任何任务（包括院级的），这是保留的全校干预能力；
     * 院级只能停用自己的。
     */
    public function canToggleTask(?CheckinTask $task): bool
    {
        if (!$task || !$this->canManage()) {
            return false;
        }
        if ($this->schoolLevel) {
            return true;
        }
        return (string) $task->getData('owner_org_id') === $this->orgId;
    }

    /** 能否删除任务：只有校级管理员 */
    public function canDeleteTask(?CheckinTask $task): bool
    {
        if (!$task || !$this->manager) {
            return false;
        }
        return $this->schoolLevel;
    }
}
