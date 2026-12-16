<?php
declare(strict_types=1);

namespace app\common\support;

use app\common\model\Admin;

/**
 * 当前后台账号容器
 *
 * 打卡系统的管理员只有两种：
 *   - 校级管理员：org_id=''  → 全校可见可管，唯一能删除任务
 *   - 院级管理员：org_id≠''  → 只能管自己学院发起的任务，不能删除
 * 「是不是管理员」和「是不是校级」是两件事，分别对应 requireManager() 和 requireSchoolManager()。
 */
final class CurrentAdmin
{
    private static ?Admin $admin = null;

    public static function set(Admin $admin): void
    {
        self::$admin = $admin;
    }

    public static function get(): ?Admin
    {
        return self::$admin;
    }

    public static function id(): int
    {
        return self::$admin ? (int) self::$admin->getKey() : 0;
    }

    public static function require(): Admin
    {
        if (!self::$admin) {
            throw new ApiException(ApiCode::UNAUTHORIZED);
        }
        return self::$admin;
    }

    public static function isManager(): bool
    {
        return self::$admin ? (int) self::$admin->getData('role') === Admin::ROLE_MANAGER : false;
    }

    /** 是否校级管理员（不限学院） */
    public static function isSchoolManager(): bool
    {
        return self::$admin ? self::$admin->isSchoolManager() : false;
    }

    /** 当前账号所属学院ID，空串 = 校级 */
    public static function orgId(): string
    {
        return self::$admin ? self::$admin->orgId() : '';
    }

    public static function requireManager(): Admin
    {
        $admin = self::require();
        if ((int) $admin->getData('role') !== Admin::ROLE_MANAGER) {
            throw new ApiException(ApiCode::FORBIDDEN, '仅管理员可操作');
        }
        return $admin;
    }

    /** 要求校级管理员：账号管理、宣传位、系统设置、删除任务 */
    public static function requireSchoolManager(): Admin
    {
        $admin = self::requireManager();
        if (!$admin->isSchoolLevel()) {
            throw new ApiException(ApiCode::FORBIDDEN, '仅校级管理员可操作');
        }
        return $admin;
    }

    public static function reset(): void
    {
        self::$admin = null;
    }
}
