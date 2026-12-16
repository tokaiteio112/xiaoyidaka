<?php
// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'install:admin' => \app\command\InstallAdmin::class,
        'install:check' => \app\command\InstallCheck::class,
    ],
];
