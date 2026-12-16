<?php
declare(strict_types=1);

namespace app\common\support;

use think\Exception;

/**
 * 业务异常，携带业务错误码，由 ExceptionHandle 统一渲染为 JSON
 */
class ApiException extends Exception
{
    public function __construct(int $code, string $message = '')
    {
        parent::__construct($message ?: self::defaultMessage($code), $code);
    }

    public static function defaultMessage(int $code): string
    {
        return match ($code) {
            ApiCode::UNAUTHORIZED     => '未登录或登录已过期',
            ApiCode::FORBIDDEN        => '没有权限',
            ApiCode::INVALID_PARAM    => '参数错误',
            ApiCode::NOT_FOUND        => '资源不存在',
            ApiCode::TASK_NOT_FOUND   => '打卡任务不存在',
            ApiCode::TASK_CLOSED      => '打卡任务未开始或已结束',
            ApiCode::OUT_OF_SCOPE     => '你不在本次打卡允许的人员范围内',
            ApiCode::SLOT_INVALID     => '打卡时段不存在',
            ApiCode::ALREADY_CHECKED  => '这个时段今天已经打过卡了',
            ApiCode::NOT_IN_WINDOW    => '当前不在这个打卡时段内',
            ApiCode::NOT_WEEKDAY      => '今天不是这个任务的打卡日',
            ApiCode::CONTENT_EMPTY    => '请填写打卡内容或上传图片',
            ApiCode::TASK_DELETED     => '仅校级管理员可以删除打卡任务',
            ApiCode::UPLOAD_REJECTED  => '文件类型或大小不符合要求',
            ApiCode::YIBAN_NOT_CONFIGURED => '易班开放平台尚未配置',
            ApiCode::YIBAN_AUTH_FAILED => '易班授权失败',
            ApiCode::YIBAN_TOKEN_INVALID => '易班授权已过期，请重新授权',
            default => '服务异常',
        };
    }
}
