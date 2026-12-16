<?php
declare(strict_types=1);

namespace app\common\support;

use app\common\model\User;

/**
 * 当前登录用户容器（中间件写入，控制器读取）
 */
final class CurrentUser
{
    private static ?User $user = null;

    public static function set(User $user): void
    {
        self::$user = $user;
    }

    public static function get(): ?User
    {
        return self::$user;
    }

    public static function id(): int
    {
        return self::$user ? (int) self::$user->getKey() : 0;
    }

    /** 取当前用户ID，未登录抛异常 */
    public static function requiredId(): int
    {
        return (int) self::require()->getKey();
    }

    public static function require(): User
    {
        if (!self::$user) {
            throw new ApiException(ApiCode::UNAUTHORIZED);
        }
        return self::$user;
    }

    public static function reset(): void
    {
        self::$user = null;
    }
}
