<?php
// +----------------------------------------------------------------------
// | 第三方能力与上传配置
// +----------------------------------------------------------------------

return [
    // 易班开放平台
    'yiban' => [
        'app_id'     => env('YIBAN_APP_ID', ''),
        'app_secret' => env('YIBAN_APP_SECRET', ''),
        'callback'   => env('YIBAN_CALLBACK', ''),
        'school_id'  => env('YIBAN_SCHOOL_ID', ''),

        // 轻应用的「站内地址」，形如 http://f.yiban.cn/iapp1852355。
        // 轻应用类型下授权跳转的 redirect_uri 必须是它，等同授权回调地址。
        'station_url' => env('YIBAN_STATION_URL', ''),

        // 本地联调：true 时把授权页换成本地假页面，其余流程照走（仅 APP_DEBUG 生效）
        'mock'       => (bool) env('YIBAN_MOCK', false),

        // 授权地址（取自开放平台文档）
        'authorize_url' => 'https://oauth.yiban.cn/code/html',
        'token_url'     => 'https://oauth.yiban.cn/token/info',
        'user_url'      => 'https://openapi.yiban.cn/user/me',
        'verify_me_url' => 'https://openapi.yiban.cn/user/verify_me',
        'real_me_url'   => 'https://openapi.yiban.cn/user/verify_me',

        // 实现类绑定：拿到 AppID/Secret 后把 oauth 换成 YibanOAuthClient
        'drivers' => [
            'oauth'  => \app\common\integration\yiban\NullOAuthClient::class,
            'org'    => \app\common\integration\yiban\NullOrgProvider::class,
            'active' => \app\common\integration\yiban\DbActiveReporter::class,
        ],
    ],

    // 本地上传
    'upload' => [
        'root'          => env('UPLOAD_ROOT', 'uploads'),
        'max_size'      => 10 * 1024 * 1024,    // 单文件 10MB
        'image_size'    => 10 * 1024 * 1024,    // 图片 10MB
        'allow_ext'     => [
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'],
        ],
    ],

    // 登录态
    'auth' => [
        'token_ttl'      => 7 * 86400,  // 用户会话 7 天
        'admin_token_ttl'=> 8 * 3600,   // 后台会话 8 小时
        'state_ttl'      => 300,        // OAuth state 5 分钟
    ],
];
