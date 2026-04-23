<?php

namespace App\Command;

use App\Repository\UserRepository;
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
        $sheetData = [$header];
        foreach ($rows as $row) {
            $sheetData[] = [
                (string) $row[0],
                $row[1],
                (string) $row[2],
                $row[3],
                $row[4],
                $row[5],
            ];
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $contentTypes = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>
XML;

        $rootRels = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>
XML;

        $workbook = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="ActiveUsers" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>
XML;

        $workbookRels = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;

        $styles = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>
    <fills count="1"><fill><patternFill patternType="none"/></fill></fills>
    <borders count="1"><border/></borders>
    <cellStyleXfs count="1"><xf/></cellStyleXfs>
    <cellXfs count="1"><xf/></cellXfs>
</styleSheet>
XML;

        $sheetXml = $this->buildSheetXml($sheetData);

        $ok = $zip->addFromString('[Content_Types].xml', $contentTypes)
            && $zip->addFromString('_rels/.rels', $rootRels)
            && $zip->addFromString('xl/workbook.xml', $workbook)
            && $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels)
            && $zip->addFromString('xl/styles.xml', $styles)
            && $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();

        return $ok;
    }

    /**
     * @param array<int, array<int, string>> $rows
     */
    private function buildSheetXml(array $rows): string
    {
        $lines = [];
        foreach ($rows as $rowIndex => $row) {
            $xmlCells = [];
            foreach ($row as $columnIndex => $value) {
                $cellRef = $this->toExcelColumnName($columnIndex + 1) . ($rowIndex + 1);
                $xmlCells[] = sprintf(
                    '<c r="%s" t="inlineStr"><is><t>%s</t></is></c>',
                    $cellRef,
                    htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                );
            }
            $lines[] = sprintf('<row r="%d">%s</row>', $rowIndex + 1, implode('', $xmlCells));
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
           xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheetData>
        {$this->joinLines($lines, 8)}
    </sheetData>
</worksheet>
XML;
    }

    private function toExcelColumnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $name = chr(65 + $remainder) . $name;
            $index = intdiv($index - 1, 26);
        }

        return $name;
    }

    /**
     * @param array<int, string> $lines
     */
    private function joinLines(array $lines, int $indentSpaces): string
    {
        $indent = str_repeat(' ', $indentSpaces);

        return implode(PHP_EOL . $indent, $lines);
    }
}
