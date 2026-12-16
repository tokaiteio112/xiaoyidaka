<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

use app\common\support\ApiCode;
use app\common\support\ApiException;

/**
 * 未配置易班开放平台时的桩实现
 */
class NullOAuthClient implements OAuthClientInterface
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function authorizeUrl(string $state, ?string $redirectUri = null): string
    {
        throw self::notConfigured();
    }

    public function fetchUserByCode(string $code, ?string $redirectUri = null): YibanUser
    {
        throw self::notConfigured();
    }

    public function fetchUserByVerifyRequest(array $params): ?YibanUser
    {
        throw self::notConfigured();
    }

    public function checkToken(string $accessToken): bool
    {
        return false;
    }

    public static function notConfigured(): ApiException
    {
        return new ApiException(
            ApiCode::YIBAN_NOT_CONFIGURED,
            '易班开放平台尚未配置，请先在「系统设置」填写 AppID / AppSecret / 回调地址'
        );
    }
}
