<?php
declare(strict_types=1);

namespace app\command;

use app\common\model\Admin;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;

/**
 * 部署环境自检
 *
 * php think install:check
 *
 * 逐项检查：PHP 版本 / 扩展 / 目录权限 / 数据库连接 / 表结构 / 管理员账号 / 易班配置
 * 任何一项 FAIL 都会返回非 0，方便上线前跑一遍。
 */
class InstallCheck extends Command
{
    /** 必须加载的扩展 */
    protected const EXTENSIONS = [
        'pdo_mysql' => '数据库驱动',
        'mbstring'  => '中文字符处理',
        'fileinfo'  => '上传文件类型识别',
        'openssl'   => '易班 OAuth / HTTPS',
        'curl'      => '调用易班开放平台',
        'json'      => '接口序列化',
    ];

    /** 建议开启的扩展 */
    protected const OPTIONAL_EXTENSIONS = [
        'gd'     => '图片处理（缩略图，当前版本未强制）',
        'exif'   => '读取图片 EXIF（当前版本未强制）',
        'redis'  => 'Redis 缓存（当前使用文件缓存）',
    ];

    /** 需要可写的目录（相对项目根目录） */
    protected const WRITABLE = ['runtime', 'public/uploads'];

    /** 业务表清单 */
    protected const TABLES = [
        'sys_config', 'admins', 'users', 'yb_org',
        'checkin_tasks', 'checkin_task_slots', 'checkin_records',
        'checkin_likes', 'checkin_banners', 'checkin_views',
        'yb_active_log', 'auth_tokens',
    ];

    protected int $failed = 0;
    protected int $warned = 0;

    protected function configure(): void
    {
        $this->setName('install:check')
            ->setDescription('检查部署环境是否满足运行条件');
    }

    protected function execute(Input $input, Output $output): int
    {
        $output->writeln('<info>小易打卡 · 部署自检</info>');
        $output->writeln('');

        $this->checkPhp($output);
        $this->checkExtensions($output);
        $this->checkDirectories($output);
        $this->checkDatabase($output);
        $this->checkSite($output);

        $output->writeln('');
        if ($this->failed > 0) {
            $output->writeln("<error>自检未通过：{$this->failed} 项失败，{$this->warned} 项警告</error>");
            return 1;
        }

        $output->writeln($this->warned > 0
            ? "<comment>自检通过（{$this->warned} 项警告，不影响运行）</comment>"
            : '<info>自检通过</info>');

        return 0;
    }

    // ------------------------------------------------------------------

    protected function checkPhp(Output $output): void
    {
        $version = PHP_VERSION;
        $sapi    = PHP_SAPI;

        if (version_compare($version, '8.1.0', '>=')) {
            $output->writeln("  [OK]   PHP {$version}（{$sapi}）");
        } else {
            $this->fail($output, "PHP {$version} 版本过低，需要 8.1+（推荐 8.2 / 8.3）");
        }

        if (!in_array($sapi, ['fpm-fcgi', 'cli'], true)) {
            $this->warn($output, "当前 SAPI 为 {$sapi}，生产环境应为 fpm-fcgi");
        }

        if (app()->isDebug()) {
            $this->warn($output, 'APP_DEBUG 仍为 true，上线前请改为 false（否则会暴露报错细节、开放测试登录）');
        }
    }

    protected function checkExtensions(Output $output): void
    {
        foreach (self::EXTENSIONS as $ext => $why) {
            if (extension_loaded($ext)) {
                $output->writeln("  [OK]   扩展 {$ext}（{$why}）");
            } else {
                $this->fail($output, "缺少扩展 {$ext}（{$why}）——宝塔「软件商店 → PHP → 安装扩展」中勾选");
            }
        }

        foreach (self::OPTIONAL_EXTENSIONS as $ext => $why) {
            if (extension_loaded($ext)) {
                $output->writeln("  [OK]   扩展 {$ext}（{$why}）");
            } else {
                $this->warn($output, "建议开启扩展 {$ext}（{$why}）");
            }
        }
    }

    protected function checkDirectories(Output $output): void
    {
        $root = app()->getRootPath();

        foreach (self::WRITABLE as $dir) {
            $path = $root . $dir;
            if (!is_dir($path)) {
                $this->fail($output, "目录不存在：{$dir}");
                continue;
            }

            // 用真实写文件验证，比 is_writable 更贴近实际情况（避免只读挂载等误判）
            $probe = $path . DIRECTORY_SEPARATOR . '.write_probe_' . bin2hex(random_bytes(4));
            $ok    = @file_put_contents($probe, 'ok') !== false;
            if ($ok) {
                @unlink($probe);
            }

            if ($ok) {
                $output->writeln("  [OK]   目录可写：{$dir}");
            } else {
                $this->fail($output, "目录不可写：{$dir} —— 执行 chown -R www:www {$dir}");
            }
        }

        if (!is_file($root . '.env')) {
            $this->fail($output, '缺少 .env 文件，请复制 deploy/.env.production.example 并填写');
        } else {
            $output->writeln('  [OK]   .env 已存在');
        }

        if (is_file(public_path() . '.env')) {
            $this->fail($output, 'public/.env 存在，配置文件不应放在 Web 根目录，请删除');
        }
    }

    protected function checkDatabase(Output $output): void
    {
        try {
            $name = Db::query('SELECT DATABASE() AS db')[0]['db'] ?? '';
            $output->writeln("  [OK]   数据库连接成功：{$name}");
        } catch (\Throwable $e) {
            $this->fail($output, '数据库连接失败：' . $e->getMessage());
            return;
        }

        foreach (self::TABLES as $table) {
            try {
                Db::query('SELECT 1 FROM `' . $table . '` LIMIT 1');
            } catch (\Throwable $e) {
                $this->fail($output, "缺少数据表 {$table}，请先导入 database/schema.sql");
                return;
            }
        }
        $output->writeln('  [OK]   ' . count(self::TABLES) . ' 张业务表齐全');

        $adminCount = Admin::count();
        if ($adminCount > 0) {
            $output->writeln("  [OK]   后台账号 {$adminCount} 个");
        } else {
            $this->fail($output, '还没有后台账号，请执行 php think install:admin --password=你的密码');
        }
    }

    protected function checkSite(Output $output): void
    {
        $site  = new \app\common\service\ConfigService();
        $yiban = $site->yiban();

        if ($yiban['app_id'] !== '' && $yiban['app_secret'] !== '' && ($yiban['callback'] !== '' || $yiban['station_url'] !== '')) {
            $output->writeln('  [OK]   易班开放平台已配置');
            $callback = $yiban['callback'] !== '' ? $yiban['callback'] : $yiban['station_url'];
            if (!str_starts_with($callback, 'https://')) {
                $this->warn($output, '易班回调地址不是 https，易班开放平台通常要求 HTTPS');
            }
        } else {
            $this->warn($output, '易班开放平台未配置：学生暂时只能看到「尚未开通」，请在后台「打卡设置」填写 AppID / AppSecret / 回调地址');
        }

        if ($site->get('school_name', '') === '') {
            $this->warn($output, '未设置学校名称，请在后台「打卡设置」补全');
        }

        $output->writeln('  入口：打卡端 /h5/    管理后台 /manage/');
    }

    protected function fail(Output $output, string $msg): void
    {
        $this->failed++;
        $output->writeln("  <error>[FAIL] {$msg}</error>");
    }

    protected function warn(Output $output, string $msg): void
    {
        $this->warned++;
        $output->writeln("  <comment>[WARN] {$msg}</comment>");
    }
}
