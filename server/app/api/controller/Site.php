<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\service\ConfigService;
use app\common\service\IntegrationService;
use app\common\support\Api;
use think\Response;

/**
 * 站点公开信息（登录页使用，免鉴权）
 */
class Site
{
    public function info(): Response
    {
        $config = new ConfigService();
        $yiban  = $config->yiban();

        return Api::ok([
            'name'          => $config->get('name', '小易打卡'),
            'school_name'   => $config->get('school_name', ''),
            'logo'          => $config->get('logo', ''),
            // 易班 OAuth 是否已配置（决定是否展示「易班账号登录」）
            'yiban_enabled' => IntegrationService::oauth()->isConfigured(),
            // 是否开放调试登录（仅 APP_DEBUG）
            'debug'         => app()->isDebug(),
            'callback'      => $yiban['callback'],
        ]);
    }
}
