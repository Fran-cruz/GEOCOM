<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class ReporteRowsSheetExport implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle, WithEvents, WithStrictNullComparison
{
    private array $headings;

    private array $rows;

    public function __construct(
        private readonly string $sheetTitle,
        array $rows
    ) {
        $this->headings = array_shift($rows) ?? [];
        $this->rows = array_values(array_map(fn (array $row) => $row === [] ? [null] : $row, $rows));
    }

    public function collection(): Collection
    {
        return collect($this->rows);
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $lastRow = $sheet->getHighestRow();

                $sheet->setShowGridlines(false);
                $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->getFont()->setName('Arial')->setSize(9)->getColor()->setRGB('172033');

                if ($this->isTitleRow()) {
                    $sheet->mergeCells("A1:{$lastColumn}1");
                    $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 17],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '6042A6']],
                        'alignment' => ['vertical' => 'center'],
                    ]);
                    $sheet->getRowDimension(1)->setRowHeight(29);
                    $firstDataRow = 2;
                } else {
                    $firstDataRow = 1;
                }

                if ($lastRow >= $firstDataRow) {
                    $sheet->getStyle("A{$firstDataRow}:{$lastColumn}{$lastRow}")->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => 'thin',
                                'color' => ['rgb' => 'D6DCE5'],
                            ],
                        ],
                        'alignment' => ['vertical' => 'center', 'wrapText' => true],
                    ]);
                }

                $headerRows = $this->headerRows();
                foreach ($headerRows as $row) {
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '6042A6']],
                        'alignment' => ['vertical' => 'center', 'wrapText' => true],
                    ]);
                }

                $sectionRows = $this->sectionRows();
                foreach ($sectionRows as $row) {
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '342052'], 'size' => 11],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'EEE7FA']],
                        'borders' => [
                            'bottom' => [
                                'borderStyle' => 'thin',
                                'color' => ['rgb' => 'D6DCE5'],
                            ],
                        ],
                    ]);
                }

                $styledRows = [...$headerRows, ...$sectionRows];
                for ($row = $firstDataRow + 1; $row <= $lastRow; $row += 2) {
                    if (! in_array($row, $styledRows, true)) {
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")
                            ->getFill()->setFillType('solid')->getStartColor()->setRGB('F7F9FB');
                    }
                }
            },
        ];
    }

    private function isTitleRow(): bool
    {
        return count(array_filter($this->headings, fn ($value) => $value !== null && $value !== '')) === 1
            && in_array(mb_strtolower((string) ($this->headings[0] ?? '')), ['geocom', 'gestcom'], true);
    }

    private function headerRows(): array
    {
        $labels = [
            ['filtro', 'valor'],
            ['indicador', 'valor'],
            ['estado', 'cantidad'],
            ['combustible', 'monto total', 'galones', 'litros', 'precio promedio por galón'],
            ['orden', 'asignación', 'conductor', 'gasolinera', 'estado', 'destino', 'combustible'],
            ['fecha completada', 'orden', 'estado', 'conductor', 'gasolinera'],
            ['mes', 'monto total (l)'],
            ['posición', 'nombre', 'órdenes', 'monto total (l)'],
        ];
        $rows = [];
        $allRows = [$this->headings, ...$this->rows];

        foreach ($allRows as $index => $row) {
            $normalized = array_map(fn ($value) => mb_strtolower(trim((string) $value)), $row);
            foreach ($labels as $candidate) {
                if (array_slice($normalized, 0, count($candidate)) === $candidate) {
                    $rows[] = $index + 1;
                    break;
                }
            }
        }

        return $rows;
    }

    private function sectionRows(): array
    {
        $sections = [
            'filtros aplicados',
            'resumen ejecutivo',
            'indicadores operativos',
            'consumo estimado por combustible',
            'órdenes por estado',
            'detalle de órdenes y consumos',
            'top conductores',
            'top gasolineras',
            'gasolineras más usadas',
            'vehículos',
            'conductores',
        ];
        $rows = [];

        foreach ([$this->headings, ...$this->rows] as $index => $row) {
            $value = mb_strtolower(trim((string) ($row[0] ?? '')));
            if (in_array($value, $sections, true)) {
                $rows[] = $index + 1;
            }
        }

        return $rows;
    }
}
