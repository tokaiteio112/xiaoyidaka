<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\Admin;
use app\common\model\YbOrg;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use think\Response;

/**
 * 账号与权限管理
 *
 * 校级管理员可创建校级 / 院级账号，并给账号绑定易班用户 ID ——
 * 绑定之后，这个学生用易班登录手机端就能进入「发布端」。
 * 院级管理员只能管理本院账号，且不能创建管理员。
 */
class Account
{
    public function index(): Response
    {
        $me    = CurrentAdmin::requireManager();
        $scope = \app\common\support\AdminScope::of($me);

        $query = Admin::where('1=1');
        if (!$scope->isSchoolLevel()) {
            $query->where('org_id', $scope->orgId());
        }

        $rows = $query->order('id', 'asc')->select();

        $list = [];
        foreach ($rows as $admin) {
            $list[] = [
                'id'          => (int) $admin->getKey(),
                'username'    => (string) $admin->getData('username'),
                'real_name'   => (string) $admin->getData('real_name'),
                'phone'       => (string) $admin->getData('phone'),
                'role'        => (int) $admin->getData('role'),
                'role_text'   => $admin->roleText(),
                'org_id'      => $admin->orgId(),
                'org_name'    => (string) $admin->getData('org_name'),
                'yb_user_id'  => (string) $admin->getData('yb_user_id'),
                'status'      => (int) $admin->getData('status'),
                'last_login_at' => (string) $admin->getData('last_login_at'),
            ];
        }

        return Api::ok(['list' => $list]);
    }

    public function save(): Response
    {
        $me = CurrentAdmin::requireManager();

        $username = trim((string) request()->param('username', ''));
        $password = (string) request()->param('password', '');
        $orgId    = trim((string) request()->param('org_id', ''));

        if ($username === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '请填写登录账号');
        }
        if (strlen($password) < 6) {
            throw new ApiException(ApiCode::INVALID_PARAM, '密码至少 6 位');
        }
        if (Admin::findByUsername($username)) {
            throw new ApiException(ApiCode::INVALID_PARAM, '登录账号已存在');
        }

        $this->assertOrgPermission($me, $orgId);

        $admin = Admin::create([
            'username'   => $username,
            'password'   => Admin::hashPassword($password),
            'real_name'  => (string) request()->param('real_name', ''),
            'phone'      => (string) request()->param('phone', ''),
            'role'       => Admin::ROLE_MANAGER,
            'org_id'     => $orgId,
            'org_name'   => $this->orgName($orgId),
            'yb_user_id' => (string) request()->param('yb_user_id', ''),
            'status'     => 1,
        ]);

        return Api::ok(['id' => (int) $admin->getKey()], '已创建');
    }

    public function update(int $id): Response
    {
        $me    = CurrentAdmin::requireManager();
        $admin = Admin::find($id);
        if (!$admin) {
            throw new ApiException(ApiCode::NOT_FOUND, '账号不存在');
        }

        // 院级只能改本院账号；校级不能把别人改成自己管不着的样子
        $scope = \app\common\support\AdminScope::of($me);
        if (!$scope->isSchoolLevel() && $admin->orgId() !== $scope->orgId()) {
            throw new ApiException(ApiCode::FORBIDDEN, '只能管理本院账号');
        }

        $payload = [];
        foreach (['real_name', 'phone', 'yb_user_id'] as $field) {
            if (request()->has($field)) {
                $payload[$field] = (string) request()->param($field, '');
            }
        }

        if (request()->has('org_id')) {
            $orgId = trim((string) request()->param('org_id', ''));
            $this->assertOrgPermission($me, $orgId);
            $payload['org_id']   = $orgId;
            $payload['org_name'] = $this->orgName($orgId);
        }

        if (request()->has('status') && (int) $admin->getKey() !== (int) $me->getKey()) {
            $payload['status'] = (int) request()->param('status', 1) ? 1 : 0;
        }

        if ($payload !== []) {
            $admin->save($payload);
        }

        return Api::ok(null, '已保存');
    }

    public function delete(int $id): Response
    {
        CurrentAdmin::requireSchoolManager();

        $admin = Admin::find($id);
        if (!$admin) {
            throw new ApiException(ApiCode::NOT_FOUND, '账号不存在');
        }
        if ((int) $admin->getKey() === CurrentAdmin::id()) {
            throw new ApiException(ApiCode::INVALID_PARAM, '不能删除自己');
        }

        $admin->delete();
        return Api::ok(null, '已删除');
    }

    public function resetPassword(int $id): Response
    {
        $me = CurrentAdmin::requireManager();

        $admin = Admin::find($id);
        if (!$admin) {
            throw new ApiException(ApiCode::NOT_FOUND, '账号不存在');
        }
        $scope = \app\common\support\AdminScope::of($me);
        if (!$scope->isSchoolLevel() && $admin->orgId() !== $scope->orgId()) {
            throw new ApiException(ApiCode::FORBIDDEN, '只能管理本院账号');
        }

        $password = (string) request()->param('password', '');
        if (strlen($password) < 6) {
            throw new ApiException(ApiCode::INVALID_PARAM, '密码至少 6 位');
        }

        $admin->save(['password' => Admin::hashPassword($password)]);
        return Api::ok(null, '密码已重置');
    }

    /** 院级只能建 / 改本院账号，校级随意 */
    protected function assertOrgPermission(Admin $me, string $orgId): void
    {
        if ($me->isSchoolLevel()) {
            return;
        }
        if ($orgId === '' || $orgId !== $me->orgId()) {
            throw new ApiException(ApiCode::FORBIDDEN, '院级管理员只能管理本院账号');
        }
    }

    protected function orgName(string $orgId): string
    {
        if ($orgId === '') {
            return '';
        }
        $org = YbOrg::where('yb_org_id', $orgId)->find();
        return $org ? (string) $org->getData('name') : $orgId;
    }
}
