<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\Http;
use think\facade\Log;

/**
 * 易班开放平台 OAuth 实现
 *
 * 拿到 AppID / AppSecret / 回调地址后，把 config/integration.php
 * 的 drivers.oauth 换成本类即可，业务代码无需改动。
 *
 * 文档要点：
 * - 授权页 https://oauth.yiban.cn/code/html?client_id=&redirect_uri=&state=
 * - 换 token https://oauth.yiban.cn/token/info?code=&client_id=&client_secret=&redirect_uri=
 * - 用户信息 https://openapi.yiban.cn/user/me?access_token=
 * - 校方认证 https://openapi.yiban.cn/user/verify_me?access_token=（学院/班级/学号，需校级权限）
 * - access_token 有效期按应用权限等级为 1~30 天，只用于认证，不作本站登录态
 */
class YibanOAuthClient implements OAuthClientInterface
{
    public function __construct(
        protected array $config,
    ) {
    }

    public function isConfigured(): bool
    {
        // 轻应用只填站内地址、不填回调地址也是合法配置
        return $this->config['app_id'] !== ''
            && $this->config['app_secret'] !== ''
            && $this->redirectUri() !== '';
    }

    public function authorizeUrl(string $state, ?string $redirectUri = null): string
    {
        $this->assertConfigured();

        $query = [
            'client_id'     => $this->config['app_id'],
            'redirect_uri'  => $this->redirectUri($redirectUri),
            'state'         => $state,
            'display'       => 'web',
        ];

        return $this->config['authorize_url'] . '?' . http_build_query($query);
    }

    public function fetchUserByCode(string $code, ?string $redirectUri = null): YibanUser
    {
        $this->assertConfigured();

        $tokenResp = Http::get($this->config['token_url'], [
            'code'          => $code,
            'client_id'     => $this->config['app_id'],
            'client_secret' => $this->config['app_secret'],
            'redirect_uri'  => $this->redirectUri($redirectUri),
        ]);

        $tokenData = $tokenResp['json'];
        if (!is_array($tokenData) || empty($tokenData['access_token'])) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '易班授权失败：' . mb_substr($tokenResp['body'], 0, 200));
        }

        $token = (string) $tokenData['access_token'];
        $this->dumpToken($token);

        $me = Http::get($this->config['user_url'], ['access_token' => $token]);
        $info = $me['json']['info'] ?? null;
        if (!is_array($info)) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '获取易班用户信息失败');
        }

        $info['access_token'] = $token;
        $info = array_merge($info, $this->fetchVerifyInfo($token));

        return YibanUser::fromArray($info);
    }

    /**
     * 轻应用 verify_request 免登
     *
     * 易班客户端加载应用地址时会带上 verify_request 密文，解出
     * visit_oauth.access_token 后，和标准授权码流程后半段完全一样，
     * 都是拿 access_token 调 /user/me 取资料。
     *
     * @param array $params 请求参数，需含 verify_request（POST 或 GET 均可）
     */
    public function fetchUserByVerifyRequest(array $params): ?YibanUser
    {
        $this->assertConfigured();

        $raw = (string) ($params['verify_request'] ?? '');
        if ($raw === '') {
            return null;
        }

        $payload = VerifyRequest::decode($raw, (string) $this->config['app_id'], (string) $this->config['app_secret']);
        if ($payload === null) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '易班授权信息解密失败');
        }

        // 未授权：需要引导用户去授权页，由调用方处理
        $token = VerifyRequest::accessToken($payload);
        if ($token === '') {
            return null;
        }
        $this->dumpToken($token);

        $me = Http::get($this->config['user_url'], ['access_token' => $token]);
        $info = $me['json']['info'] ?? null;
        if (!is_array($info)) {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '获取易班用户信息失败');
        }

        // 解密得到的 userid 比接口返回的更可靠，接口偶尔缺字段
        if (empty($info['yb_userid'])) {
            $info['yb_userid'] = VerifyRequest::userId($payload);
        }
        $info['access_token'] = $token;
        $info = array_merge($info, $this->fetchVerifyInfo($token));

        return YibanUser::fromArray($info);
    }

    /**
     * 取校方认证信息（学院 / 班级 / 学号 / 真实姓名）
     *
     * 调 user/verify_me，需要「校级权限」或「合作权限」。
     * 拿不到时只记日志、不抛异常 —— 登录不能因为补资料失败而失败，
     * 前端还有「完善资料」兜底。
     *
     * @return array 失败返回空数组
     */
    protected function fetchVerifyInfo(string $token): array
    {
        $url = (string) ($this->config['verify_me_url'] ?? '');
        if ($url === '' || $token === '') {
            return [];
        }

        try {
            $resp = Http::get($url, ['access_token' => $token]);
            $info = $resp['json']['info'] ?? null;

            if (is_array($info) && isset($info['yb_userid'])) {
                // 记一下哪些字段拿到了（只记有没有，不记值，避免实名信息进日志）
                $got = [];
                foreach (['yb_realname' => 'realname', 'yb_collegename' => 'college', 'yb_classname' => 'class', 'yb_studentid' => 'student_no'] as $key => $name) {
                    if (trim((string) ($info[$key] ?? '')) !== '') {
                        $got[] = $name;
                    }
                }
                Log::info('[yiban] verify_me 成功，下发字段：' . ($got ? implode(',', $got) : '（只有基础信息）'));

                return array_filter($info, static fn ($v) => $v !== '' && $v !== null);
            }

            // 权限不足（e068/e069）或未做校方认证时，把原因写进日志，
            // 排查「学院为什么是空的」时直接看 runtime 日志即可
            Log::warning('[yiban] verify_me 未取到校方信息', [
                'status' => $resp['status'] ?? 0,
                'code'   => is_array($info) ? ($info['code'] ?? '') : '',
                'msg'    => is_array($info) ? ($info['msgCN'] ?? '') : mb_substr((string) ($resp['body'] ?? ''), 0, 200),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[yiban] verify_me 请求异常：' . $e->getMessage());
        }

        return [];
    }

    /**
     * 临时把 access_token 写进独立日志，供 `php think yiban:probe` 使用
     *
     * 只在 .env 里 YIBAN_PROBE=true 时才写，默认关闭。
     * 单独一个文件、只留最新一条（覆盖写），排查完记得把开关关掉。
     */
    protected function dumpToken(string $token): void
    {
        if (!(bool) env('YIBAN_PROBE', false) || $token === '') {
            return;
        }

        try {
            $dir = runtime_path() . 'yiban';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            // 覆盖写而不是追加：只保留最近一次登录的 token，不会越攒越多
            @file_put_contents(
                $dir . DIRECTORY_SEPARATOR . 'token.log',
                date('Y-m-d H:i:s') . "\t" . $token . "\n",
                LOCK_EX
            );
            @chmod($dir . DIRECTORY_SEPARATOR . 'token.log', 0600);
        } catch (\Throwable $e) {
            // 探测失败不影响登录
        }
    }

    public function checkToken(string $accessToken): bool
    {
        if ($accessToken === '') {
            return false;
        }
        try {
            $resp = Http::get($this->config['user_url'], ['access_token' => $accessToken]);
            return isset($resp['json']['info']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 授权回调地址
     *
     * 轻应用类型下，易班只认「站内地址」作为 redirect_uri，
     * 填自己站点的 /api/auth/callback 会被判 e002。所以站内地址优先。
     */
    public function redirectUri(?string $explicit = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }
        return (string) ($this->config['station_url'] ?? '') ?: (string) $this->config['callback'];
    }

    protected function assertConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw NullOAuthClient::notConfigured();
        }
    }
}
