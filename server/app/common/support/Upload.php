<?php
declare(strict_types=1);

namespace app\common\support;

use think\exception\ValidateException;

/**
 * 上传文件校验与落盘
 */
final class Upload
{
    /** 扩展名 → 业务类型（打卡系统只收图片） */
    public const EXT_TYPE = [
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image',
        'webp' => 'image', 'bmp' => 'image',
    ];

    /**
     * 保存上传文件
     *
     * @param \think\file\UploadedFile $file
     * @param string $scene 子目录：checkin / cover / banner / avatar
     * @return array{path:string,url:string,name:string,mime:string,size:int,type:string}
     */
    public static function save($file, string $scene = 'checkin'): array
    {
        $cfg  = config('integration.upload');
        $ext  = strtolower($file->getOriginalExtension());
        $type = self::EXT_TYPE[$ext] ?? 'file';

        // move() 之后临时文件失效，元信息需提前取好
        $originalName = (string) $file->getOriginalName();
        $mime         = (string) $file->getOriginalMime();
        $size         = (int) $file->getSize();

        if ($type !== 'image') {
            throw new ValidateException('仅支持 JPG / PNG / GIF / WebP 图片');
        }

        $maxSize = (int) $cfg['image_size'];
        if ($size > $maxSize) {
            throw new ValidateException(sprintf('图片过大，上限 %sMB', round($maxSize / 1024 / 1024)));
        }

        $root = public_path() . ltrim((string) $cfg['root'], '/') . DIRECTORY_SEPARATOR;
        $sub  = $scene . DIRECTORY_SEPARATOR . date('Ymd') . DIRECTORY_SEPARATOR;

        $dir = $root . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('上传目录创建失败');
        }

        $basename = date('His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $file->move($dir, $basename);

        $relative = ltrim((string) $cfg['root'], '/') . '/' . str_replace('\\', '/', $sub . $basename);

        return [
            'path' => $relative,
            'url'  => '/' . $relative,
            'name' => $originalName,
            'mime' => $mime,
            'size' => $size,
            'type' => $type,
        ];
    }
}
