<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\Upload as UploadSupport;
use think\Response;

/**
 * 后台上传（封面 / 宣传位 / 头像）
 */
class Upload
{
    private const SCENES = ['cover', 'banner', 'avatar', 'checkin'];

    public function image(): Response
    {
        $file = request()->file('file');
        if (!$file) {
            throw new ApiException(ApiCode::INVALID_PARAM, '请选择图片');
        }

        $scene = (string) request()->param('scene', 'cover');
        $scene = in_array($scene, self::SCENES, true) ? $scene : 'cover';

        return Api::ok(UploadSupport::save($file, $scene), '上传成功');
    }
}
