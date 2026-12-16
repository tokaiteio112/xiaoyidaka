<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\Admin;
use app\common\service\AuthService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use think\Response;

class Login
{
    public function login(): Response
    {
        $username = trim((string) request()->post('username', ''));
        $password = (string) request()->post('password', '');

        if ($username === '' || $password === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '请输入账号和密码');
        }

        // 简单防爆破：同一账号 5 分钟内最多失败 10 次
        $failKey = 'admin_login_fail:' . $username;
        $fails   = (int) cache($failKey);
        if ($fails >= 10) {
            throw new ApiException(ApiCode::FORBIDDEN, '登录失败次数过多，请 5 分钟后再试');
        }

        $admin = Admin::findByUsername($username);
        if (!$admin || !$admin->verifyPassword($password)) {
            cache($failKey, $fails + 1, 300);
            throw new ApiException(ApiCode::INVALID_PARAM, '账号或密码错误');
        }

        if ((int) $admin->getData('status') !== 1) {
            throw new ApiException(ApiCode::FORBIDDEN, '该账号已被禁用');
        }

        cache($failKey, null);

        $admin->save([
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => request()->ip(),
        ]);

        $session = AuthService::issue(AuthService::TYPE_ADMIN, (int) $admin->getKey(), request()->ip());

        return Api::ok([
            'token'      => $session['token'],
            'expires_in' => $session['expires_in'],
            'admin'      => $this->payload($admin),
        ], '登录成功');
    }

    public function logout(): Response
    {
        $token = (string) (request()->header('Admin-Token') ?: request()->param('admin_token', ''));
        AuthService::revoke($token);
        return Api::ok(null, '已退出');
    }

    public function profile(): Response
    {
        return Api::ok($this->payload(CurrentAdmin::require()));
    }

    protected function payload(Admin $admin): array
    {
        return [
            'id'          => (int) $admin->getKey(),
            'username'    => (string) $admin->getData('username'),
            'real_name'   => (string) $admin->getData('real_name'),
            'role'        => (int) $admin->getData('role'),
            'role_text'   => $admin->roleText(),
            // 前端据此隐藏「账号管理 / 宣传位 / 系统设置」和删除按钮
            'org_id'          => $admin->orgId(),
            'org_name'        => (string) $admin->getData('org_name'),
            'scope_text'      => $admin->scopeText(),
            'is_school_level' => $admin->isSchoolLevel(),
            'is_manager'      => $admin->isManager(),
            'can_delete_task' => $admin->isSchoolManager(),
        ];
    }
}
