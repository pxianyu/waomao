<?php

declare(strict_types=1);

namespace app\command;

use app\database\MenuPermissionSchemaService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** 从命令行运行与平台维护页共用的结构和权限初始化。 */
#[AsCommand('waimao:migrate', 'Initialize application tables and backend menus')]
final class WaimaoMigrate extends Command
{
    /** 初始化所选数据库并同步平台维护页使用的权限目录。 */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = ['database' => MenuPermissionSchemaService::initMenuPermissionSystem()];
        $output->writeln(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
