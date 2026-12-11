<?php
/**
 * CSV exporter helper.
 *
 * استفاده:
 *   $exporter = new CsvExporter('inventory-' . date('Y-m-d'));
 *   $exporter->header(['کد', 'نام', 'موجودی', 'فروش']);
 *   foreach ($rows as $r) { $exporter->row([$r['code'], $r['name'], $r['qty'], $r['sold']]); }
 *   $exporter->end();
 */

final class CsvExporter
{
    private $out;
    private string $filename;
    private bool $started = false;

    /** Keep untrusted text from becoming an executable spreadsheet formula. */
    public static function sanitizeCell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        if (
            preg_match('/^[\\x00-\\x20]*[=+\\-@]/', $value) === 1 ||
            preg_match('/^[\\t\\r\\n]/', $value) === 1
        ) {
            return "'" . $value;
        }

        return $value;
    }

    public static function sanitizeRow(array $values): array
    {
        return array_map([self::class, 'sanitizeCell'], $values);
    }

    public function __construct(string $filename)
    {
        $this->filename = $filename;
    }

    public function header(array $columns): void
    {
        if ($this->started) return;
        $this->started = true;

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $this->filename . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $this->out = fopen('php://output', 'w');
        // BOM برای Excel UTF-8
        fprintf($this->out, "\xEF\xBB\xBF");
        fputcsv($this->out, self::sanitizeRow($columns));
    }

    public function row(array $values): void
    {
        if (!$this->started) return;
        fputcsv($this->out, self::sanitizeRow($values));
    }

    public function end(): void
    {
        if (!$this->started) return;
        fclose($this->out);
        $this->started = false;
        exit;
    }
}
