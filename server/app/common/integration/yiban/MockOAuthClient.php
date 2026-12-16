<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 本地联调用的易班 OAuth 模拟实现
 *
 * 真实易班授权要求 https 公网回调地址，本地没法走完整条链路，
 * 但「回调之后」那半段（state 校验 / 建档 / 签发 ticket / 前端兑换）
 * 才是我们自己写的、最容易出错的代码，不能等部署到服务器才第一次跑。
 *
 * 所以这里把「跳去易班授权页」换成本地的一个假页面，
 * 其余流程与 YibanOAuthClient 完全一致。
 *
 * 开关：.env 里 YIBAN_MOCK = true，且 APP_DEBUG 为 true。
 * 生产环境 debug 关掉后本类不会被加载。
 */
class MockOAuthClient implements OAuthClientInterface
{
    public const CODE_PREFIX = 'mock.';

    public function isConfigured(): bool
    {
        return true;
    }

    public function authorizeUrl(string $state, ?string $redirectUri = null): string
    {
        // 用相对路径：本地经 8900 网关访问时，request()->domain() 是后端 8899，
        // 把用户带偏到网关外面去
        return '/api/auth/mock-authorize?' . http_build_query([
            'state'        => $state,
            'redirect_uri' => $redirectUri ?: '',
        ]);
    }

    public function fetchUserByCode(string $code, ?string $redirectUri = null): YibanUser
    {
        $data = self::decodeCode($code);
        if ($data === null) {
            throw new \app\common\support\ApiException(
                \app\common\support\ApiCode::YIBAN_AUTH_FAILED,
                '模拟授权码无效'
            );
        }

        return new YibanUser(
            ybUserId:   (string) $data['yb_user_id'],
            ybUsername: 'mock_' . $data['yb_user_id'],
            nickname:   (string) $data['nickname'],
            realName:   (string) $data['real_name'],
            schoolId:   '1000',
            schoolName: '模拟大学',
            college:    (string) ($data['college'] ?? ''),
            className:  (string) ($data['class_name'] ?? ''),
            orgId:      '',
            avatar:     '',
            gender:     (int) ($data['gender'] ?? 0),
            studentNo:  (string) ($data['student_no'] ?? ''),
        );
    }

    public function fetchUserByVerifyRequest(array $params): ?YibanUser
    {
        return null;
    }

    public function checkToken(string $accessToken): bool
    {
        return $accessToken !== '';
    }

    /** 把模拟用户信息编成 code */
    public static function encodeCode(array $user): string
    {
        return self::CODE_PREFIX . base64_encode((string) json_encode($user, JSON_UNESCAPED_UNICODE));
    }

    public static function decodeCode(string $code): ?array
    {
        if (!str_starts_with($code, self::CODE_PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($code, strlen(self::CODE_PREFIX)), true);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) && isset($data['yb_user_id']) ? $data : null;
    }
}
