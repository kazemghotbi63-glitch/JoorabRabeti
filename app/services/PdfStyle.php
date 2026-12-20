<?php

declare(strict_types=1);

/* [FILE] app/services/PdfStyle.php — Loads the dedicated invoice PDF stylesheet. */

final class PdfStyle
{
    public static function get(): string
    {
        $cssPath = dirname(__DIR__, 2) . '/public/assets/css/pdf-service-invoice.css';

        if (!is_file($cssPath) || !is_readable($cssPath)) {
            throw new RuntimeException('Invoice PDF stylesheet is missing or unreadable.');
        }

        $css = file_get_contents($cssPath);
        if (!is_string($css)) {
            throw new RuntimeException('Invoice PDF stylesheet could not be loaded.');
        }

        return $css;
    }
}
