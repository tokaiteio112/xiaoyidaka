<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 轻应用 verify_request 解密
 *
 * 易班客户端打开轻应用时，会用 get 方式在「应用地址」后面追加
 * verify_request=<密文>，里面装着当前访客的身份和授权状态。
 *
 * 算法（官方《轻应用开发指南》）：
 *   openssl_decrypt(pack('H*', $hex), 'AES-256-CBC', AppSecret,
 *                   OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, AppID)
 * 即 AppSecret 作密钥、AppID 作 IV（16 字节）。
 *
 * 解密结果是 JSON：
 *   未授权 {"visit_time":int,"visit_user":{"userid":"..."},"visit_oauth":false}
 *   已授权 {... "visit_oauth":{"access_token":"...","token_expires":int}}
 */
final class VerifyRequest
{
    /**
     * @return array{visit_time?:int, visit_user?:array, visit_oauth?:mixed}|null
     *         解析失败返回 null
     */
    public static function decode(string $raw, string $appId, string $appSecret): ?array
    {
        $raw = trim($raw);
        if ($raw === '' || $appId === '' || $appSecret === '') {
            return null;
        }

        // URL 里偶尔会残留 %3D 之类的编码，ThinkPHP 已解过一次，这里兜底
        if (str_contains($raw, '%')) {
            $raw = rawurldecode($raw);
        }

        // 官方示例用 pack('H*') 把十六进制串转二进制
        if (!ctype_xdigit($raw) || strlen($raw) % 2 !== 0) {
            return null;
        }
        $cipher = hex2bin($raw);
        if ($cipher === false || $cipher === '') {
            return null;
        }

        // AES-256 要求密钥 32 字节、IV 16 字节；不满足时 openssl 直接返回 false
        $key = self::fit($appSecret, 32);
        $iv  = self::fit($appId, 16);

        $plain = openssl_decrypt(
            $cipher,
            'AES-256-CBC',
            $key,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            $iv
        );

        if ($plain === false || $plain === '') {
            return null;
        }

        $plain = rtrim($plain, "\0");
        $data  = json_decode($plain, true);
        if (!is_array($data)) {
            return null;
        }

        return $data;
    }

    /** 已授权时返回 access_token，未授权返回空串 */
    public static function accessToken(array $payload): string
    {
        $oauth = $payload['visit_oauth'] ?? null;
        if (!is_array($oauth)) {
            return '';
        }
        return (string) ($oauth['access_token'] ?? '');
    }

    /** visit_user.userid */
    public static function userId(array $payload): string
    {
        $user = $payload['visit_user'] ?? null;
        if (!is_array($user)) {
            return '';
        }
        return (string) ($user['userid'] ?? '');
    }

    /** 密钥/向量长度对齐：超长截断，不足补 \0 */
    protected static function fit(string $value, int $bytes): string
    {
        if (strlen($value) === $bytes) {
            return $value;
        }
        if (strlen($value) > $bytes) {
            return substr($value, 0, $bytes);
        }
        return str_pad($value, $bytes, "\0");
    }
}
