<?php
declare(strict_types=1);

namespace app\command;

use app\common\model\Admin;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;

/**
 * 初始化后台管理员账号
 *
 * php think install:admin --username=admin --password=admin123 --name=系统管理员
 * 可加 --org-id=1000 --org-name=计算机学院 创建院级账号
 */
class InstallAdmin extends Command
{
    protected function configure(): void
    {
        $this->setName('install:admin')
            ->addArgument('username', Argument::OPTIONAL, '登录账号', 'admin')
            ->addOption('password', null, Option::VALUE_OPTIONAL, '登录密码（至少 6 位）', '')
            ->addOption('name', null, Option::VALUE_OPTIONAL, '姓名', '系统管理员')
            ->addOption('org-id', null, Option::VALUE_OPTIONAL, '学院ID（留空=校级）', '')
            ->addOption('org-name', null, Option::VALUE_OPTIONAL, '学院名称', '')
            ->addOption('yb-user-id', null, Option::VALUE_OPTIONAL, '绑定的易班用户ID（手机端发布权限）', '')
            ->setDescription('创建或重置后台管理员账号');
    }

    protected function execute(Input $input, Output $output): int
    {
        $username = trim((string) $input->getArgument('username'));
        $password = (string) $input->getOption('password');
        $name     = (string) $input->getOption('name');
        $orgId    = trim((string) $input->getOption('org-id'));
        $orgName  = trim((string) $input->getOption('org-name'));
        $ybUserId = trim((string) $input->getOption('yb-user-id'));

        if ($username === '') {
            $output->error('请提供账号名');
            return 1;
        }
        if (strlen($password) < 6) {
            $output->error('密码至少 6 位');
            return 1;
        }

        $admin = Admin::findByUsername($username);

        $data = [
            'password'  => Admin::hashPassword($password),
            'real_name' => $name,
            'role'      => Admin::ROLE_MANAGER,
            'org_id'    => $orgId,
            'org_name'  => $orgName,
            'status'    => 1,
        ];
        if ($ybUserId !== '') {
            $data['yb_user_id'] = $ybUserId;
        }

        if ($admin) {
            $admin->save($data);
            $output->writeln("<info>已重置账号 {$username}</info>");
        } else {
            Admin::create(['username' => $username] + $data);
            $output->writeln("<info>已创建账号 {$username}</info>");
        }

        $output->writeln(
            $orgId === ''
                ? '类型：校级管理员（可删除任务、管理宣传位和账号）'
                : "类型：院级管理员（{$orgName}，只能管理本院任务，不能删除）"
        );
        $output->writeln('登录地址：/manage/#/login');

        return 0;
    }
}
