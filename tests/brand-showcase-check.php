<?php
declare(strict_types=1);

function brandShowcaseAssert(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/brand-showcase.css');
$js = file_get_contents($root . '/public/assets/js/brand-showcase.js');
$home = file_get_contents($root . '/public/index.php');

brandShowcaseAssert(is_string($css) && is_string($js) && is_string($home), 'Brand showcase source files must be readable.');

$controlsStart = strpos($css, '.r6-brand-showcase__controls {');
$controlsEnd = $controlsStart === false ? false : strpos($css, "\n}", $controlsStart);
$controlsCss = ($controlsStart !== false && $controlsEnd !== false)
    ? substr($css, $controlsStart, $controlsEnd - $controlsStart)
    : '';

brandShowcaseAssert(strpos($controlsCss, 'direction: ltr;') !== false, 'Left/right controls must not be mirrored by RTL flex layout.');
brandShowcaseAssert(strpos($home, 'data-brand-prev') !== false && strpos($home, 'data-brand-next') !== false, 'Homepage must render both carousel controls.');
brandShowcaseAssert(strpos($js, 'prevButton.addEventListener("click"') !== false && strpos($js, 'move(1, true);') !== false, 'The left arrow must move the card track left.');
brandShowcaseAssert(strpos($js, 'nextButton.addEventListener("click"') !== false && strpos($js, 'move(-1, true);') !== false, 'The right arrow must move the card track right.');
brandShowcaseAssert(strpos($home, '/assets/js/brand-showcase.js') !== false, 'Homepage must load the brand carousel script when the carousel is active.');

echo "Brand showcase carousel checks passed." . PHP_EOL;
