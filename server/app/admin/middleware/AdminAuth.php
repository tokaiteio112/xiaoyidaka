<?php
declare(strict_types=1);

namespace app\admin\middleware;

use app\common\service\AuthService;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use Closure;
use think\Request;
use think\Response;

/**
 * 后台登录校验
 */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->header('Admin-Token') ?: $request->param('admin_token', ''));
        $admin = AuthService::resolveAdmin($token);

        if (!$admin || (int) $admin->getData('status') !== 1) {
            throw new ApiException(ApiCode::UNAUTHORIZED);
        }

        CurrentAdmin::set($admin);
        return $next($request);
    }
}
