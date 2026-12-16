<?php
declare(strict_types=1);

namespace app\common\service;

use app\common\model\Admin;
use app\common\model\AuthToken;
use app\common\model\User;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\facade\Db;

/**
 * 会话令牌服务
 *
 * 不用 PHP Session，统一签发随机 token：
 * - H5 端通过请求头 X-Token 传递
 * - 后台通过请求头 Admin-Token 传递
 */
class AuthService
{
    public const TYPE_USER  = 'user';
    public const TYPE_ADMIN = 'admin';

    public static function issue(string $type, int $userId, string $ip = ''): array
    {
        $token = bin2hex(random_bytes(32));
        $ttl = $type === self::TYPE_ADMIN
            ? (int) config('integration.auth.admin_token_ttl')
            : (int) config('integration.auth.token_ttl');

        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        AuthToken::create([
            'user_type'  => $type,
            'user_id'    => $userId,
            'token'      => $token,
            'expires_at' => $expiresAt,
            'ip'         => $ip,
        ]);

        return ['token' => $token, 'expires_in' => $ttl, 'expires_at' => $expiresAt];
    }

    public static function resolveUser(string $token): ?User
    {
        $row = self::findValid($token, self::TYPE_USER);
        return $row ? User::find((int) $row['user_id']) : null;
    }

    public static function resolveAdmin(string $token): ?Admin
    {
        $row = self::findValid($token, self::TYPE_ADMIN);
        return $row ? Admin::find((int) $row['user_id']) : null;
    }

    protected static function findValid(string $token, string $type): ?array
    {
        if ($token === '') {
            return null;
        }
        $row = Db::name('auth_tokens')
            ->where('token', $token)
            ->where('user_type', $type)
            ->find();

        if (!$row) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) < time()) {
            return null;
        }
        return $row;
    }

    public static function revoke(string $token): void
    {
        if ($token !== '') {
            AuthToken::where('token', $token)->delete();
        }
    }

    /** 清理过期令牌（定时任务） */
    public static function purgeExpired(): int
    {
        return (int) AuthToken::where('expires_at', '<', date('Y-m-d H:i:s'))->delete();
    }
}
