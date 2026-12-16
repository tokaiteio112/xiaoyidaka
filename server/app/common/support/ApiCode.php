<?php
declare(strict_types=1);

namespace app\common\support;

/**
 * 统一错误码
 */
final class ApiCode
{
    public const OK = 0;

    public const UNAUTHORIZED   = 1001; // 未登录 / 会话过期
    public const FORBIDDEN      = 1002; // 无权限
    public const INVALID_PARAM  = 1003; // 参数错误
    public const NOT_FOUND      = 1004; // 资源不存在

    public const TASK_NOT_FOUND    = 2001;
    public const TASK_CLOSED       = 2002; // 未开始 / 已结束
    public const OUT_OF_SCOPE      = 2003; // 不在打卡范围
    public const SLOT_INVALID      = 2004; // 时段不存在 / 不在今日
    public const ALREADY_CHECKED   = 2005; // 该时段今日已打卡
    public const NOT_IN_WINDOW     = 2006; // 不在打卡时段内
    public const NOT_WEEKDAY       = 2007; // 今天不是打卡日
    public const CONTENT_EMPTY     = 2008; // 打卡内容和图片都为空
    public const TASK_DELETED      = 2009; // 任务已删除（仅校级可删）

    public const UPLOAD_REJECTED = 3001;

    public const YIBAN_NOT_CONFIGURED = 4001;
    public const YIBAN_AUTH_FAILED    = 4002;
    public const YIBAN_TOKEN_INVALID  = 4003;

    public const SERVER_ERROR = 5000;
}
