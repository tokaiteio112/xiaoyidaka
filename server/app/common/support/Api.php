<?php
declare(strict_types=1);

namespace app\common\support;

use think\Response;

/**
 * 统一 JSON 响应
 */
final class Api
{
    public static function ok($data = null, string $msg = 'ok'): Response
    {
        return json(['code' => ApiCode::OK, 'msg' => $msg, 'data' => $data]);
    }

    public static function fail(int $code, string $msg = '', $data = null): Response
    {
        return json([
            'code' => $code,
            'msg'  => $msg ?: ApiException::defaultMessage($code),
            'data' => $data,
        ]);
    }

    /**
     * 分页结构
     */
    public static function page(array $list, int $total, int $page, int $pageSize): Response
    {
        return self::ok([
            'list'      => $list,
            'total'     => $total,
            'page'      => $page,
            'pageSize'  => $pageSize,
            'totalPage' => $pageSize > 0 ? (int) ceil($total / $pageSize) : 0,
        ]);
    }
}
