<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use app\common\integration\yiban\VerifyRequest;
use app\common\service\ConfigService;
use app\common\service\IntegrationService;
use app\common\service\LoginService;
use think\facade\Log;
use think\Response;

/**
 * 轻应用入口
 *
 * 易班客户端用 get 方式加载「应用地址」时，会在后面追加
 * verify_request=<密文>。这里解密它：
 *
 *   已授权   → 直接建档、签票，跳到 H5 登录页完成登录
 *   未授权   → 跳易班授权页，授权后易班回到站内地址，重新走本流程
 *   非易班   → 当普通访客，跳 H5 首页
 */
class Entry extends BaseController
{
    public function index(): Response
    {
        $verifyRequest = (string) request()->param('verify_request', '');

        // 不是从易班客户端进来（公众号、普通浏览器、直接访问）
        if ($verifyRequest === '') {
            return redirect('/h5/');
        }

        $cfg = (new ConfigService())->yiban();

        // 本地模拟模式下不解析真实密文
        if (!empty($cfg['mock']) && app()->isDebug()) {
            return redirect('/h5/');
        }

        $payload = VerifyRequest::decode(
            $verifyRequest,
            (string) $cfg['app_id'],
            (string) $cfg['app_secret']
        );

        if ($payload === null) {
            Log::warning('[yiban] verify_request 解密失败', ['len' => strlen($verifyRequest)]);
            return redirect('/h5/');
        }

        // 未授权：引导去易班授权页，回调是站内地址
        if (VerifyRequest::accessToken($payload) === '') {
            return redirect($this->authorizeUrl());
        }

        try {
            $ybUser = IntegrationService::oauth()->fetchUserByVerifyRequest([
                'verify_request' => $verifyRequest,
            ]);

            if (!$ybUser) {
                return redirect($this->authorizeUrl());
            }

            $ticket = LoginService::issueTicket($ybUser, request()->ip());
        } catch (\Throwable $e) {
            Log::warning('[yiban] verify_request 登录失败：' . $e->getMessage());
            return redirect('/h5/?' . http_build_query(['err' => '易班登录失败，请重试']) . '#/login');
        }

        // 与 /api/auth/callback 一致：ticket 放在 # 前面的真实 query string 里
        return redirect('/h5/?' . http_build_query(['ticket' => $ticket]) . '#/login');
    }

    /** 拼授权跳转地址：轻应用的 redirect_uri 是站内地址，由 OAuth 客户端统一决定 */
    protected function authorizeUrl(): string
    {
        $oauth = IntegrationService::oauth();
        if (!$oauth->isConfigured()) {
            return '/h5/?' . http_build_query(['err' => '易班登录尚未开通，请联系管理员']);
        }

        $state = bin2hex(random_bytes(16));
        \think\facade\Cache::set(
            'oauth_state:' . $state,
            ['redirect' => ''],
            (int) config('integration.auth.state_ttl')
        );

        return $oauth->authorizeUrl($state);
    }
}
