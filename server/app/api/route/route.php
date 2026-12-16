<?php
declare(strict_types=1);

use think\facade\Route;

// ---------------- 登录（免登录） ----------------
Route::group('auth', function () {
    Route::get('yiban', 'Auth/yiban');          // 跳转易班授权
    Route::get('callback', 'Auth/callback');    // 易班回调（浏览器跳转）
    Route::get('mock-authorize', 'Auth/mockAuthorize'); // 本地模拟授权页（仅 debug + YIBAN_MOCK）
    Route::get('ticket', 'Auth/ticket');        // 一次性票据换令牌
    Route::post('verify', 'Auth/verify');       // 轻应用免登
    Route::post('dev-login', 'Auth/devLogin');  // 本地模拟登录（仅 APP_DEBUG 可用）
})->allowCrossDomain();

// 站点信息（登录页使用）
Route::get('site', 'Site/info');

// ---------------- 需要登录 ----------------
Route::group(function () {
    Route::get('auth/me', 'Auth/me');
    Route::post('auth/logout', 'Auth/logout');

    // 打卡端
    Route::get('tasks', 'Task/index');                    // 首页（我的任务 + 个人统计 + Banner）
    Route::get('tasks/:id', 'Task/read');                 // 规则 + 今日时段
    Route::get('tasks/:id/calendar', 'Task/calendar');    // 打卡日历

    Route::get('tasks/:id/slots', 'Checkin/slots');       // 今日时段状态
    Route::post('checkin', 'Checkin/submit');             // 提交打卡

    Route::get('tasks/:id/community', 'Checkin/community');    // 打卡社区
    Route::get('tasks/:id/ranking', 'Checkin/ranking');        // 打卡排行榜
    Route::get('tasks/:id/like-ranking', 'Checkin/likeRanking'); // 点赞排行榜
    Route::post('records/:id/like', 'Checkin/like');           // 点赞 / 取消点赞

    Route::get('orgs/colleges', 'Org/colleges');               // 学院列表（排行榜筛选）

    Route::post('uploads', 'Upload/save');

    // 发布端：易班账号 → 后台令牌（必须是后台绑定过的账号）
    Route::post('publisher/token', 'Publisher/token');
})->middleware(\app\api\middleware\UserAuth::class);

Route::miss(function () {
    return json(['code' => 1004, 'msg' => '接口不存在', 'data' => null], 404);
});
