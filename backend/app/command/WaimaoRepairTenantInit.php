<?php

declare(strict_types=1);

namespace app\command;

use app\platform\service\TenantService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('waimao:repair-tenant-init', 'Repair one waimao tenant package and admin role initialization')]
final class WaimaoRepairTenantInit extends Command
{
    protected function configure(): void
    {
        $this->addArgument('tenantId', InputArgument::REQUIRED, 'Tenant ID to repair');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tenantId = (int)$input->getArgument('tenantId');
        if ($tenantId <= 0) {
            $output->writeln('tenantId must be a positive integer');
            return self::FAILURE;
        }

        $result = (new TenantService())->ensureDefaultPackageAndAdminRole((int)$tenantId);
        $output->writeln(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
