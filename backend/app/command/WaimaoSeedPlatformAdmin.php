<?php

declare(strict_types=1);

namespace app\command;

use app\platform\model\PlatformAdmin;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/** 在数据库迁移完成后创建平台超管。 */
#[AsCommand('waimao:seed-platform-admin', '创建平台超管账号')]
final class WaimaoSeedPlatformAdmin extends Command
{
    /** 声明可指定的平台登录用户名。 */
    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::OPTIONAL, '平台登录用户名', 'platform_admin');
    }

    /** 交互设置密码，并保存一个启用的超管账号。 */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = trim((string)$input->getArgument('username'));
        if ($username === '' || mb_strlen($username) > 64) {
            $output->writeln('用户名须为 1 至 64 个字符。');
            return self::INVALID;
        }

        if (PlatformAdmin::query()->where('username', $username)->exists()) {
            $output->writeln('该平台用户名已存在，原账号未修改。');
            return self::FAILURE;
        }

        if (!$input->isInteractive()) {
            $output->writeln('请在终端交互运行此命令以设置密码。');
            return self::INVALID;
        }

        $helper = $this->getHelper('question');
        $password = (string)$helper->ask(
            $input,
            $output,
            (new Question('请输入超管密码（至少 8 个字符）', ''))->setHidden(true)->setHiddenFallback(false)
        );
        // bcrypt 只使用密码的前 72 个字节。
        if (mb_strlen($password) < 8 || strlen($password) > 72) {
            $output->writeln('密码须至少 8 个字符，且不能超过 72 个字节。');
            return self::INVALID;
        }

        $confirmation = $helper->ask(
            $input,
            $output,
            (new Question('请再次输入密码', ''))->setHidden(true)->setHiddenFallback(false)
        );
        if ($confirmation !== $password) {
            $output->writeln('两次输入的密码不一致。');
            return self::INVALID;
        }

        PlatformAdmin::query()->create([
            'username' => $username,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'nickname' => '平台超管',
            'status' => 1,
            'is_super' => 1,
        ]);
        $output->writeln('平台超管账号已创建。');

        return self::SUCCESS;
    }
}
