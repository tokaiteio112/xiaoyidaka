<?php
declare(strict_types=1);

namespace app\api\middleware;

use app\common\service\AuthService;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentUser;
use Closure;
use think\Request;
use think\Response;

/**
 * 打卡端登录校验
 */
class UserAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->header('X-Token') ?: $request->param('token', ''));
        $user  = AuthService::resolveUser($token);

        if (!$user || (int) $user->getData('status') !== 1) {
            throw new ApiException(ApiCode::UNAUTHORIZED);
        }

        CurrentUser::set($user);
        return $next($request);
    }
}
