<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 易班登录能力抽象
 *
 * 业务代码只依赖本接口。未申请到易班开放平台账号前，
 * config/integration.php 绑定 NullOAuthClient，系统照常运行。
 */
interface OAuthClientInterface
{
    /** AppID / AppSecret / 回调地址是否配置齐全 */
    public function isConfigured(): bool;

    /** 生成易班授权跳转地址 */
    public function authorizeUrl(string $state, ?string $redirectUri = null): string;

    /** 用 code 换取用户信息 */
    public function fetchUserByCode(string $code, ?string $redirectUri = null): YibanUser;

    /** 轻应用 verify_request 免登 */
    public function fetchUserByVerifyRequest(array $params): ?YibanUser;

    /** access_token 是否仍有效 */
    public function checkToken(string $accessToken): bool;
}
