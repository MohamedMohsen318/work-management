<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Services\Reports\AchievementPdfExporter;
use App\Services\Reports\AchievementXlsxExporter;

final class ExporterRegistry
{
    /** @var array<string, ReportExporter> */
    private array $exporters = [];

    public function __construct()
    {
        foreach ([new TicketPdfExporter, new TicketXlsxExporter, new AchievementPdfExporter, new AchievementXlsxExporter] as $exporter) {
            $this->register($exporter);
        }
    }

    public function register(ReportExporter $exporter): self
    {
        $this->exporters[$exporter->report().':'.$exporter->format()->value] = $exporter;

        return $this;
    }

    public function get(string $report, ExportFormat $format): ReportExporter
    {
        return $this->exporters[$report.':'.$format->value]
            ?? throw new \InvalidArgumentException("No exporter is registered for {$report} as {$format->value}.");
    }
}
