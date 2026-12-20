<?php

declare(strict_types=1);

/**
 * Loads the shared email presentation stylesheet.
 * Email clients receive the stylesheet embedded in the message head;
 * no remote stylesheet dependency is introduced.
 */
final class EmailTemplateStyle
{
    public static function get(): string
    {
        $path = dirname(__DIR__, 2) . '/public/assets/css/email-templates.css';

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Email template stylesheet is missing or unreadable.');
        }

        $css = file_get_contents($path);
        if (!is_string($css)) {
            throw new RuntimeException('Email template stylesheet could not be loaded.');
        }

        return $css;
    }
}
