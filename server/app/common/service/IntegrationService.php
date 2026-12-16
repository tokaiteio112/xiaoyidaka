<?php
declare(strict_types=1);

namespace app\common\service;

use app\common\integration\yiban\ActiveReporterInterface;
use app\common\integration\yiban\MockOAuthClient;
use app\common\integration\yiban\NullOAuthClient;
use app\common\integration\yiban\OAuthClientInterface;
use app\common\integration\yiban\OrgProviderInterface;
use app\common\integration\yiban\YibanOAuthClient;

/**
 * 第三方能力工厂
 *
 * 换实现只需改 config/integration.php 的 drivers，业务代码不动。
 */
class IntegrationService
{
    protected static ?array $instances = [];

    public static function yibanConfig(): array
    {
        return (new ConfigService())->yiban();
    }

    public static function oauth(): OAuthClientInterface
    {
        return self::$instances['oauth'] ??= self::buildOAuth();
    }

    protected static function buildOAuth(): OAuthClientInterface
    {
        $cfg = self::yibanConfig();

        // 本地联调开关：只认 .env 的 YIBAN_MOCK，且必须 debug 模式
        if (!empty($cfg['mock']) && app()->isDebug()) {
            return new MockOAuthClient();
        }

        // 轻应用不填 callback、只填站内地址也算配齐
        $redirect = $cfg['station_url'] !== '' ? $cfg['station_url'] : $cfg['callback'];
        $configured = $cfg['app_id'] !== '' && $cfg['app_secret'] !== '' && $redirect !== '';

        // 配置齐全时走真实实现，否则用桩
        if ($configured) {
            return new YibanOAuthClient($cfg);
        }

        $driver = $cfg['drivers']['oauth'] ?? NullOAuthClient::class;
        return new $driver();
    }

    public static function org(): OrgProviderInterface
    {
        if (isset(self::$instances['org'])) {
            return self::$instances['org'];
        }
        $driver = self::yibanConfig()['drivers']['org'];
        return self::$instances['org'] = new $driver();
    }

    public static function active(): ActiveReporterInterface
    {
        if (isset(self::$instances['active'])) {
            return self::$instances['active'];
        }
        $driver = self::yibanConfig()['drivers']['active'];
        return self::$instances['active'] = new $driver();
    }

    /** 测试用：重置已构建实例 */
    public static function reset(): void
    {
        self::$instances = [];
    }
}
