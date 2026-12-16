<?php
declare(strict_types=1);

use think\facade\Route;

// ---------------- 免登录 ----------------
Route::post('login', 'Login/login');

// ---------------- 需要登录 ----------------
Route::group(function () {
    Route::post('logout', 'Login/logout');
    Route::get('profile', 'Login/profile');

    Route::get('dashboard', 'Dashboard/index');

    Route::post('uploads', 'Upload/image');

    // 打卡任务
    Route::get('tasks', 'Task/index');
    Route::post('tasks', 'Task/save');
    Route::put('tasks/:id', 'Task/save');
    Route::get('tasks/:id', 'Task/read');
    Route::delete('tasks/:id', 'Task/delete');     // 仅校级
    Route::post('tasks/:id/toggle', 'Task/toggle');
    Route::post('tasks/:id/copy', 'Task/copy');
    Route::post('tasks/sort', 'Task/sort');

    // 打卡记录
    Route::get('records', 'Record/index');
    Route::get('records/export', 'Record/export');
    Route::get('records/:id', 'Record/read');
    Route::delete('records/:id', 'Record/delete'); // 仅校级

    // 统计
    Route::get('stats/checkin', 'Stats/checkin');
    Route::get('stats/checkin/export', 'Stats/checkinExport');
    Route::get('stats/like', 'Stats/like');
    Route::get('stats/like/export', 'Stats/likeExport');
    Route::get('stats/views', 'Stats/views');

    // 宣传位（校级）
    Route::get('banners', 'Banner/index');
    Route::post('banners', 'Banner/save');
    Route::put('banners/:id', 'Banner/update');
    Route::delete('banners/:id', 'Banner/delete');

    // 组织 / 账号 / 设置
    Route::get('orgs', 'Org/index');
    Route::get('orgs/colleges', 'Org/colleges');

    Route::get('accounts', 'Account/index');
    Route::post('accounts', 'Account/save');
    Route::put('accounts/:id', 'Account/update');
    Route::delete('accounts/:id', 'Account/delete');
    Route::post('accounts/:id/reset-password', 'Account/resetPassword');

    Route::get('config', 'Config/read');
    Route::put('config', 'Config/save');
})->middleware(\app\admin\middleware\AdminAuth::class);

Route::miss(function () {
    return json(['code' => 1004, 'msg' => '接口不存在', 'data' => null], 404);
});
