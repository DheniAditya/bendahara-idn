<?php

namespace App\Services\Google;

use Google\Service\Sheets;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\Request;
use Google\Service\Sheets\ValueRange;
use Illuminate\Support\Facades\Auth;

class SheetsService
{
    private ?Sheets $service = null;

    public function __construct(private GoogleClientFactory $factory)
    {
    }

    private function svc(): Sheets
    {
        return $this->service ??= new Sheets($this->factory->forUser(Auth::user()));
    }

    /**
     * @param  'FORMATTED_VALUE'|'UNFORMATTED_VALUE'|'FORMULA'  $render
     * @return array<int, array<int, mixed>> baris (0-based) berisi sel (0-based)
     */
    public function get(string $spreadsheetId, string $range, string $render = 'FORMATTED_VALUE'): array
    {
        $resp = $this->svc()->spreadsheets_values->get($spreadsheetId, $range, [
            'valueRenderOption' => $render,
            'dateTimeRenderOption' => 'FORMATTED_STRING',
        ]);

        return $resp->getValues() ?? [];
    }

    /** @return string[] judul semua tab */
    public function tabTitles(string $spreadsheetId): array
    {
        $ss = $this->svc()->spreadsheets->get($spreadsheetId, ['fields' => 'sheets.properties.title']);

        return array_map(fn ($s) => $s->getProperties()->getTitle(), $ss->getSheets());
    }

    /**
     * Tulis beberapa range sekaligus (USER_ENTERED: tanggal & rumus diproses seperti diketik).
     *
     * @param  array<string, array<int, array<int, mixed>>>  $data  range A1 => values
     */
    public function batchWrite(string $spreadsheetId, array $data): void
    {
        $ranges = [];
        foreach ($data as $range => $values) {
            $ranges[] = new ValueRange(['range' => $range, 'values' => $values]);
        }
        $this->svc()->spreadsheets_values->batchUpdate($spreadsheetId, new BatchUpdateValuesRequest([
            'valueInputOption' => 'USER_ENTERED',
            'data' => $ranges,
        ]));
    }

    /**
     * Pastikan tab punya minimal $minCols kolom (grid Google Sheets tidak bisa ditulisi di luar batasnya).
     * Kolom ditambahkan di ujung kanan.
     */
    public function ensureColumns(string $spreadsheetId, string $tabTitle, int $minCols): void
    {
        $ss = $this->svc()->spreadsheets->get($spreadsheetId, ['fields' => 'sheets.properties(sheetId,title,gridProperties.columnCount)']);
        foreach ($ss->getSheets() as $sheet) {
            $prop = $sheet->getProperties();
            if ($prop->getTitle() !== $tabTitle) {
                continue;
            }
            $ada = (int) $prop->getGridProperties()->getColumnCount();
            if ($ada < $minCols) {
                $this->svc()->spreadsheets->batchUpdate($spreadsheetId, new BatchUpdateSpreadsheetRequest([
                    'requests' => [new Request([
                        'appendDimension' => ['sheetId' => $prop->getSheetId(), 'dimension' => 'COLUMNS', 'length' => $minCols - $ada],
                    ])],
                ]));
            }

            return;
        }
    }

    public static function quoteTab(string $tab): string
    {
        return "'".str_replace("'", "''", $tab)."'";
    }

    /** 0 → A, 25 → Z, 26 → AA */
    public static function columnLetter(int $index): string
    {
        $s = '';
        $n = $index + 1;
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }
}
