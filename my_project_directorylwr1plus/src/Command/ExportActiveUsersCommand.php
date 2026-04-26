<?php

namespace App\Command;

use App\Repository\UserRepository;
use Box\Spout\Common\Exception\IOException;
use Box\Spout\Writer\Common\Creator\WriterEntityFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:export:active-users',
    description: 'Exports active users with paid-order stats to an Excel-compatible file.',
)]
class ExportActiveUsersCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Date from (Y-m-d). Example: 2024-01-01')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Date to (Y-m-d). Example: 2024-12-31');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $from = $this->parseDate($input->getOption('from'), false);
            $to = $this->parseDate($input->getOption('to'), true);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if ($from !== null && $to !== null && $from > $to) {
            $io->error('Option --from cannot be later than --to.');

            return Command::FAILURE;
        }

        $rows = $this->userRepository->findActiveUsersWithPaidOrdersStats($from, $to);
        $reportRows = [];

        foreach ($rows as $row) {
            $totalAmount = (float) $row['totalAmount'];
            $avgAmount = (float) $row['avgAmount'];

            $reportRows[] = [
                (int) $row['id'],
                (string) $row['email'],
                (int) $row['totalOrders'],
                number_format($totalAmount, 2, '.', ''),
                number_format($avgAmount, 2, '.', ''),
                $this->resolveCategory($totalAmount),
            ];
        }

        $todayDir = (new \DateTimeImmutable())->format('Y-m-d');
        $directory = $this->projectDir . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . $todayDir;

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            $io->error(sprintf('Failed to create directory "%s".', $directory));

            return Command::FAILURE;
        }

        $filename = bin2hex(random_bytes(16)) . '.xlsx';
        $path = $directory . DIRECTORY_SEPARATOR . $filename;

        if (!$this->writeXlsx($path, $reportRows)) {
            $io->error(sprintf('Failed to write file "%s".', $path));

            return Command::FAILURE;
        }

        $io->success(sprintf('Report created: %s', $path));
        $io->writeln(sprintf('Rows exported: %d', count($reportRows)));

        return Command::SUCCESS;
    }

    private function parseDate(?string $value, bool $toEndOfDay): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            throw new \InvalidArgumentException(sprintf('Invalid date "%s". Expected format: Y-m-d.', $value));
        }

        return $toEndOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
    }

    private function resolveCategory(float $totalAmount): string
    {
        if ($totalAmount > 5000) {
            return 'VIP';
        }

        if ($totalAmount > 1000) {
            return 'Regular';
        }

        return 'Low';
    }

    /**
     * @param array<int, array{0:int,1:string,2:int,3:string,4:string,5:string}> $rows
     */
    private function writeXlsx(string $path, array $rows): bool
    {
        $header = ['ID', 'Email', 'Total Orders', 'Total', 'Avg', 'Category'];
        $writer = WriterEntityFactory::createXLSXWriter();

        try {
            $writer->openToFile($path);
            $writer->addRow(WriterEntityFactory::createRowFromArray($header));

            foreach ($rows as $row) {
                $writer->addRow(WriterEntityFactory::createRowFromArray([
                    (string) $row[0],
                    $row[1],
                    (string) $row[2],
                    $row[3],
                    $row[4],
                    $row[5],
                ]));
            }

            $writer->close();

            return true;
        } catch (IOException|\Throwable) {
            if (method_exists($writer, 'close')) {
                $writer->close();
            }

            return false;
        }
    }
}