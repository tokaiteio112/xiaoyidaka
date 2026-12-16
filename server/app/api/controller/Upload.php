<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\Upload as UploadSupport;
use think\Response;

class Upload
{
    private const SCENES = ['checkin', 'cover', 'banner', 'avatar'];

    /**
     * 单图上传
     * POST /api/uploads  form-data: file, scene(checkin|cover|banner|avatar)
     */
    public function save(): Response
    {
        $file = request()->file('file');
        if (!$file) {
            throw new ApiException(ApiCode::INVALID_PARAM, '请选择要上传的图片');
        }

        $scene = (string) request()->param('scene', 'checkin');
        $scene = in_array($scene, self::SCENES, true) ? $scene : 'checkin';

        return Api::ok(UploadSupport::save($file, $scene), '上传成功');
    }
}
