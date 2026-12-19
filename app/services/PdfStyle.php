<?php

declare(strict_types=1);

/* PDF stylesheet loader. CSS source is maintained in public/assets/css/pdf-*.css. */
final class PdfStyle
{
    public static function get(): string
    {
        return self::load('pdf-standard.css');
    }

    public static function getInvoicePdf(): string
    {
        return self::load('pdf-invoice.css');
    }

    private static function load(string $fileName): string
    {
        $path = ROOT_PATH . '/public/assets/css/' . $fileName;

        if (!is_file($path)) {
            throw new RuntimeException('PDF stylesheet not found: ' . $fileName);
        }

        $css = file_get_contents($path);
        if (!is_string($css) || $css === '') {
            throw new RuntimeException('PDF stylesheet is empty or unreadable: ' . $fileName);
        }

        return $css;
    }
}
