<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\integration\yiban\MockOAuthClient;
use app\common\integration\yiban\YibanUser;
use app\common\model\User;
use app\common\service\AuthService;
use app\common\service\IntegrationService;
use app\common\service\LoginService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentUser;
use think\facade\Cache;
use think\Response;

/**
 * 易班 OAuth 登录
 *
 * 与「小易征集」同一套：授权页 → 回调带 code → 建会话 →
 * 一次性 ticket → H5 拿 ticket 换令牌。
 */
class Auth
{
    /**
     * 跳转到易班授权页
     */
    public function yiban(): Response
    {
        $oauth = IntegrationService::oauth();

        // 这是浏览器直接访问的地址，未配置时不能吐 JSON，否则用户看到一屏代码
        if (!$oauth->isConfigured()) {
            return $this->backToLogin('易班登录尚未开通，请联系管理员在后台填写应用凭据');
        }

        // 登录后要回到哪一页，跟着 state 一起存，回调时再取出来
        $redirect = $this->safeRedirect((string) request()->param('redirect', ''));

        $state = bin2hex(random_bytes(16));
        Cache::set(
            'oauth_state:' . $state,
            ['redirect' => $redirect],
            (int) config('integration.auth.state_ttl')
        );

        return redirect($oauth->authorizeUrl($state));
    }

    /**
     * 易班回调
     *
     * 这个地址是易班授权页 302 回来的，用户是在浏览器里，
     * 所以成功/失败都要跳回 H5 的登录页，不能直接吐 JSON。
     * 令牌不放在 URL 里（会进浏览器历史、Referer、网关日志），
     * 改成一次性 ticket，前端拿 ticket 换令牌。
     */
    public function callback(): Response
    {
        $code  = (string) request()->param('code', '');
        $state = (string) request()->param('state', '');

        // 用户在授权页点了「取消」时，易班只带回 error / error_code
        $error = (string) request()->param('error', request()->param('error_code', ''));

        if ($error !== '') {
            return $this->backToLogin('你取消了易班授权');
        }

        if ($code === '' || $state === '') {
            return $this->backToLogin('缺少授权参数，请重新登录');
        }

        $cacheKey = 'oauth_state:' . $state;
        $stored   = Cache::get($cacheKey);
        if (!$stored) {
            return $this->backToLogin('授权已超时，请重新登录');
        }
        Cache::delete($cacheKey);

        $redirect = is_array($stored) ? (string) ($stored['redirect'] ?? '') : '';

        try {
            $oauth  = IntegrationService::oauth();
            $ybUser = $oauth->fetchUserByCode($code);
            $data   = LoginService::issueSession($ybUser, request()->ip());
        } catch (\Throwable $e) {
            return $this->backToLogin($e->getMessage() ?: '易班登录失败');
        }

        $ticket = bin2hex(random_bytes(20));
        Cache::set('oauth_ticket:' . $ticket, $data, 120);

        $query = ['ticket' => $ticket];
        if ($redirect !== '') {
            $query['redirect'] = $redirect;
        }

        // ticket 放在 # 前面的真实 query string 里：
        // 如果挂在 #/login?ticket=xx 上，浏览器会当成只改片段的同文档跳转，
        // 页面不重新加载，onMounted 不触发，票就取不到
        return redirect('/h5/?' . http_build_query($query) . '#/login');
    }

    /**
     * 本地联调用的假授权页（YIBAN_MOCK=true 且 APP_DEBUG 时才会被跳到这里）
     */
    public function mockAuthorize(): Response
    {
        if (!app()->isDebug() || empty(IntegrationService::yibanConfig()['mock'])) {
            throw new ApiException(ApiCode::FORBIDDEN, '模拟授权未开启');
        }

        $state    = (string) request()->param('state', '');
        $redirect = (string) request()->param('redirect_uri', '');
        $callback = $redirect !== '' ? $redirect : '/api/auth/callback';

        $users = [
            ['yb_user_id' => '881122', 'nickname' => '周小满', 'real_name' => '周小满', 'student_no' => '2023010999', 'college' => '计算机学院', 'class_name' => '软件工程2301'],
            ['yb_user_id' => '900001', 'nickname' => '李易', 'real_name' => '李易', 'student_no' => '2022010201', 'college' => '文学院', 'class_name' => '汉语言2201'],
        ];

        $links = [];
        foreach ($users as $u) {
            $code = MockOAuthClient::encodeCode($u);
            $links[] = [
                'name' => $u['real_name'] . '（易班ID ' . $u['yb_user_id'] . '）',
                'url'  => $callback . '?' . http_build_query(['code' => $code, 'state' => $state]),
            ];
        }

        return response($this->mockHtml($links))->contentType('text/html', 'utf-8');
    }

    protected function mockHtml(array $links): string
    {
        $items = '';
        foreach ($links as $l) {
            $items .= '<a class="btn" href="' . htmlspecialchars($l['url'], ENT_QUOTES) . '">'
                . htmlspecialchars($l['name'], ENT_QUOTES) . '</a>';
        }

        return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>模拟易班授权</title>
<style>
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;
       background:linear-gradient(160deg,#38b6f2,#0a5c8c);font-family:-apple-system,"PingFang SC",sans-serif;}
  .card{background:#fff;border-radius:18px;padding:26px 22px;width:min(360px,86vw);
        box-shadow:0 12px 40px rgba(8,70,110,.3);}
  h1{font-size:17px;margin:0 0 6px;color:#123;}
  p{font-size:12.5px;color:#8a97a3;line-height:1.7;margin:0 0 18px;}
  .btn{display:block;text-align:center;padding:13px;border-radius:12px;margin-bottom:10px;
       background:#1ba0e6;color:#fff;text-decoration:none;font-size:14px;font-weight:600;}
  .btn:active{background:#0d7ab5;}
  .tag{display:inline-block;font-size:11px;color:#e6a23c;background:#fdf6ec;
       border-radius:6px;padding:3px 8px;margin-bottom:14px;}
</style>
</head>
<body>
  <div class="card">
    <span class="tag">本地模拟 · 非真实易班授权</span>
    <h1>选择一个易班账号</h1>
    <p>点击后会用该账号完成后续回调、建档与登录，流程与真实授权完全一致。</p>
    {$items}
  </div>
</body>
</html>
HTML;
    }

    /**
     * 用一次性 ticket 换正式令牌（H5 登录页在拿到 ticket 后调用）
     */
    public function ticket(): Response
    {
        $ticket = trim((string) request()->param('ticket', ''));
        if ($ticket === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '缺少 ticket');
        }

        $cacheKey = 'oauth_ticket:' . $ticket;
        $data     = Cache::get($cacheKey);
        if (!$data) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '登录票据已失效，请重新登录');
        }
        Cache::delete($cacheKey);   // 一次性

        return Api::ok($data);
    }

    /**
     * 轻应用 verify_request 免登
     */
    public function verify(): Response
    {
        $params = request()->post();
        $oauth  = IntegrationService::oauth();

        if (!$oauth->isConfigured()) {
            throw new ApiException(ApiCode::YIBAN_NOT_CONFIGURED, '易班开放平台尚未配置');
        }

        $ybUser = $oauth->fetchUserByVerifyRequest($params);
        if (!$ybUser) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '轻应用免登尚未启用');
        }

        return Api::ok(LoginService::issueSession($ybUser, request()->ip()));
    }

    /**
     * 本地模拟登录：仅在 APP_DEBUG 可用
     */
    public function devLogin(): Response
    {
        if (!app()->isDebug()) {
            throw new ApiException(ApiCode::FORBIDDEN, '该接口仅在调试模式可用');
        }

        $ybUserId = trim((string) request()->post('yb_user_id', ''));
        if ($ybUserId === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '缺少 yb_user_id');
        }

        $ybUser = new YibanUser(
            ybUserId:   $ybUserId,
            ybUsername: 'dev_' . $ybUserId,
            nickname:   (string) request()->post('nickname', '测试用户'),
            realName:   (string) request()->post('real_name', '测试用户'),
            schoolId:   (string) request()->post('school_id', ''),
            schoolName: (string) request()->post('school_name', ''),
            college:    (string) request()->post('college', ''),
            className:  (string) request()->post('class_name', ''),
            orgId:      (string) request()->post('org_id', ''),
            avatar:     (string) request()->post('avatar', ''),
            studentNo:  (string) request()->post('student_no', ''),
            gender:     (int) request()->post('gender', 0),
        );

        return Api::ok(LoginService::issueSession($ybUser, request()->ip()));
    }

    public function me(): Response
    {
        return Api::ok(LoginService::userPayload(CurrentUser::require()));
    }

    public function logout(): Response
    {
        $token = (string) (request()->header('X-Token') ?: request()->param('token', ''));
        AuthService::revoke($token);
        return Api::ok(null, '已退出');
    }

    /** 回跳到 H5 登录页并带上错误提示 */
    protected function backToLogin(string $msg): Response
    {
        return redirect('/h5/?' . http_build_query(['err' => $msg]) . '#/login');
    }

    /** 只允许站内路径，防开放重定向 */
    protected function safeRedirect(string $path): string
    {
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '';
        }
        return $path;
    }
}
