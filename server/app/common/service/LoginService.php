<?php
declare(strict_types=1);

namespace app\common\service;

use app\common\integration\yiban\YibanUser;
use app\common\model\Admin;
use app\common\model\User;
use app\common\model\YbOrg;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\facade\Cache;
use think\facade\Log;

/**
 * 易班用户建档 / 签发会话
 *
 * 两个入口共用：
 *  - 网站接入：/api/auth/callback 拿到 code，换 token 后调用
 *  - 轻应用：  /  拿到 verify_request，解密后调用
 */
class LoginService
{
    /**
     * 建档并签发令牌
     *
     * @return array{token:string, expires_in:int, user:array}
     */
    public static function issueSession(YibanUser $ybUser, string $ip = ''): array
    {
        if ($ybUser->ybUserId === '') {
            throw new ApiException(ApiCode::YIBAN_AUTH_FAILED, '未获取到易班用户标识');
        }

        $user = User::findByYbUserId($ybUser->ybUserId);

        $payload = [
            'yb_user_id'    => $ybUser->ybUserId,
            'yb_username'   => $ybUser->ybUsername,
            'school_id'     => $ybUser->schoolId,
            'school_name'   => $ybUser->schoolName,
            'avatar'        => $ybUser->avatar,
            'gender'        => $ybUser->gender,
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
        ];

        // 昵称 / 实名 / 学院 / 班级 / 学号：易班经常返回空。
        // 空值绝不能覆盖，否则学生自己补全的资料会被下一次登录洗掉。
        foreach ([
            'nickname'   => $ybUser->nickname,
            'real_name'  => $ybUser->realName,
            'college'    => $ybUser->college,
            'class_name' => $ybUser->className,
        ] as $key => $value) {
            if (trim($value) !== '') {
                $payload[$key] = $value;
            }
        }

        if ($ybUser->orgId !== '') {
            $payload['yb_org_id'] = $ybUser->orgId;
        }

        if ($ybUser->studentNo !== '') {
            $payload['student_no'] = $ybUser->studentNo;
        }

        if ($user) {
            $user->save($payload);
        } else {
            $payload['status'] = 1;
            $user = User::create($payload);
        }

        self::rememberOrg($ybUser);

        $session = AuthService::issue(AuthService::TYPE_USER, (int) $user->getKey(), $ip);

        IntegrationService::active()->report(
            (int) $user->getKey(),
            $ybUser->ybUserId,
            'login'
        );

        return [
            'token'      => $session['token'],
            'expires_in' => $session['expires_in'],
            'user'       => self::userPayload($user),
        ];
    }

    /**
     * 建档后把会话塞进一次性 ticket，返回 ticket
     *
     * 令牌不放进 URL（会进浏览器历史 / Referer / 网关日志），
     * 前端拿 ticket 再换正式令牌。
     */
    public static function issueTicket(YibanUser $ybUser, string $ip = ''): string
    {
        $data   = self::issueSession($ybUser, $ip);
        $ticket = bin2hex(random_bytes(20));

        Cache::set('oauth_ticket:' . $ticket, $data, 120);

        return $ticket;
    }

    /**
     * 把登录时发现的学院记进 yb_org
     *
     * 易班没有「机构树」接口，学院列表只能靠学生一个个登录攒出来。
     * 后台开院级账号、选打卡范围时就从这张表里挑。
     */
    protected static function rememberOrg(YibanUser $ybUser): void
    {
        $orgId = trim($ybUser->orgId);
        $name  = trim($ybUser->college);

        if ($orgId === '') {
            return;
        }

        try {
            $org = YbOrg::where('yb_org_id', $orgId)->find();

            if ($org) {
                if (trim((string) $org->getData('name')) === '' && $name !== '') {
                    $org->save(['name' => $name]);
                }
                return;
            }

            $schoolId = trim($ybUser->schoolId);

            YbOrg::create([
                'yb_school_id' => $schoolId,
                'yb_org_id'    => $orgId,
                'name'         => $name !== '' ? $name : $orgId,
                'org_type'     => 2,
                'level'        => 2,
                'path'         => '/' . ltrim($schoolId . '/' . $orgId . '/', '/'),
                'source'       => 'verify_me',
                'status'       => 1,
                'synced_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // 建档失败不能挡住登录
            Log::warning('[login] 记录学院失败：' . $e->getMessage());
        }
    }

    /**
     * 用户信息 + 是否具备发布权限
     *
     * 发布权限来自后台账号绑定的 yb_user_id：绑定之后，这个易班账号
     * 在手机端就能看到「发布端」入口。没绑定的普通学生只看到打卡端。
     */
    public static function userPayload(User $user): array
    {
        $data = $user->getData();
        $admin = Admin::findByYbUserId((string) ($data['yb_user_id'] ?? ''));

        return [
            'id'          => (int) $user->getKey(),
            'nickname'    => (string) ($data['nickname'] ?? ''),
            'real_name'   => (string) ($data['real_name'] ?? ''),
            'student_no'  => (string) ($data['student_no'] ?? ''),
            'college'     => (string) ($data['college'] ?? ''),
            'class_name'  => (string) ($data['class_name'] ?? ''),
            'school_name' => (string) ($data['school_name'] ?? ''),
            'avatar'      => (string) ($data['avatar'] ?? ''),
            'yb_org_id'   => (string) ($data['yb_org_id'] ?? ''),
            'gender'      => (int) ($data['gender'] ?? 0),
            // 发布端：手机上要不要显示「发布端」按钮
            'is_admin'        => $admin !== null,
            'admin_id'        => $admin ? (int) $admin->getKey() : 0,
            'admin_org_id'    => $admin ? $admin->orgId() : '',
            'admin_org_name'  => $admin ? (string) $admin->getData('org_name') : '',
            'is_school_level' => $admin ? $admin->isSchoolLevel() : false,
            'can_delete_task' => $admin ? $admin->isSchoolManager() : false,
        ];
    }
}
