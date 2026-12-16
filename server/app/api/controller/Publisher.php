<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\model\Admin;
use app\common\service\AuthService;
use app\common\service\LoginService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentUser;
use think\Response;

/**
 * 手机端「发布端」
 *
 * 学生用易班登录后，如果这个易班账号在后台被绑定为管理员，
 * 手机端就能进入发布端。发布端的接口都是后台那套 /admin-api/*，
 * 需要 Admin-Token —— 这里把用户的易班身份换成后台令牌。
 *
 * 不引入第二套权限：发布端能做什么，完全由后台账号的 org_id 决定。
 */
class Publisher
{
    /**
     * 换取发布端令牌
     *
     * POST /api/publisher/token
     */
    public function token(): Response
    {
        $user = CurrentUser::require();

        $admin = Admin::findByYbUserId((string) $user->getData('yb_user_id'));
        if (!$admin) {
            throw new ApiException(ApiCode::FORBIDDEN, '你还没有发布权限，请联系学校管理员开通');
        }

        $session = AuthService::issue(AuthService::TYPE_ADMIN, (int) $admin->getKey(), request()->ip());

        return Api::ok([
            'token'      => $session['token'],
            'expires_in' => $session['expires_in'],
            'admin'      => [
                'id'              => (int) $admin->getKey(),
                'username'        => (string) $admin->getData('username'),
                'real_name'       => (string) $admin->getData('real_name'),
                'role'            => (int) $admin->getData('role'),
                'role_text'       => $admin->roleText(),
                'org_id'          => $admin->orgId(),
                'org_name'        => (string) $admin->getData('org_name'),
                'scope_text'      => $admin->scopeText(),
                'is_school_level' => $admin->isSchoolLevel(),
                'is_manager'      => $admin->isManager(),
            ],
        ]);
    }
}
