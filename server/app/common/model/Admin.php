<?php
declare(strict_types=1);

namespace app\common\model;

class Admin extends BaseModel
{
    protected $name = 'admins';

    protected $hidden = ['password'];

    public const ROLE_MANAGER = 1;

    public const ROLE_TEXT = [
        self::ROLE_MANAGER => '管理员',
    ];

    public static function findByUsername(string $username): ?self
    {
        return self::where('username', $username)->find();
    }

    public static function findByYbUserId(string $ybUserId): ?self
    {
        if (trim($ybUserId) === '') {
            return null;
        }
        return self::where('yb_user_id', $ybUserId)->where('status', 1)->find();
    }

    public function verifyPassword(string $plain): bool
    {
        return password_verify($plain, (string) $this->getData('password'));
    }

    public static function hashPassword(string $plain): string
    {
        return password_hash($plain, PASSWORD_BCRYPT);
    }

    public function isManager(): bool
    {
        return (int) $this->getData('role') === self::ROLE_MANAGER;
    }

    /** 所属学院ID，空串表示校级 */
    public function orgId(): string
    {
        return trim((string) $this->getData('org_id'));
    }

    /** 是不是校级（不限学院的）账号 */
    public function isSchoolLevel(): bool
    {
        return $this->orgId() === '';
    }

    /** 校级管理员 = 角色为管理员 且 不绑定学院 */
    public function isSchoolManager(): bool
    {
        return $this->isManager() && $this->isSchoolLevel();
    }

    /** 展示用：校级 / 计算机学院 */
    public function scopeText(): string
    {
        return $this->orgId() === ''
            ? '校级'
            : ((string) $this->getData('org_name') ?: $this->orgId());
    }

    public function roleText(): string
    {
        return $this->isManager()
            ? ($this->isSchoolLevel() ? '校级管理员' : '院级管理员')
            : '管理员';
    }
}
